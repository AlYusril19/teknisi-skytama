<?php

namespace App\Services;

use App\Jobs\SendTelegramNotification;
use App\Models\Pengaturan;
use App\Models\Tiket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use App\Services\Kpi\PengaturanKpi;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Tutup otomatis WO & tiket yang terbengkalai, agar daftar kerja hanya berisi pelanggan yang memang masih bermasalah.
 * Saklar `kpi_tutup_otomatis_aktif` (bawaan mati). Waktu = jam dinding, dihitung paling awal sejak saklar dinyalakan.
 *
 * - WO `dikerjakan` ≥ kpi_tutup_kerja_jam (12) sejak terakhir mulai → selesai "ditutup otomatis"; teknisi utama dapat
 *   catatan disiplin `tutup_kerja` (mengurangi KPI, bisa diajukan pengecualian). Status tertunda menghentikan hitungan ini.
 * - WO `tertunda` ≥ kpi_tutup_tunda_jam (24) sejak ditunda (atau sejak jadwal baru bila lebih lambat) → sama, catatan `tutup_tunda`.
 * - WO `baru` ≥ kpi_tutup_baru_jam (36) sejak masuk antrean (atau jadwal / jeda pengingat bila lebih lambat) → dibatalkan,
 *   tiket tertautnya ditutup; admin pembuat WO dikurangi KPI (HitungKpiOperator `wo_terlantar`).
 * - Tiket `terbuka` tanpa WO ≥ kpi_tutup_tiket_jam (36) sejak dicatat (atau batas yang dijadwalkan ulang admin) → ditutup;
 *   admin pencatat dikurangi KPI (`tiket_terlantar`).
 * - Peringatan berkala kpi_tutup_ingat_jam (6,3,1) jam sebelum ditutup: lonceng + push + Telegram (bila ada token).
 *
 * Dipicu setelah respons web (token Telegram user) dan oleh scheduler `fsm:tutup-otomatis` (cadangan tanpa Telegram).
 */
class TutupOtomatis
{
    private const KUNCI_CEK = 'fsm:tutup-otomatis:cek';

    public const KUNCI_MULAI = 'tutup_otomatis_mulai';

    private static ?bool $siap = null;

    public static function siap(): bool
    {
        try {
            return self::$siap ??= Schema::hasColumn('work_order', 'tutup_otomatis') && Schema::hasColumn('tiket', 'batas_tutup_at');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function reset(): void
    {
        self::$siap = null;
    }

    public static function aktif(): bool
    {
        return self::siap() && (string) PengaturanKpi::get('kpi_tutup_otomatis_aktif') === '1';
    }

    public static function perluCek(): bool
    {
        return self::aktif() && Cache::add(self::KUNCI_CEK, 1, 60);
    }

    /** Sejak kapan dihitung (saat saklar pertama kali terbaca aktif); WO lama tidak langsung ditutup. */
    public static function berlakuSejak(): Carbon
    {
        $row = Pengaturan::firstOrCreate(['kunci' => self::KUNCI_MULAI], ['nilai' => now()->toDateTimeString()]);

        return Carbon::parse($row->nilai);
    }

    /** Dipanggil saat pengaturan disimpan: saklar dimatikan → hitungan dimulai ulang saat dinyalakan lagi. */
    public static function saklarBerubah(string $nilai): void
    {
        if ($nilai !== '1') {
            Pengaturan::where('kunci', self::KUNCI_MULAI)->delete();
        }
    }

    private static function jam(string $kunci): int
    {
        return max(0, (int) PengaturanKpi::get($kunci));
    }

    /** @return int[] jam peringatan, besar ke kecil */
    public static function jamIngat(): array
    {
        $j = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) PengaturanKpi::get('kpi_tutup_ingat_jam'))), fn ($x) => $x > 0)));
        rsort($j);

        return $j;
    }

    // ================================================================ tenggat

    /** Waktu terakhir WO masuk status tertentu (log), atau null. */
    private static function masukStatus(WorkOrder $wo, string $status): ?Carbon
    {
        $t = WorkOrderLog::where('work_order_id', $wo->id)->where('ke_status', $status)->max('created_at');

        return $t ? Carbon::parse($t) : null;
    }

    /**
     * Batas tutup otomatis satu WO.
     *
     * @return array{jenis: string, batas: Carbon}|null
     */
    public static function tenggatWo(WorkOrder $wo, ?Carbon $sejak = null): ?array
    {
        $sejak ??= self::berlakuSejak();
        switch ($wo->status) {
            case 'dikerjakan':
                $jam = self::jam('kpi_tutup_kerja_jam');
                $dari = self::masukStatus($wo, 'dikerjakan') ?? $wo->mulai_at ?? $wo->updated_at;
                $jenis = 'kerja';
                break;
            case 'tertunda':
                $jam = self::jam('kpi_tutup_tunda_jam');
                $dari = self::masukStatus($wo, 'tertunda') ?? $wo->updated_at;
                if ($wo->jadwal && $wo->jadwal->gt($dari)) {
                    $dari = $wo->jadwal->copy(); // dijadwalkan ulang: dihitung dari jadwal baru
                }
                $jenis = 'tunda';
                break;
            case 'baru':
                $jam = self::jam('kpi_tutup_baru_jam');
                $dari = ($wo->antre_at ?? $wo->created_at)->copy();
                foreach ([$wo->jadwal, $wo->pengingat_jeda_sampai] as $lebihLambat) {
                    if ($lebihLambat && $lebihLambat->gt($dari)) {
                        $dari = $lebihLambat->copy();
                    }
                }
                $jenis = 'baru';
                break;
            default:
                return null;
        }
        if ($jam <= 0 || ! $dari) {
            return null;
        }
        $dari = Carbon::parse($dari)->max($sejak);

        return ['jenis' => $jenis, 'batas' => $dari->copy()->addHours($jam)];
    }

    /** Batas tutup otomatis tiket terbuka tanpa WO, atau null. */
    public static function tenggatTiket(Tiket $t, ?Carbon $sejak = null): ?Carbon
    {
        $jam = self::jam('kpi_tutup_tiket_jam');
        if ($t->status !== 'terbuka' || $t->work_order_id || $jam <= 0) {
            return null;
        }
        $batas = $t->created_at->copy()->max($sejak ?? self::berlakuSejak())->addHours($jam);

        return $t->batas_tutup_at && $t->batas_tutup_at->gt($batas) ? $t->batas_tutup_at->copy() : $batas;
    }

    /** Untuk tampilan: batas tutup otomatis, bila fitur aktif. */
    public static function infoWo(WorkOrder $wo): ?array
    {
        try {
            return self::aktif() ? self::tenggatWo($wo) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function infoTiket(Tiket $t): ?Carbon
    {
        try {
            return self::aktif() ? self::tenggatTiket($t) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ================================================================ runner

    /** @return array{ingat: int, tutup_wo: int, tutup_tiket: int} */
    public static function jalankan(?string $token = null, ?Carbon $waktu = null): array
    {
        $hasil = ['ingat' => 0, 'tutup_wo' => 0, 'tutup_tiket' => 0];
        if (! self::aktif()) {
            return $hasil;
        }
        $waktu ??= now();
        $pesan = []; // uid => [baris]
        try {
            $sejak = self::berlakuSejak();
            $jamIngat = self::jamIngat();

            foreach (WorkOrder::with('penugasan')->whereIn('status', ['dikerjakan', 'tertunda', 'baru'])->get() as $wo) {
                try {
                    $t = self::tenggatWo($wo, $sejak);
                    if (! $t) {
                        continue;
                    }
                    $penerima = $t['jenis'] === 'baru' ? array_filter([(int) $wo->dibuat_oleh]) : self::teknisiUtama($wo);
                    if ($waktu->gte($t['batas'])) {
                        self::tutupWo($wo, $t['jenis'], $waktu, $token);
                        $hasil['tutup_wo']++;
                        continue;
                    }
                    $h = self::perluIngat('wo:' . $wo->id . ':' . $t['jenis'] . ':' . $t['batas']->timestamp, $t['batas'], $waktu, $jamIngat);
                    if ($h !== null) {
                        $sisa = PengingatWorkOrder::durasi((int) ceil($waktu->diffInMinutes($t['batas'])));
                        $baris = match ($t['jenis']) {
                            'kerja' => '• ' . $wo->nomor . ' (' . Str::limit($wo->sasaran(), 40) . '): sedang dikerjakan sejak lama. Ditutup otomatis dalam ' . $sisa . ' dan MENGURANGI KPI Anda. Tekan Selesai, ' . (ProgresWorkOrder::aktif() ? 'Masih dalam proses bila masih dikerjakan, ' : '') . 'atau Tunda bila belum bisa dilanjutkan.',
                            'tunda' => '• ' . $wo->nomor . ' (' . Str::limit($wo->sasaran(), 40) . '): tertunda terlalu lama. Ditutup otomatis dalam ' . $sisa . ' dan MENGURANGI KPI Anda. Lanjutkan / selesaikan, atau jadwalkan ulang.',
                            default => '• ' . $wo->nomor . ' (' . Str::limit($wo->sasaran(), 40) . '): belum diambil teknisi. Dibatalkan otomatis dalam ' . $sisa . ' dan MENGURANGI KPI pembuat WO. Tugaskan teknisi, jeda pengingat / atur jadwal bila memang belum ada teknisi, atau batalkan bila sudah normal.',
                        };
                        foreach ($penerima as $u) {
                            $pesan[$u][] = [$baris, $t['jenis'] === 'baru' ? 'admin' : 'teknisi'];
                        }
                        $hasil['ingat']++;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Tutup otomatis ' . $wo->nomor . ' gagal: ' . $e->getMessage());
                }
            }

            foreach (Tiket::where('status', 'terbuka')->whereNull('work_order_id')->get() as $tk) {
                try {
                    $batas = self::tenggatTiket($tk, $sejak);
                    if (! $batas) {
                        continue;
                    }
                    if ($waktu->gte($batas)) {
                        self::tutupTiket($tk, $waktu);
                        $hasil['tutup_tiket']++;
                        continue;
                    }
                    $h = self::perluIngat('tiket:' . $tk->id . ':' . $batas->timestamp, $batas, $waktu, $jamIngat);
                    if ($h !== null && $tk->dibuat_oleh) {
                        $pesan[(int) $tk->dibuat_oleh][] = ['• Tiket ' . $tk->nomor . ' (' . Str::limit((string) ($tk->pelanggan['nama'] ?? $tk->desa ?? '-'), 40) . '): belum ditindak. Ditutup otomatis dalam '
                            . PengingatWorkOrder::durasi((int) ceil($waktu->diffInMinutes($batas))) . ' dan MENGURANGI KPI Anda. Buat / tautkan WO, tutup bila sudah normal, atau jadwalkan ulang bila belum ada teknisi.', 'tiket'];
                        $hasil['ingat']++;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Tutup otomatis tiket ' . $tk->nomor . ' gagal: ' . $e->getMessage());
                }
            }

            self::kirimPeringatan($pesan, $token);
        } catch (\Throwable $e) {
            Log::warning('Tutup otomatis gagal: ' . $e->getMessage());
        }

        return $hasil;
    }

    /** Jam peringatan yang baru terlewati (sekali per jam peringatan), atau null. */
    private static function perluIngat(string $kunci, Carbon $batas, Carbon $waktu, array $jamIngat): ?int
    {
        $sisaMenit = $waktu->diffInMinutes($batas, false);
        $kena = null;
        foreach ($jamIngat as $h) { // besar ke kecil: tandai semua yang sudah terlewati, kirim sekali
            if ($sisaMenit <= $h * 60 && Cache::add('tutup-otomatis:ingat:' . $kunci . ':' . $h, 1, now()->addDays(14))) {
                $kena = $h;
            }
        }

        return $kena;
    }

    /** @return int[] */
    private static function teknisiUtama(WorkOrder $wo): array
    {
        $p = $wo->penugasan->where('utama', true)->isNotEmpty() ? $wo->penugasan->where('utama', true) : $wo->penugasan;

        return $p->pluck('user_id')->map(fn ($x) => (int) $x)->unique()->values()->all();
    }

    private static function kirimPeringatan(array $pesan, ?string $token): void
    {
        foreach ($pesan as $uid => $daftar) {
            try {
                $baris = array_column($daftar, 0);
                $jenis = array_column($daftar, 1);
                $url = in_array('teknisi', $jenis, true) ? route('tugas.index') : (in_array('admin', $jenis, true) ? route('work-order.index') : route('tiket.index'));
                $judul = '⏳ Akan ditutup otomatis (mengurangi KPI)';
                PushWeb::catat([$uid], 'wo', $judul, implode("\n", $baris), $url);
                $chat = trim((string) User::whereKey($uid)->value('id_telegram'));
                if ($chat !== '' && $token) {
                    SendTelegramNotification::dispatch('message', ['message' => '⏳ <b>Akan ditutup otomatis</b>' . "\n" . e(implode("\n", $baris))
                        . "\n\nBila pelanggan memang sudah normal, perbarui statusnya agar daftar WO / tiket hanya berisi yang masih bermasalah.", 'chat_id' => $chat], $token, false);
                }
            } catch (\Throwable $e) {
                Log::info('Peringatan tutup otomatis gagal untuk user ' . $uid . ': ' . $e->getMessage());
            }
        }
    }

    // ================================================================ tindakan

    public static function tutupWo(WorkOrder $wo, string $jenis, ?Carbon $waktu = null, ?string $token = null): void
    {
        $waktu ??= now();
        $alasan = 'Ditutup otomatis: ' . strtolower(WorkOrder::TUTUP_OTOMATIS[$jenis]) . ' (batas ' . match ($jenis) {
            'kerja' => self::jam('kpi_tutup_kerja_jam'), 'tunda' => self::jam('kpi_tutup_tunda_jam'), default => self::jam('kpi_tutup_baru_jam'),
        } . ' jam).';
        $dari = null;
        DB::transaction(function () use ($wo, $jenis, $waktu, $alasan, &$dari) {
            $segar = WorkOrder::whereKey($wo->id)->lockForUpdate()->first();
            $harus = ['kerja' => 'dikerjakan', 'tunda' => 'tertunda', 'baru' => 'baru'][$jenis];
            if (! $segar || $segar->status !== $harus) {
                throw new InvalidArgumentException('Status WO sudah berubah.');
            }
            $dari = $segar->status;
            if ($jenis === 'baru') {
                $segar->status = 'dibatalkan';
                $segar->alasan_batal = $alasan;
                // tiket ikut ditutup (bukan dibuka kembali), agar tidak menumpuk di daftar tiket
                Tiket::where('work_order_id', $segar->id)->whereIn('status', Tiket::AKTIF)
                    ->update(['status' => 'ditutup', 'catatan_tutup' => 'Ditutup bersama ' . $segar->nomor . '. ' . $alasan, 'ditutup_at' => $waktu, 'updated_at' => $waktu]);
            } else {
                $segar->status = 'selesai';
                $segar->selesai_at = $waktu;
                $segar->catatan_teknisi = $alasan;
                Tiket::where('work_order_id', $segar->id)->whereIn('status', Tiket::AKTIF)->update(['status' => 'selesai', 'updated_at' => $waktu]);
            }
            $segar->tutup_otomatis = $jenis;
            $segar->tutup_otomatis_at = $waktu;
            $segar->save();
            AlurWorkOrder::catat($segar, 'tutup_otomatis', $dari, $segar->status, $alasan);
            $wo->setRawAttributes($segar->getAttributes(), true);
        });
        Audit::catat('work_order.tutup_otomatis', $wo, null, $wo->nomor . ' ' . $alasan, ['status' => $dari], ['status' => $wo->status]);

        $wo->load('penugasan');
        if ($jenis !== 'baru') {
            foreach (self::teknisiUtama($wo) as $u) {
                DisiplinWorkOrder::catat($wo, $u, 'tutup_' . $jenis, $alasan);
            }
        }
        $penerima = $jenis === 'baru' ? array_filter([(int) $wo->dibuat_oleh]) : self::teknisiUtama($wo);
        try {
            PushWeb::catat($penerima, 'wo', '🔒 ' . $wo->nomor . ' ditutup otomatis', $alasan . ($jenis === 'baru' ? ' Mengurangi KPI pembuat WO.' : ' Tercatat mengurangi KPI; ajukan pengecualian di halaman tugas bila ada alasan.'),
                $jenis === 'baru' ? route('work-order.show', $wo) : route('tugas.index'));
        } catch (\Throwable $e) {
            Log::info('Kabar tutup otomatis ' . $wo->nomor . ' gagal: ' . $e->getMessage());
        }
    }

    public static function tutupTiket(Tiket $t, ?Carbon $waktu = null): void
    {
        $waktu ??= now();
        $alasan = 'Ditutup otomatis: ' . self::jam('kpi_tutup_tiket_jam') . ' jam tanpa tindakan (tidak dibuatkan / ditautkan WO dan tidak ditutup).';
        $n = Tiket::whereKey($t->id)->where('status', 'terbuka')->whereNull('work_order_id')
            ->update(['status' => 'ditutup', 'catatan_tutup' => $alasan, 'ditutup_at' => $waktu, 'tutup_otomatis_at' => $waktu, 'updated_at' => $waktu]);
        if (! $n) {
            return;
        }
        $t->refresh();
        Audit::catat('tiket.tutup_otomatis', $t, null, $t->nomor . ' ' . $alasan, ['status' => 'terbuka'], ['status' => 'ditutup']);
        try {
            PushWeb::catat(array_filter([(int) $t->dibuat_oleh]), 'wo', '🔒 Tiket ' . $t->nomor . ' ditutup otomatis', $alasan . ' Mengurangi KPI pencatat tiket.', route('tiket.show', $t));
        } catch (\Throwable $e) {
            Log::info('Kabar tutup otomatis tiket ' . $t->nomor . ' gagal: ' . $e->getMessage());
        }
    }

    /** Admin menjadwalkan ulang batas tutup otomatis tiket (mis. belum ada teknisi). */
    public static function jadwalkanTiket(Tiket $t, Carbon $batas, string $alasan, int $oleh): void
    {
        if ($t->status !== 'terbuka' || $t->work_order_id) {
            throw new InvalidArgumentException('Hanya tiket terbuka tanpa WO yang bisa dijadwalkan ulang.');
        }
        $lama = $t->batas_tutup_at;
        $t->update(['batas_tutup_at' => $batas, 'batas_tutup_alasan' => mb_substr(trim($alasan), 0, 255), 'batas_tutup_oleh' => $oleh]);
        Audit::catat('tiket.jadwal_tutup', $t, null, $t->nomor . ' batas tutup otomatis dijadwalkan ulang ke ' . $batas->format('d-m-Y H:i') . ': ' . $alasan,
            ['batas_tutup_at' => $lama?->toDateTimeString()], ['batas_tutup_at' => $batas->toDateTimeString()]);
    }
}

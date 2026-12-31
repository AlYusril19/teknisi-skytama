<?php

namespace App\Services;

use App\Jobs\SendTelegramNotification;
use App\Models\JenisPekerjaan;
use App\Models\Pengaturan;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderCatatan;
use App\Models\WorkOrderLog;
use App\Services\Kpi\HitungKpi;
use App\Services\Kpi\PengaturanKpi;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Garansi perbaikan & disiplin status work order.
 *
 * 1. Garansi: WO baru (jenis bertanda garansi) untuk pelanggan yang WO-nya selesai ≤ N hari lalu → catatan "garansi" untuk
 *    teknisi WO lama (bobot = porsinya). Teknisi WO baru wajib mengisi penyebab saat selesai; selain "kelalaian" butuh alasan
 *    + foto bukti dan menunggu persetujuan admin. Selama belum dikecualikan, catatan mengurangi KPI.
 * 2. Disiplin status: batas waktu ambil → mulai, mulai → selesai/tunda (persen durasi standar jenis), laporan setelah selesai;
 *    pengingat saat batas, catatan saat batas + toleransi. Mulai → selesai < N menit = "status dibuat sekaligus".
 *    Lokasi GPS dicatat saat mulai/selesai; jauh dari titik pelanggan / WO atau tanpa lokasi = catatan "lokasi".
 * Semua catatan bisa diajukan pengecualian (alasan + bukti) dan diputus admin.
 */
class DisiplinWorkOrder
{
    private const KUNCI_CEK = 'fsm:disiplin-wo:cek';

    private const KUNCI_MULAI = 'disiplin_wo_mulai';

    private static ?bool $siap = null;

    public static function siap(): bool
    {
        try {
            return self::$siap ??= Schema::hasTable('work_order_catatan');
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ================================================================ garansi

    public static function hariGaransi(): int
    {
        return max(0, (int) PengaturanKpi::get('kpi_garansi_hari'));
    }

    /** WO selesai terbaru (dalam masa garansi) untuk pelanggan ini, selain WO $kecuali. */
    public static function cariGaransi(?int $billingId, ?string $kode, ?int $kecuali = null, ?Carbon $pada = null): ?WorkOrder
    {
        $hari = self::hariGaransi();
        $kode = trim((string) $kode);
        if ($hari <= 0 || (! $billingId && $kode === '') || ! self::siap()) {
            return null;
        }
        $pada ??= now();

        return WorkOrder::with(['jenis', 'penugasan.user'])
            ->where('status', 'selesai')->where('cakupan', 'pelanggan')
            ->whereBetween('selesai_at', [$pada->copy()->subDays($hari), $pada])
            ->when($kecuali, fn ($q) => $q->where('id', '!=', $kecuali))
            ->whereHas('pelanggan', function ($p) use ($billingId, $kode) {
                $p->where(function ($x) use ($billingId, $kode) {
                    if ($billingId) {
                        $x->orWhere('billing_customer_id', $billingId);
                    }
                    if ($kode !== '') {
                        $x->orWhere('snapshot->kode', $kode);
                    }
                });
            })
            ->orderByDesc('selesai_at')->first();
    }

    /** Ringkasan untuk peringatan di form tiket / WO. */
    public static function ringkasGaransi(WorkOrder $wo): array
    {
        $hari = (int) $wo->selesai_at->copy()->startOfDay()->diffInDays(today());

        return [
            'id' => $wo->id,
            'nomor' => $wo->nomor,
            'jenis' => $wo->jenis->nama ?? '-',
            'selesai' => $wo->selesai_at->format('d-m-Y H:i'),
            'hari' => $hari,
            'sisa' => max(0, self::hariGaransi() - $hari),
            'teknisi' => $wo->penugasan->map(fn ($t) => $t->user->name ?? '#' . $t->user_id)->implode(', '),
            'catatan' => \Illuminate\Support\Str::limit((string) $wo->catatan_teknisi, 120),
            'url' => HakAkses::punya('work_order') ? route('work-order.show', $wo->id) : null,
        ];
    }

    /**
     * Dipanggil setiap pelanggan ditambahkan ke WO (semua jalur pembuatan WO). Idempoten.
     * $sudahSelesai: admin mengoreksi jenis pekerjaan WO ajuan teknisi yang sudah selesai (PengajuanWo).
     */
    public static function tandaiGaransi(WorkOrder $baru, bool $sudahSelesai = false): ?WorkOrder
    {
        try {
            if (! self::siap() || self::hariGaransi() <= 0 || $baru->garansi_dari_id || $baru->cakupan !== 'pelanggan'
                || in_array($baru->status, $sudahSelesai ? ['dibatalkan'] : ['selesai', 'dibatalkan'], true)) {
                return null;
            }
            $jenis = JenisPekerjaan::find($baru->jenis_pekerjaan_id);
            if ($jenis && isset($jenis->garansi) && ! $jenis->garansi) {
                return null;
            }
            $lama = null;
            foreach ($baru->pelanggan()->get() as $p) {
                $c = self::cariGaransi($p->billing_customer_id, $p->snapshot['kode'] ?? null, $baru->id, $baru->created_at);
                if ($c && (! $lama || $c->selesai_at->gt($lama->selesai_at))) {
                    $lama = $c;
                }
            }
            if (! $lama || $lama->penugasan->isEmpty()) {
                return null;
            }
            DB::transaction(function () use ($baru, $lama) {
                $baru->forceFill(['garansi_dari_id' => $lama->id])->save();
                $porsi = HitungKpi::porsi($lama->penugasan, HitungKpi::peran($lama->penugasan->pluck('user_id')->all()));
                $hari = (int) $lama->selesai_at->copy()->startOfDay()->diffInDays($baru->created_at->copy()->startOfDay());
                foreach ($lama->penugasan as $t) {
                    self::catat($lama, (int) $t->user_id, 'garansi',
                        'Pelanggan ' . $baru->sasaran() . ' mengeluh lagi H+' . $hari . ' (' . $baru->nomor . ', ' . ($baru->jenis->nama ?? 'WO') . ').',
                        round(($porsi[$t->user_id]['persen'] ?? 100) / 100, 2), $baru->id);
                }
                AlurWorkOrder::catat($baru, 'garansi', $baru->status, $baru->status, 'Masa garansi: ' . $lama->nomor . ' selesai ' . $lama->selesai_at->format('d-m-Y')
                    . ' (H+' . $hari . '). Teknisi WO ini wajib mengisi penyebab saat selesai.');
                AlurWorkOrder::catat($lama, 'garansi', $lama->status, $lama->status, 'Pelanggan mengeluh lagi dalam masa garansi: ' . $baru->nomor . '.');
            });
            Audit::catat('work_order.garansi', $baru, null, $baru->nomor . ' dalam masa garansi ' . $lama->nomor);
            self::kabariGaransiMagang($baru, $lama);

            return $lama;
        } catch (\Throwable $e) {
            Log::warning('Tandai garansi WO gagal: ' . $e->getMessage());

            return null;
        }
    }

    /** Penyebab kendala berulang diisi teknisi WO baru saat selesai. */
    public static function isiPenyebab(WorkOrder $baru, string $penyebab, ?string $alasan, ?string $bukti): void
    {
        if (! isset(WorkOrderCatatan::PENYEBAB[$penyebab])) {
            throw new InvalidArgumentException('Pilih penyebab kendala berulang.');
        }
        if ($penyebab !== 'kelalaian' && (blank($alasan) || ! $bukti)) {
            throw new InvalidArgumentException('Penyebab selain kelalaian wajib alasan jelas dan foto bukti.');
        }
        $baru->forceFill(['garansi_penyebab' => $penyebab])->save();
        $daftar = WorkOrderCatatan::where('jenis', 'garansi')->where('referensi_wo_id', $baru->id)->where('status', '!=', 'dikecualikan')->get();
        foreach ($daftar as $c) {
            $c->update($penyebab === 'kelalaian'
                ? ['penyebab' => $penyebab, 'alasan' => $alasan, 'status' => 'aktif']
                : ['penyebab' => $penyebab, 'alasan' => $alasan, 'bukti' => $bukti, 'status' => 'diajukan', 'diajukan_oleh' => session('user_id'), 'diajukan_at' => now()]);
        }
        if ($penyebab !== 'kelalaian' && $daftar->isNotEmpty()) {
            self::kabariAdmin('🛡 Pengecualian garansi diajukan: ' . $baru->nomor . ' (' . WorkOrderCatatan::PENYEBAB[$penyebab] . ")\nAlasan: " . $alasan,
                route('kpi.catatan', ['status' => 'diajukan']), null, $daftar->pluck('user_id')->all());
        }
    }

    /** Keluhan berulang yang melibatkan anak magang: info ke admin Skytama (evaluasi divisi) dan admin magang. */
    private static function kabariGaransiMagang(WorkOrder $baru, WorkOrder $lama): void
    {
        try {
            if (! DivisiMagang::siap()) {
                return;
            }
            $magang = DivisiMagang::saring($lama->penugasan->pluck('user_id'), 'magang');
            if (! $magang) {
                return;
            }
            $nama = User::whereIn('id', $magang)->pluck('name')->implode(', ');
            $hari = (int) $lama->selesai_at->copy()->startOfDay()->diffInDays($baru->created_at->copy()->startOfDay());
            $pesan = '🎓 Garansi divisi magang: pelanggan ' . $baru->sasaran() . ' mengeluh lagi H+' . $hari . ' (' . $baru->nomor . ').'
                . "\nPekerjaan sebelumnya: " . $lama->nomor . ' oleh ' . $nama . ' (magang).';
            DivisiMagang::kabariEvaluator($pesan . "\nUntuk evaluasi divisi magang.", route('divisi-magang.evaluasi'));
            DivisiMagang::kabariPengelola($pesan, route('magang-kpi.catatan', ['jenis' => 'garansi']));
        } catch (\Throwable $e) {
            Log::info('Kabar garansi magang gagal: ' . $e->getMessage());
        }
    }

    // ================================================================ catatan & pengecualian

    /** Buat catatan bila belum ada (satu per WO × teknisi × jenis). Mengembalikan catatan baru, atau null bila sudah ada. */
    public static function catat(WorkOrder $wo, int $uid, string $jenis, string $ket, float $bobot = 1, ?int $referensi = null): ?WorkOrderCatatan
    {
        if (! self::siap()) {
            return null;
        }
        $c = WorkOrderCatatan::firstOrCreate(['work_order_id' => $wo->id, 'user_id' => $uid, 'jenis' => $jenis],
            ['keterangan' => mb_substr($ket, 0, 500), 'bobot' => $bobot, 'referensi_wo_id' => $referensi, 'status' => 'aktif']);

        return $c->wasRecentlyCreated ? $c : null;
    }

    /** Boleh mengajukan: teknisi yang terkena, atau teknisi WO keluhan berulang (garansi). */
    public static function bolehAjukan(WorkOrderCatatan $c, int $uid): bool
    {
        if ((int) $c->user_id === $uid) {
            return true;
        }

        return $c->jenis === 'garansi' && $c->referensi_wo_id
            && WorkOrder::with('penugasan')->find($c->referensi_wo_id)?->ditugaskanKe($uid);
    }

    public static function ajukan(WorkOrderCatatan $c, string $alasan, ?string $bukti, ?string $penyebab = null): void
    {
        if ($c->status === 'dikecualikan') {
            throw new InvalidArgumentException('Catatan ini sudah dikecualikan.');
        }
        if (mb_strlen(trim($alasan)) < 10) {
            throw new InvalidArgumentException('Tulis alasan yang jelas (minimal 10 huruf).');
        }
        if ($c->jenis === 'garansi' && ! $bukti && ! $c->bukti) {
            throw new InvalidArgumentException('Pengecualian garansi wajib foto bukti.');
        }
        $c->update(array_filter(['penyebab' => $penyebab, 'alasan' => mb_substr($alasan, 0, 1000), 'bukti' => $bukti], fn ($v) => $v !== null)
            + ['status' => 'diajukan', 'diajukan_oleh' => session('user_id'), 'diajukan_at' => now()]);
        $c->loadMissing('workOrder');
        Audit::catat('kpi.catatan_ajukan', $c, null, 'Pengecualian ' . $c->label() . ' ' . ($c->workOrder->nomor ?? '') . ' diajukan');
        self::kabariAdmin('🙋 Pengecualian diajukan: ' . $c->label() . ' · ' . ($c->workOrder->nomor ?? '') . "\nAlasan: " . $alasan, route('kpi.catatan', ['status' => 'diajukan']), null, [(int) $c->user_id]);
    }

    /** Admin: kecualikan (setuju) atau tetapkan mengurangi KPI (tolak). */
    public static function putuskan(WorkOrderCatatan $c, bool $kecualikan, ?string $catatan, bool $kabari = false): void
    {
        if (! $kecualikan && blank($catatan)) {
            throw new InvalidArgumentException('Tulis alasan menolak pengecualian.');
        }
        if ($kecualikan && $c->status !== 'diajukan' && blank($catatan)) {
            throw new InvalidArgumentException('Tulis alasan mengecualikan catatan yang tidak diajukan.');
        }
        $c->update(['status' => $kecualikan ? 'dikecualikan' : 'aktif', 'diputus_oleh' => session('user_id'), 'diputus_at' => now(),
            'catatan_admin' => $catatan ? mb_substr($catatan, 0, 500) : null]);
        $c->loadMissing('workOrder');
        Audit::catat($kecualikan ? 'kpi.catatan_kecualikan' : 'kpi.catatan_tolak', $c, null,
            $c->label() . ' ' . ($c->workOrder->nomor ?? '') . ($kecualikan ? ' dikecualikan' : ' tetap mengurangi KPI') . ($catatan ? ': ' . $catatan : ''));
        if ($kabari) {
            HitungKpi::kabari($c->user_id, ($kecualikan ? '✅ ' : '❌ ') . $c->label() . ' · ' . ($c->workOrder->nomor ?? '')
                . ($kecualikan ? ' DIKECUALIKAN (tidak mengurangi KPI).' : ' tetap mengurangi KPI.') . ($catatan ? "\nCatatan admin: " . $catatan : ''));
        }
    }

    // ================================================================ lokasi GPS

    /** Titik sasaran: titik manual WO, atau koordinat pelanggan di snapshot. @return array<int, array{0: float, 1: float}> */
    public static function titikSasaran(WorkOrder $wo): array
    {
        if ($wo->lat !== null && $wo->lng !== null) {
            return [[(float) $wo->lat, (float) $wo->lng]];
        }

        return $wo->pelanggan()->get()->map(fn ($p) => [$p->snapshot['latitude'] ?? null, $p->snapshot['longitude'] ?? null])
            ->filter(fn ($x) => is_numeric($x[0]) && is_numeric($x[1]) && ((float) $x[0] != 0 || (float) $x[1] != 0))
            ->map(fn ($x) => [(float) $x[0], (float) $x[1]])->values()->all();
    }

    public static function jarak(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round($r * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    /** "lat,lng" atau tautan Google Maps → [lat, lng] / null. */
    public static function bacaTitik(?string $teks): ?array
    {
        $teks = trim((string) $teks);
        if ($teks === '') {
            return null;
        }
        if (preg_match('/(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/', urldecode($teks), $m)
            || preg_match('/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/', $teks, $m)) {
            $lat = (float) $m[1];
            $lng = (float) $m[2];
            if (abs($lat) <= 90 && abs($lng) <= 180) {
                return [$lat, $lng];
            }
        }

        return null;
    }

    /**
     * Catat lokasi aksi teknisi (mulai / selesai) di riwayat WO dan nilai jaraknya.
     * Mengembalikan pesan peringatan untuk teknisi, atau null.
     */
    public static function periksaLokasi(WorkOrder $wo, string $aksi, $lat, $lng, $akurasi): ?string
    {
        if (! self::siap()) {
            return null;
        }
        $uid = (int) session('user_id');
        $log = WorkOrderLog::where('work_order_id', $wo->id)->where('aksi', $aksi)->where('user_id', $uid)->orderByDesc('id')->first();
        $ada = is_numeric($lat) && is_numeric($lng);
        $radius = max(0, (int) PengaturanKpi::get('kpi_gps_radius_m'));
        $jarak = null;
        if ($ada) {
            $titik = self::titikSasaran($wo);
            if ($titik) {
                $jarak = min(array_map(fn ($t) => self::jarak((float) $lat, (float) $lng, $t[0], $t[1]), $titik));
            }
            $log?->update(['lat' => round((float) $lat, 7), 'lng' => round((float) $lng, 7),
                'akurasi_m' => is_numeric($akurasi) ? min(65000, (int) $akurasi) : null, 'jarak_m' => $jarak]);
        }
        if ($radius <= 0) {
            return null;
        }
        $label = AlurWorkOrder::LABEL_AKSI[$aksi] ?? $aksi;
        if (! $ada) {
            self::catat($wo, $uid, 'lokasi', 'Tombol "' . $label . '" ditekan tanpa lokasi GPS ' . now()->format('d-m H:i') . '.');

            return 'Lokasi GPS tidak terkirim (izin lokasi ditolak / GPS mati). Tercatat di KPI; ajukan pengecualian bila ada alasan.';
        }
        $toleransi = is_numeric($akurasi) ? min(200, (int) $akurasi) : 0;
        if ($jarak !== null && $jarak - $toleransi > $radius) {
            $c = self::catat($wo, $uid, 'lokasi', '"' . $label . '" ' . now()->format('d-m H:i') . ' berjarak ±' . self::teksJarak($jarak) . ' dari lokasi pekerjaan (batas ' . self::teksJarak($radius) . ').');
            if (! $c) {
                WorkOrderCatatan::where(['work_order_id' => $wo->id, 'user_id' => $uid, 'jenis' => 'lokasi'])
                    ->update(['keterangan' => DB::raw("LEFT(CONCAT(COALESCE(keterangan, ''), ' ', " . DB::getPdo()->quote('"' . $label . '" ±' . self::teksJarak($jarak) . '.') . '), 500)')]);
            }

            return 'Lokasi Anda ±' . self::teksJarak($jarak) . ' dari lokasi pekerjaan. Tercatat di KPI; ajukan pengecualian bila titik pelanggan keliru.';
        }

        return null;
    }

    public static function teksJarak(int $m): string
    {
        return $m >= 1000 ? number_format($m / 1000, 1, ',', '.') . ' km' : $m . ' m';
    }

    /** Status dibuat sekaligus: mulai → selesai terlalu cepat. */
    public static function periksaSekaligus(WorkOrder $wo): ?string
    {
        $batas = max(0, (int) PengaturanKpi::get('kpi_sekaligus_menit'));
        if ($batas <= 0 || ! $wo->mulai_at || ! $wo->selesai_at || ! self::siap()) {
            return null;
        }
        $mulai = PengajuanWo::mulaiTercatat($wo); // WO ajuan: jam mulai yang dimundurkan tidak bisa menutupi status sekaligus
        $menit = $mulai->diffInMinutes($wo->selesai_at);
        if ($menit >= $batas) {
            return null;
        }
        self::catat($wo, (int) session('user_id'), 'sekaligus', 'Mulai ' . $mulai->format('d-m H:i') . ' → selesai ' . $wo->selesai_at->format('d-m H:i')
            . ' (' . $menit . ' menit, batas wajar ≥ ' . $batas . ' menit). Status tidak diperbarui saat di lapangan.');

        return 'Mulai dan selesai hanya berjarak ' . $menit . ' menit: tercatat "status dibuat sekaligus". Perbarui status saat di lokasi; bila ada kendala (mis. tanpa sinyal), ajukan pengecualian.';
    }

    // ================================================================ batas waktu + pengingat

    public static function perluCek(): bool
    {
        return self::siap() && Cache::add(self::KUNCI_CEK, 1, 60);
    }

    /** Sejak kapan aturan disiplin berlaku (kejadian sebelum fitur dipasang tidak dinilai). */
    public static function berlakuSejak(): Carbon
    {
        return Cache::rememberForever('disiplin:berlaku', function () {
            $row = Pengaturan::firstOrCreate(['kunci' => self::KUNCI_MULAI], ['nilai' => now()->toDateTimeString()]);

            return Carbon::parse($row->nilai);
        });
    }

    /** Menit kerja (jam shift) di antara dua waktu; tanpa daftar shift = menit jam dinding. */
    private static function menit(Carbon $dari, Carbon $sampai): int
    {
        return HitungKpi::menitKerja($dari, $sampai) ?? max(0, (int) $dari->diffInMinutes($sampai, false));
    }

    /**
     * Periksa semua WO berjalan. Dipanggil sekali per menit setelah respons web (butuh token untuk Telegram).
     *
     * @return array{ingat: int, catat: int}
     */
    public static function jalankan(?string $token = null, ?Carbon $waktu = null): array
    {
        $hasil = ['ingat' => 0, 'catat' => 0];
        if (! self::siap()) {
            return $hasil;
        }
        $waktu ??= now();
        try {
            $sejak = self::berlakuSejak();
            $tol = 1 + max(0, (int) PengaturanKpi::get('kpi_batas_toleransi_persen')) / 100;
            $pesanTeknisi = [];
            $pesanAdmin = [];
            $periksa = function (WorkOrder $wo, string $jenis, Carbon $dari, int $batas, string $perintah, Collection $uids) use (&$pesanTeknisi, &$pesanAdmin, &$hasil, $waktu, $sejak, $tol) {
                if ($batas <= 0 || $dari->lt($sejak) || $uids->isEmpty()) {
                    return;
                }
                $menit = self::menit($dari, $waktu);
                if ($menit >= $batas && Cache::add('disiplin:ingat:' . $wo->id . ':' . $jenis, 1, now()->addDays(14))) {
                    foreach ($uids as $u) {
                        $pesanTeknisi[$u][] = '• ' . $wo->nomor . ' (' . \Illuminate\Support\Str::limit($wo->sasaran(), 40) . '): ' . $perintah;
                    }
                    $hasil['ingat']++;
                }
                if ($menit >= (int) ceil($batas * $tol)) {
                    foreach ($uids as $u) {
                        if (self::catat($wo, (int) $u, $jenis, WorkOrderCatatan::JENIS[$jenis] . ': ' . PengingatWorkOrder::durasi($menit) . ' jam kerja sejak '
                            . $dari->format('d-m H:i') . ' (batas ' . PengingatWorkOrder::durasi($batas) . ' + toleransi).')) {
                            $hasil['catat']++;
                            $pesanAdmin[DivisiMagang::adalahAnggota($u) ? 'magang' : 'skytama'][] = '• ' . $wo->nomor . ' · ' . (User::whereKey($u)->value('name') ?? '#' . $u) . ': ' . WorkOrderCatatan::JENIS[$jenis];
                        }
                    }
                }
            };
            $utama = fn (WorkOrder $wo) => ($wo->penugasan->where('utama', true)->isNotEmpty() ? $wo->penugasan->where('utama', true) : $wo->penugasan)->pluck('user_id')->map(fn ($x) => (int) $x)->values();

            // pergantian teknisi oleh admin (GantiTeknisi): WO id => waktu pergantian terakhir
            $diganti = WorkOrderLog::where('aksi', GantiTeknisi::AKSI)->where('created_at', '>=', $waktu->copy()->subDays(30))
                ->selectRaw('work_order_id, max(created_at) as pada')->groupBy('work_order_id')->pluck('pada', 'work_order_id')->map(fn ($t) => Carbon::parse($t));

            // 1. sudah diambil tapi belum "Mulai"
            $bMulai = max(0, (int) PengaturanKpi::get('kpi_batas_mulai_menit'));
            if ($bMulai > 0) {
                foreach (WorkOrder::with('penugasan', 'pelanggan')->where('status', 'ditugaskan')->get() as $wo) {
                    $dari = ($wo->diambil_at ?? $wo->penugasan->min('created_at') ?? $wo->created_at)->copy();
                    if (isset($diganti[$wo->id])) {
                        $dari = $dari->max($diganti[$wo->id]);
                    }
                    if ($wo->jadwal && $wo->jadwal->gt($dari)) {
                        $dari = $wo->jadwal->copy();
                    }
                    $periksa($wo, 'telat_mulai', $dari, $bMulai, 'sudah diambil tetapi belum ditekan "Mulai kerjakan". Tekan Mulai saat tiba di lokasi, atau Tunda / jadwal ulang bila tertunda.', $utama($wo));
                }
            }

            // 2. sedang dikerjakan melebihi batas (persen durasi standar jenis)
            $persen = max(0, (int) PengaturanKpi::get('kpi_batas_kerja_persen'));
            if ($persen > 0) {
                foreach (WorkOrder::with('penugasan', 'pelanggan', 'jenis')->where('status', 'dikerjakan')->whereNotNull('mulai_at')->get() as $wo) {
                    $durasi = (int) ($wo->jenis->durasi_standar_menit ?? 0);
                    $dari = PengajuanWo::mulaiTercatat($wo)->copy();
                    if (isset($diganti[$wo->id])) { // teknisi pengganti tidak menanggung waktu teknisi sebelumnya
                        $dari = $dari->max($diganti[$wo->id]);
                    }
                    $periksa($wo, 'lama_kerja', $dari, $durasi > 0 ? (int) ceil($durasi * $persen / 100) : 0,
                        'sedang dikerjakan melewati batas waktu. Perbarui status: Selesai, atau Tunda dengan alasan.', $utama($wo));
                }
            }

            // 3. WO selesai tetapi laporan belum dikirim (masih draf / belum dibuat)
            $bLap = max(0, (int) PengaturanKpi::get('kpi_batas_laporan_jam')) * 60;
            if ($bLap > 0) {
                $wos = WorkOrder::with('penugasan', 'pelanggan', 'laporan')->where('status', 'selesai')
                    ->when(TutupOtomatis::siap(), fn ($q) => $q->whereNull('tutup_otomatis')) // ditutup otomatis: tidak wajib laporan
                    ->where('selesai_at', '>=', max($sejak, $waktu->copy()->subDays(14)))->get()
                    ->filter(fn ($wo) => ! $wo->laporan || $wo->laporan->status === 'draft');
                foreach ($wos as $wo) {
                    $uids = $wo->laporan ? collect([(int) $wo->laporan->user_id]) : $utama($wo);
                    // laporan memakai jam dinding (bukan jam kerja)
                    $telat = (isset($diganti[$wo->id]) ? $wo->selesai_at->copy()->max($diganti[$wo->id]) : $wo->selesai_at)->diffInMinutes($waktu);
                    if ($telat >= $bLap && Cache::add('disiplin:ingat:' . $wo->id . ':laporan', 1, now()->addDays(14))) {
                        foreach ($uids as $u) {
                            $pesanTeknisi[$u][] = '• ' . $wo->nomor . ': laporan kerja belum dikirim. Lengkapi dan kirim draf laporan.';
                        }
                        $hasil['ingat']++;
                    }
                    if ($telat >= (int) ceil($bLap * $tol)) {
                        foreach ($uids as $u) {
                            if (self::catat($wo, (int) $u, 'laporan', 'Laporan belum dikirim ' . PengingatWorkOrder::durasi($telat)
                                . (isset($diganti[$wo->id]) ? ' setelah teknisi diganti, WO selesai ' : ' setelah WO selesai ') . $wo->selesai_at->format('d-m H:i') . ' (batas ' . ($bLap / 60) . ' jam + toleransi).')) {
                                $hasil['catat']++;
                                $pesanAdmin[DivisiMagang::adalahAnggota($u) ? 'magang' : 'skytama'][] = '• ' . $wo->nomor . ' · ' . (User::whereKey($u)->value('name') ?? '#' . $u) . ': laporan terlambat';
                            }
                        }
                    }
                }
            }

            foreach ($pesanTeknisi as $uid => $baris) {
                $chat = User::whereKey($uid)->value('id_telegram');
                PusatNotifikasi::catat(collect([$uid]), 'wo', '⏰ Perbarui status pekerjaan', implode("\n", $baris), route('tugas.index'));
                if ($chat) {
                    SendTelegramNotification::dispatch('message', ['message' => "⏰ <b>Perbarui status pekerjaan</b>\n" . e(implode("\n", $baris))
                        . "\n\nBila tidak diperbarui, tercatat mengurangi KPI.", 'chat_id' => $chat], $token, false);
                }
            }
            if (! empty($pesanAdmin['skytama'])) {
                self::kabariAdmin('📋 Catatan disiplin WO baru (mengurangi KPI):' . "\n" . implode("\n", array_slice($pesanAdmin['skytama'], 0, 15)), route('kpi.catatan'), $token);
            }
            if (! empty($pesanAdmin['magang'])) { // anak magang: ke admin magang, bukan admin Skytama
                DivisiMagang::kabariPengelola('📋 Catatan disiplin magang (mengurangi KPI magang):' . "\n" . implode("\n", array_slice($pesanAdmin['magang'], 0, 15)), route('magang-kpi.catatan'), $token);
            }
        } catch (\Throwable $e) {
            Log::warning('Disiplin WO gagal: ' . $e->getMessage());
        }

        return $hasil;
    }

    /**
     * Kabari admin tentang catatan. $uids = teknisi yang terkena: anggota magang dikabarkan ke admin magang,
     * selebihnya ke admin Skytama (pemegang izin work_order).
     */
    private static function kabariAdmin(string $pesan, string $url, ?string $token = null, array $uids = []): void
    {
        $magang = $uids ? DivisiMagang::saring($uids, 'magang') : [];
        if ($magang) {
            DivisiMagang::kabariPengelola($pesan, route('magang-kpi.catatan', str_contains($url, 'diajukan') ? ['status' => 'diajukan'] : []), $token);
            if (count($magang) === count($uids)) {
                return;
            }
        }
        try {
            $penerima = PengingatWorkOrder::penerima();
            PusatNotifikasi::catat($penerima->pluck('id'), 'wo', strtok($pesan, "\n"), $pesan, $url);
            foreach ($penerima->pluck('id_telegram')->map(fn ($c) => trim((string) $c))->filter()->unique() as $chat) {
                SendTelegramNotification::dispatch('message', ['message' => e($pesan) . "\n" . e($url), 'chat_id' => $chat], $token, false);
            }
        } catch (\Throwable $e) {
            Log::info('Kabar admin disiplin WO gagal: ' . $e->getMessage());
        }
    }
}

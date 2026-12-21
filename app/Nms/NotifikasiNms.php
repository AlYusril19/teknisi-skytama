<?php

namespace App\Nms;

use App\Models\Pengaturan;
use App\Nms\Models\Kejadian;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi Telegram NMS. Dikirim langsung lewat Telegram Bot API (NMS_TELEGRAM_BOT_TOKEN) karena scheduler
 * tidak punya token login Gudang. Aktif/nonaktif, chat tujuan, jenis kejadian, tunda & kabar pulih diatur di
 * halaman NMS → Kelola (tabel pengaturan, kunci nms_notif_*). Bawaan: nonaktif.
 *
 * Satu pesan ringkas per putaran. Kejadian yang sudah dikabarkan ditandai notif_buka_at / notif_tutup_at,
 * jadi tidak terkirim dua kali. Kejadian yang pulih sebelum masa tunda lewat tidak dikabarkan sama sekali.
 */
class NotifikasiNms
{
    public const JENIS_BAWAAN = ['down', 'isp_down', 'tautan_putus', 'failover', 'internet_putus', 'mitra_down'];

    public const TUNDA = [0 => 'Langsung', 5 => '5 menit', 10 => '10 menit', 15 => '15 menit', 30 => '30 menit'];

    public static function pengaturan(): array
    {
        $nilai = [];
        try {
            $nilai = Pengaturan::where('kunci', 'like', 'nms_notif_%')->pluck('nilai', 'kunci')->all();
        } catch (\Throwable) {
        }
        $jenis = json_decode($nilai['nms_notif_jenis'] ?? '', true);

        return [
            'aktif' => ($nilai['nms_notif_aktif'] ?? '0') === '1',
            'chat' => (string) ($nilai['nms_notif_chat'] ?? ''),
            'jenis' => is_array($jenis) ? array_values(array_intersect($jenis, array_keys(Kejadian::JENIS))) : self::JENIS_BAWAAN,
            'pulih' => ($nilai['nms_notif_pulih'] ?? '1') === '1',
            'tunda' => (int) ($nilai['nms_notif_tunda'] ?? 5),
            'aktif_sejak' => $nilai['nms_notif_aktif_sejak'] ?? null,
        ];
    }

    public static function simpan(array $d, ?int $userId): void
    {
        $lama = self::pengaturan();
        $isi = [
            'nms_notif_aktif' => ! empty($d['aktif']) ? '1' : '0',
            'nms_notif_chat' => (string) ($d['chat'] ?? ''),
            'nms_notif_jenis' => json_encode(array_values($d['jenis'] ?? [])),
            'nms_notif_pulih' => ! empty($d['pulih']) ? '1' : '0',
            'nms_notif_tunda' => (string) (int) ($d['tunda'] ?? 5),
        ];
        if (! $lama['aktif'] && $isi['nms_notif_aktif'] === '1') {
            $isi['nms_notif_aktif_sejak'] = now()->toDateTimeString(); // kejadian lama tidak dikirim ulang saat baru diaktifkan
        }
        foreach ($isi as $kunci => $nilai) {
            Pengaturan::updateOrCreate(['kunci' => $kunci], ['nilai' => $nilai, 'diubah_oleh' => $userId]);
        }
    }

    public static function tokenAda(): bool
    {
        return filled(KredensialNms::ambil('telegram_token'));
    }

    /** @return string[] */
    public static function daftarChat(string $chat): array
    {
        return collect(preg_split('/[\s,;]+/', $chat))->map(fn ($c) => trim($c))
            ->filter(fn ($c) => preg_match('/^(-?\d{3,20}|@[A-Za-z0-9_]{4,64})$/', $c))->unique()->values()->all();
    }

    /** Dipanggil di akhir tiap putaran. Tidak pernah melempar exception. */
    public function jalankan(?Carbon $kini = null): array
    {
        $kini ??= now();
        $p = self::pengaturan();
        if (! $p['aktif'] || ! self::tokenAda() || ! self::daftarChat($p['chat']) || ! Schema::hasColumn('nms_kejadian', 'notif_buka_at')) {
            return ['terkirim' => 0];
        }
        $sejak = $p['aktif_sejak'] ? Carbon::parse($p['aktif_sejak']) : $kini->copy()->subDay();
        $batasTunda = $kini->copy()->subMinutes(max(0, $p['tunda']));

        // pulih sebelum masa tunda: tandai saja, tanpa kabar
        Kejadian::whereIn('jenis', $p['jenis'])->whereNull('notif_buka_at')->whereNull('notif_tutup_at')->whereNotNull('selesai')
            ->where('mulai', '>=', $sejak)->update(['notif_tutup_at' => $kini]);

        $baru = Kejadian::with('perangkat:id,nama,jenis')->whereIn('jenis', $p['jenis'])->whereNull('notif_buka_at')->whereNull('selesai')
            ->where('mulai', '>=', $sejak)->where('mulai', '<=', $batasTunda)->orderBy('mulai')->get();
        $pulih = $p['pulih']
            ? Kejadian::with('perangkat:id,nama,jenis')->whereIn('jenis', $p['jenis'])->whereNotNull('notif_buka_at')->whereNull('notif_tutup_at')
                ->whereNotNull('selesai')->orderBy('selesai')->get()
            : collect();
        if ($baru->isEmpty() && $pulih->isEmpty()) {
            return ['terkirim' => 0];
        }

        $baris = ['📡 <b>NMS Skytama</b> · ' . $kini->format('d M H:i')];
        if ($baru->isNotEmpty()) {
            $baris[] = '';
            $baris[] = '🔴 <b>Gangguan</b>';
            foreach ($baru->take(25) as $k) {
                $baris[] = '• ' . e($k->labelJenis()) . ': <b>' . e($this->nama($k)) . '</b>' . ($k->keterangan ? ' — ' . e($k->keterangan) : '')
                    . ' (sejak ' . $k->mulai->format('H:i') . ')' . $this->linkTitik($k);
            }
            if ($baru->count() > 25) {
                $baris[] = '… dan ' . ($baru->count() - 25) . ' kejadian lain';
            }
        }
        if ($pulih->isNotEmpty()) {
            $baris[] = '';
            $baris[] = '🟢 <b>Pulih</b>';
            foreach ($pulih->take(25) as $k) {
                $baris[] = '• ' . e($k->labelJenis()) . ': <b>' . e($this->nama($k)) . '</b> — ' . Format::durasi($k->durasiDetik());
            }
        }
        $baris[] = '';
        $baris[] = route('nms.index');

        if (! $this->kirim(implode("\n", $baris), $p['chat'])) {
            return ['terkirim' => 0, 'gagal' => true]; // dicoba lagi putaran berikutnya
        }
        if ($baru->isNotEmpty()) {
            Kejadian::whereIn('id', $baru->pluck('id'))->update(['notif_buka_at' => $kini]);
        }
        if ($pulih->isNotEmpty()) {
            Kejadian::whereIn('id', $pulih->pluck('id'))->update(['notif_tutup_at' => $kini]);
        }

        return ['terkirim' => $baru->count() + $pulih->count()];
    }

    /** Uji token bot (getMe). @throws \RuntimeException */
    public function ujiToken(): string
    {
        $token = (string) KredensialNms::ambil('telegram_token');
        if ($token === '') {
            throw new \RuntimeException('token bot belum diisi.');
        }
        try {
            $r = Http::withoutRedirecting()->timeout((int) config('nms.telegram.timeout', 10))->get("https://api.telegram.org/bot{$token}/getMe");
        } catch (\Throwable $e) {
            throw new \RuntimeException(str_replace($token, '***', $e->getMessage()));
        }
        if (! $r->successful() || ! $r->json('ok')) {
            throw new \RuntimeException('Telegram menolak token (' . ($r->json('description') ?? 'HTTP ' . $r->status()) . ').');
        }

        return 'Token bot sah: @' . $r->json('result.username') . '.';
    }

    /** Kirim ke semua chat tujuan. true bila minimal satu berhasil. */
    public function kirim(string $pesan, string $chat): bool
    {
        $token = (string) KredensialNms::ambil('telegram_token');
        $ok = false;
        foreach (self::daftarChat($chat) as $c) {
            try {
                $r = Http::withoutRedirecting()->timeout((int) config('nms.telegram.timeout', 10))->asForm()
                    ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                        'chat_id' => $c, 'text' => $pesan, 'parse_mode' => 'HTML', 'disable_web_page_preview' => 'true',
                    ]);
                if ($r->successful()) {
                    $ok = true;
                } else {
                    Log::info('NMS Telegram ditolak', ['chat' => $c, 'status' => $r->status(), 'alasan' => $r->json('description')]);
                }
            } catch (\Throwable $e) {
                Log::info('NMS Telegram gagal: ' . str_replace($token, '***', $e->getMessage())); // URL berisi token bot
            }
        }

        return $ok;
    }

    /** Kejadian titik peta pelanggan: link Google Maps bila koordinat titik diisi. */
    private function linkTitik(Kejadian $k): string
    {
        $maps = ! empty($k->titik_id) ? $k->titik?->linkMaps() : null;

        return $maps ? ' · <a href="' . e($maps) . '">lokasi</a>' : '';
    }

    private function nama(Kejadian $k): string
    {
        return $k->namaObjek();
    }
}

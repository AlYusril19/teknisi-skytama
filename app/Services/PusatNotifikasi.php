<?php

namespace App\Services;

use App\Models\ChatLaporan;
use App\Models\LaporanKerja;
use App\Models\Notifikasi;
use App\Models\UserApi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pusat notifikasi: riwayat notifikasi per user.
 *  - setiap pesan Telegram yang dikirim aplikasi (dicatat saat job SendTelegramNotification dibuat, jadi semua jalur ikut);
 *  - komentar laporan kerja untuk pembuat, tim, peserta diskusi, dan yang di-@mention (tautan ke laporannya).
 * Pencatatan tidak pernah menggagalkan proses utama (selalu try/catch). Akun nonaktif tidak dicatat.
 */
class PusatNotifikasi
{
    /** Riwayat lebih lama dari ini dihapus oleh jadwal harian. */
    public const SIMPAN_HARI = 90;

    /** Pesan sama ke user yang sama dalam rentang ini dianggap satu (admin yang berbagi chat Telegram). */
    private const JEDA_DUPLIKAT_DETIK = 60;

    /**
     * Simpan satu notifikasi untuk beberapa user. Mengembalikan jumlah baris yang ditulis.
     */
    public static function catat(iterable $userIds, string $jenis, string $judul, ?string $isi = null, ?string $url = null, ?int $laporanId = null): int
    {
        try {
            $ids = collect($userIds)->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique();
            if ($ids->isEmpty()) {
                return 0;
            }
            // akun nonaktif tidak menerima notifikasi apa pun (user yang belum ada di mirror tetap dicatat)
            $nonaktif = DB::table('users')->whereIn('id', $ids)->whereNotNull('status')
                ->whereRaw("TRIM(status) <> ''")->whereRaw("LOWER(TRIM(status)) <> 'aktif'")->pluck('id')->map(fn ($id) => (int) $id);
            $ids = $ids->diff($nonaktif);

            $judul = Str::limit(trim($judul) ?: 'Notifikasi', 185);
            $isi = $isi !== null ? Str::limit(trim($isi), 2000) : null;
            $url = $url ? Str::limit($url, 500, '') : null;

            $sudahAda = Notifikasi::whereIn('user_id', $ids)->where('judul', $judul)->where('isi', $isi)
                ->where('created_at', '>=', now()->subSeconds(self::JEDA_DUPLIKAT_DETIK))->pluck('user_id')->map(fn ($id) => (int) $id);

            $baris = $ids->diff($sudahAda)->map(fn ($id) => [
                'user_id' => $id, 'jenis' => $jenis, 'judul' => $judul, 'isi' => $isi, 'url' => $url,
                'laporan_id' => $laporanId, 'created_at' => now(), 'updated_at' => now(),
            ])->values()->all();
            if ($baris) {
                Notifikasi::insert($baris);
            }

            return count($baris);
        } catch (\Throwable $e) {
            Log::info('Riwayat notifikasi tidak tercatat: ' . $e->getMessage()); // mis. tabel belum dimigrasi

            return 0;
        }
    }

    /**
     * Catat pesan Telegram ke riwayat user pemilik chat tersebut (dicocokkan dari users.id_telegram).
     * Chat yang tidak dikenal (mis. grup) dilewati.
     */
    public static function catatTelegram(string $type, array $data): void
    {
        try {
            $chatId = trim((string) ($data['chat_id'] ?? ''));
            if ($chatId === '') {
                return;
            }
            $userIds = self::penerimaTelegram($chatId, $data['untuk_user'] ?? null);
            if ($userIds->isEmpty()) {
                return;
            }

            $teks = $type === 'photo' ? (string) ($data['caption'] ?? '') : (string) ($data['message'] ?? '');
            [$judul, $isi, $url] = self::uraiPesan($teks);
            if ($type === 'photo' && $judul === '') {
                $judul = 'Foto dari sistem';
            }

            self::catat($userIds, 'telegram', $judul, $isi, $url, self::laporanDariUrl($url));
        } catch (\Throwable $e) {
            Log::info('Riwayat Telegram tidak tercatat: ' . $e->getMessage());
        }
    }

    /**
     * Akun yang riwayatnya mencatat pesan ke $chatId.
     * - Pengirim menyebut penerima ($untukUser): hanya akun itu yang memang memakai chat tersebut.
     * - Tidak disebut dan chat dipakai beberapa akun: akun portal mitra dilewati bila ada akun internal
     *   (pesan tanpa penerima eksplisit adalah notifikasi internal: WO, KPI, aduan, laporan).
     */
    public static function penerimaTelegram(string $chatId, $untukUser = null): \Illuminate\Support\Collection
    {
        $akun = DB::table('users')->where('id_telegram', $chatId)->get(['id', 'role']);
        if ($untukUser !== null && $untukUser !== []) {
            $dituju = collect((array) $untukUser)->map(fn ($id) => (int) $id);

            return $akun->pluck('id')->map(fn ($id) => (int) $id)->intersect($dituju)->values();
        }
        if ($akun->count() > 1) {
            $internal = $akun->reject(fn ($u) => \App\Services\HakAkses::portal($u->role) === 'mitra');
            if ($internal->isNotEmpty()) {
                $akun = $internal;
            }
        }

        return $akun->pluck('id')->map(fn ($id) => (int) $id)->values();
    }

    /**
     * Pecah pesan Telegram (HTML) jadi judul (baris pertama), isi (sisanya, tanpa tag), dan tautan pertama.
     *
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    public static function uraiPesan(string $teks): array
    {
        $polos = html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], "\n", $teks)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $baris = collect(preg_split('/\R/u', $polos))->map(fn ($b) => trim($b));
        $judul = (string) $baris->first(fn ($b) => $b !== '', '');
        $sisa = $baris->slice((int) $baris->search($judul) + 1)->implode("\n");
        $isi = trim(preg_replace("/\n{3,}/", "\n\n", $sisa));

        $url = null;
        if (preg_match('~https?://[^\s<>"\']+~u', $polos, $m)) {
            $url = rtrim($m[0], '.,);:!?');
        }

        return [$judul, $isi !== '' ? $isi : null, $url];
    }

    /** Tautan ke laporan di aplikasi ini (/laporan-admin/12, /laporan/12, /notifikasi/laporan/12) → id laporan. */
    private static function laporanDariUrl(?string $url): ?int
    {
        if ($url && str_starts_with($url, rtrim(url('/'), '/'))
            && preg_match('~/(?:laporan-admin|laporan|laporan-mitra|notifikasi/laporan)/(\d+)(?:[/?#]|$)~', $url, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /** Tautan "buka laporan" yang sama untuk semua portal; tujuan akhirnya dipilih saat diklik (lihat PusatNotifikasiController::laporan). */
    public static function urlLaporan(int $laporanId): string
    {
        return route('notifikasi.laporan', $laporanId);
    }

    /**
     * Komentar baru di laporan → riwayat untuk pembuat, tim, peserta diskusi sebelumnya, dan yang di-@mention
     * (kecuali penulisnya sendiri).
     */
    public static function catatKomentar(LaporanKerja $laporan, ChatLaporan $komentar, array $mentions = []): void
    {
        try {
            $penulis = (int) $komentar->user_id;
            $penerima = collect(NotifikasiService::peserta($laporan))->pluck('id')
                ->merge(ChatLaporan::where('laporan_id', $laporan->id)->distinct()->pluck('user_id'))
                ->merge($mentions)
                ->map(fn ($id) => (int) $id)->unique()->reject(fn ($id) => $id === $penulis);
            if ($penerima->isEmpty()) {
                return;
            }

            $disebut = collect($mentions)->map(fn ($id) => (int) $id)->intersect($penerima);
            $lain = $penerima->diff($disebut);
            $nama = UserApi::getUserById($penulis)['name'] ?? 'Seseorang';
            $judulLaporan = NotifikasiService::judulLaporan($laporan);
            $tanggal = $laporan->tanggal_kegiatan ? \Carbon\Carbon::parse($laporan->tanggal_kegiatan)->translatedFormat('d M Y') : null;
            $isi = $nama . ': ' . Str::limit($komentar->isi, 300) . ($tanggal ? "\n" . $judulLaporan . ' · ' . $tanggal : '');
            $url = self::urlLaporan($laporan->id);

            self::catat($disebut, 'mention', 'Anda disebut di komentar ' . $judulLaporan, $isi, $url, $laporan->id);
            self::catat($lain, 'komentar', 'Komentar baru di ' . $judulLaporan, $isi, $url, $laporan->id);
        } catch (\Throwable $e) {
            Log::info('Riwayat komentar tidak tercatat: ' . $e->getMessage());
        }
    }

    /** Komentar laporan sudah dibaca (modal chat dibuka) → riwayat komentarnya ikut dibaca. */
    public static function tandaiKomentarDibaca(int $laporanId, $userId): void
    {
        try {
            Notifikasi::milik($userId)->belumDibaca()->where('laporan_id', $laporanId)
                ->whereIn('jenis', ['komentar', 'mention'])->update(['dibaca_at' => now()]);
        } catch (\Throwable $e) {
            // tabel belum ada
        }
    }

    public static function jumlahBelumDibaca($userId): int
    {
        try {
            return $userId ? Notifikasi::milik($userId)->belumDibaca()->count() : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Hapus riwayat lama (dijadwalkan harian). */
    public static function bersihkan(): int
    {
        return Notifikasi::where('created_at', '<', now()->subDays(self::SIMPAN_HARI))->delete();
    }
}

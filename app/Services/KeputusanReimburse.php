<?php

namespace App\Services;

use App\Models\Reimburse;
use App\Models\UserApi;
use Illuminate\Support\Facades\Log;

/**
 * Keputusan admin atas reimburse "diajukan": setujui (nominal bisa disesuaikan) atau tolak (alasan wajib).
 * Dipakai halaman Pengajuan Reimburse (satu per satu) dan Klaim per Teknisi (sekaligus banyak).
 * Keputusan + alasan tercatat sebagai komentar pengajuan.
 */
class KeputusanReimburse
{
    /** Mengembalikan isi komentar keputusan. Pemanggil memastikan status masih "diajukan". */
    public static function putuskan(Reimburse $r, string $aksi, $nominalDisetujui = null, ?string $catatan = null): string
    {
        $setuju = $aksi === 'setujui';
        $catatan = filled($catatan) ? trim($catatan) : null;
        $r->update([
            'status' => $setuju ? 'disetujui' : 'ditolak',
            'nominal_disetujui' => $setuju ? (filled($nominalDisetujui) ? $nominalDisetujui : $r->nominal) : null,
            'catatan_admin' => $catatan,
            'diproses_oleh' => session('user_name'),
            'diproses_pada' => now(),
        ]);

        $isi = $setuju
            ? 'Disetujui Rp' . number_format((float) $r->nominal_disetujui, 0, ',', '.') . ($catatan ? '. Catatan: ' . $catatan : '.')
            : 'Ditolak. Alasan: ' . $catatan;
        KomentarReimburse::tambah($r, $isi);

        return $isi;
    }

    /** Satu pesan ringkas ke teknisi untuk keputusan banyak pengajuan sekaligus (Telegram, atau pusat notifikasi). */
    public static function kabariRingkas(int $userId, string $judul, string $isi): void
    {
        try {
            $chatId = trim((string) (UserApi::getUserById($userId)['id_telegram'] ?? ''));
            if ($chatId !== '') {
                $esc = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $pesan = '<b>' . $esc($judul) . "</b>\n" . $esc($isi) . "\n\nBuka: " . $esc(route('reimburse-saya.index'));
                \App\Jobs\SendTelegramNotification::dispatchAfterResponse('message', ['message' => $pesan, 'chat_id' => $chatId], session('api_token'));

                return;
            }
            PusatNotifikasi::catat([$userId], 'reimburse', $judul, $isi, route('reimburse-saya.index'));
        } catch (\Throwable $e) {
            Log::warning('Gagal kirim notifikasi keputusan reimburse user ' . $userId . ': ' . $e->getMessage());
        }
    }
}

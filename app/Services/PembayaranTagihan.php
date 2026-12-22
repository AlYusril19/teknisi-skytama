<?php

namespace App\Services;

use App\Models\Pembayaran;
use App\Models\Penagihan;
use Illuminate\Support\Facades\Log;

/**
 * Aturan uang masuk (integrasi finance tahap 2):
 * - pembayaran tidak pernah dihapus; "hapus" = batal (status cancel + dibatalkan_*), baris tetap ada untuk finance;
 * - status tagihan dihitung dari total pembayaran sah, tanpa menimpa status pembayaran lain;
 * - konfirmasi & pembatalan tercatat (siapa, kapan) dan masuk audit log.
 */
class PembayaranTagihan
{
    /** Status penagihan dari pembayaran sah: baru / angsur / lunas. Tanggal lunas lama dipertahankan. */
    public static function perbaruiStatus(Penagihan $penagihan): void
    {
        $penagihan->load('laporan_kerja.tagihan', 'penjualan', 'pembayaran');
        $dibayar = $penagihan->totalDikonfirmasi();
        $total = $penagihan->totalNominal();
        if ($dibayar <= 0) {
            $penagihan->update(['status' => 'baru', 'tanggal_lunas' => null]);
        } elseif ($dibayar < $total) {
            $penagihan->update(['status' => 'angsur', 'tanggal_lunas' => null]);
        } else {
            $penagihan->update(['status' => 'lunas', 'tanggal_lunas' => $penagihan->tanggal_lunas ?: now()]);
        }
    }

    /** Konfirmasi pembayaran mitra (pending -> transfer). Isian pengirim dari admin hanya mengisi / melengkapi. */
    public static function konfirmasi(Pembayaran $pembayaran, array $isianPengirim = []): void
    {
        $isian = array_filter(Pembayaran::isianPengirim($isianPengirim), fn ($v) => $v !== null);
        $pembayaran->fill($isian + [
            'status' => 'transfer',
            'tanggal_konfirmasi' => now(),
            'dikonfirmasi_oleh' => session('user_id'),
            'dikonfirmasi_at' => now(),
        ]);
        [$sebelum, $sesudah] = Audit::perubahan($pembayaran);
        $pembayaran->save();
        self::perbaruiStatus(Penagihan::findOrFail($pembayaran->penagihan_id));
        Audit::catat('pembayaran.konfirmasi', $pembayaran, null, 'Konfirmasi pembayaran ' . formatRupiah($pembayaran->jumlah_dibayar)
            . ' inv ' . self::inv($pembayaran), $sebelum, $sesudah);
    }

    /** Batalkan pembayaran (pengganti hapus permanen). Baris & bukti bayar tetap disimpan. */
    public static function batalkan(Pembayaran $pembayaran, ?string $alasan = null, string $aksi = 'pembayaran.batal'): void
    {
        $alasan = trim((string) $alasan) ?: null;
        $pembayaran->fill([
            'status' => 'cancel',
            'tanggal_konfirmasi' => null, // perilaku lama: pembatalan mengosongkan tanggal konfirmasi
            'dibatalkan_oleh' => session('user_id'),
            'dibatalkan_at' => now(),
            'alasan_batal' => $alasan ? mb_substr($alasan, 0, 255) : null,
        ]);
        [$sebelum, $sesudah] = Audit::perubahan($pembayaran);
        $pembayaran->save();
        self::perbaruiStatus(Penagihan::findOrFail($pembayaran->penagihan_id));
        Audit::catat($aksi, $pembayaran, null, 'Batalkan pembayaran ' . formatRupiah($pembayaran->jumlah_dibayar)
            . ' inv ' . self::inv($pembayaran) . ($alasan ? ' (' . $alasan . ')' : ''), $sebelum, $sesudah);
    }

    /** Pembayaran yang langsung dicatat admin (manual / mitra luar) dianggap sudah dikonfirmasi oleh pencatatnya. */
    public static function kolomDicatatAdmin(): array
    {
        return [
            'tanggal_konfirmasi' => now(),
            'dikonfirmasi_oleh' => session('user_id'),
            'dikonfirmasi_at' => now(),
        ];
    }

    /** Notifikasi setelah data tersimpan: gagal kirim tidak boleh menjadi error, agar pembayaran tidak dicatat / dikirim dua kali. */
    public static function kabari(callable $kirim): void
    {
        try {
            $kirim();
        } catch (\Throwable $e) {
            Log::warning('Notifikasi pembayaran gagal: ' . $e->getMessage());
        }
    }

    private static function inv(Pembayaran $pembayaran): string
    {
        $penagihan = Penagihan::find($pembayaran->penagihan_id);

        return $penagihan ? $penagihan->nomorInvoice() : (string) $pembayaran->penagihan_id;
    }
}

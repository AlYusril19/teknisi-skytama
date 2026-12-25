<?php

namespace App\Services;

use ApiResponse;
use App\Models\LaporanKerja;
use App\Models\Penagihan;
use App\Models\Penjualan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Buat tagihan satu customer untuk satu bulan (laporan selesai + penjualan barang Gudang).
 * Data Gudang dibaca SEBELUM transaksi dan ditolak bila gagal, lalu semuanya disimpan sekaligus, jadi tidak ada tagihan
 * kosong / setengah jadi (T3). Barang customer non-mitra ditagih di web gudang, tidak diikutkan (T4).
 */
class PembuatanTagihan
{
    public const PESAN_GUDANG = 'Data barang dari web gudang tidak bisa dibaca.';

    /** Barang customer ini ditagih di web gudang (bukan akun mitra). Respons tanpa field mitra_id = aturan lama. */
    public static function barangDitagihGudang(array $customer): bool
    {
        return array_key_exists('mitra_id', $customer) && empty($customer['mitra_id']);
    }

    /**
     * Penjualan ini ditagih di web gudang, mis. sudah dibayar di sana sebelum customernya menjadi mitra (G1 / T4 tahap B).
     * Field tidak ada (gudang versi lama) = ditagih di teknisi seperti dulu.
     */
    public static function milikGudang(array $penjualan): bool
    {
        return (bool) ($penjualan['ditagih_gudang'] ?? false);
    }

    /**
     * Penjualan Gudang customer pada bulan itu yang ditagih di teknisi. $dilewati = jumlah yang ditagih di web gudang.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws InvalidArgumentException bila Gudang tidak terjangkau atau responsnya bukan daftar penjualan
     */
    public static function penjualanGudang($customerId, $bulan, $tahun, ?int &$dilewati = null): array
    {
        try {
            $respons = ApiResponse::get('/api/get-penjualan-mitra/' . (int) $customerId . '?bulan=' . (int) $bulan . '&tahun=' . (int) $tahun);
            $data = $respons->successful() ? $respons->json() : null;
        } catch (\Throwable $e) {
            $data = null;
        }
        $sah = is_array($data) && collect($data)->every(fn ($p) => is_array($p) && isset($p['id'], $p['tanggal_penjualan']) && is_numeric($p['total_harga'] ?? null));
        if (! $sah) {
            throw new InvalidArgumentException(self::PESAN_GUDANG . ' Tagihan belum dibuat, coba lagi beberapa saat.');
        }

        $tagih = array_values(array_filter($data, fn ($p) => ! self::milikGudang($p)));
        $dilewati = count($data) - count($tagih);

        return $tagih;
    }

    /** @throws InvalidArgumentException dengan pesan siap tampil */
    public static function buat(array $customer, int $bulan, int $tahun, string $tanggal, ?string $keterangan): Penagihan
    {
        $customerId = $customer['id'];
        $barang = self::barangDitagihGudang($customer) ? [] : self::penjualanGudang($customerId, $bulan, $tahun);

        // tombol tertekan dua kali: yang kedua menunggu giliran ditolak, bukan membuat tagihan kedua
        $kunci = Cache::lock('buat-tagihan-' . $customerId, 60);
        if (! $kunci->get()) {
            throw new InvalidArgumentException('Tagihan customer ini sedang dibuat. Tunggu sebentar lalu muat ulang.');
        }
        try {
            return DB::transaction(function () use ($customer, $customerId, $bulan, $tahun, $tanggal, $keterangan, $barang) {
                $laporan = LaporanKerja::whereMonth('tanggal_kegiatan', $bulan)->whereYear('tanggal_kegiatan', $tahun)
                    ->where('status', 'selesai')->where('customer_id', $customerId)->whereNull('penagihan_id')
                    ->lockForUpdate()->get(['id', 'diskon']);
                $sudah = Penjualan::whereIn('penjualan_id', array_map(fn ($p) => (string) $p['id'], $barang))
                    ->pluck('penjualan_id')->map(fn ($id) => (string) $id)->flip();
                $barang = collect($barang)->unique('id')->reject(fn ($p) => isset($sudah[(string) $p['id']]));
                if ($laporan->isEmpty() && $barang->isEmpty()) {
                    throw new InvalidArgumentException('Tidak ada data tagihan');
                }

                $penagihan = Penagihan::create([
                    'customer_id' => $customerId,
                    'user_id' => session('user_id'),
                    'tanggal_tagihan' => $tanggal,
                    'status' => 'baru',
                    'diskon' => $laporan->isEmpty() ? 0 : $laporan->sum('diskon') / $laporan->count(),
                    'keterangan' => $keterangan,
                    'pelanggan_nama' => isset($customer['nama']) ? mb_substr((string) $customer['nama'], 0, 150) : null,
                    'pelanggan_mitra_id' => ($customer['mitra_id'] ?? null) ?: null,
                ]);
                if ($laporan->isNotEmpty()) {
                    LaporanKerja::whereIn('id', $laporan->pluck('id'))->update(['penagihan_id' => $penagihan->id]);
                }
                foreach ($barang as $p) {
                    Penjualan::create([
                        'penjualan_id' => $p['id'],
                        'penagihan_id' => $penagihan->id,
                        'total_biaya' => $p['total_harga'],
                        'tanggal_penjualan' => $p['tanggal_penjualan'],
                    ]);
                }
                DiskonTagihan::bekukan($penagihan->refresh()); // total invoice dibekukan untuk finance

                return $penagihan;
            });
        } finally {
            $kunci->release();
        }
    }
}

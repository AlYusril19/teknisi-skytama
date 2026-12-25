<?php

namespace App\Services;

use App\Models\Penagihan;
use Illuminate\Support\Carbon;

/**
 * Bandingkan salinan barang di tagihan dengan penjualan di web gudang (kebutuhan web finance T8).
 * Hanya memberi tahu; tagihan tidak pernah diubah dari sini.
 */
class PeriksaBarangGudang
{
    /**
     * @return array{gagal: bool, beda: array<int, array{id: int, hilang: bool, tagihan: float, gudang: ?float, tanggal_tagihan: string, tanggal_gudang: ?string}>}
     *               gagal = gudang tidak bisa dibaca, jadi barang yang tidak ditemukan belum tentu hilang
     */
    public static function periksa(Penagihan $penagihan): array
    {
        $barang = $penagihan->penjualan->filter(fn ($p) => ctype_digit((string) $p->penjualan_id))->keyBy(fn ($p) => (int) $p->penjualan_id);
        $gudang = [];
        foreach ($barang->keys()->chunk(PenjualanGudang::BATAS_PER_REQUEST) as $ids) {
            try {
                $respons = \ApiResponse::get('/api/get-penjualan-by-ids?ids=' . $ids->implode(','));
                $data = $respons->successful() ? $respons->json() : null;
            } catch (\Throwable $e) {
                $data = null;
            }
            if (! is_array($data) || ! array_is_list($data)) {
                return ['gagal' => true, 'beda' => []];
            }
            $gudang += collect($data)->filter(fn ($p) => is_array($p) && isset($p['id']))->keyBy('id')->all();
        }

        $beda = [];
        foreach ($barang as $id => $salinan) {
            $asli = $gudang[$id] ?? null;
            $tanggal = Carbon::parse($salinan->tanggal_penjualan)->toDateString();
            $tanggalGudang = isset($asli['tanggal_penjualan']) ? Carbon::parse($asli['tanggal_penjualan'])->toDateString() : null;
            $nilaiGudang = isset($asli['total_harga']) ? (float) $asli['total_harga'] : null;
            if ($asli === null || $tanggalGudang !== $tanggal || round((float) $nilaiGudang) !== round((float) $salinan->total_biaya)) {
                $beda[] = ['id' => $id, 'hilang' => $asli === null, 'tagihan' => (float) $salinan->total_biaya, 'gudang' => $nilaiGudang,
                    'tanggal_tagihan' => $tanggal, 'tanggal_gudang' => $tanggalGudang];
            }
        }

        return ['gagal' => false, 'beda' => $beda];
    }
}

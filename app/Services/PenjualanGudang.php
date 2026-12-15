<?php

namespace App\Services;

/**
 * Detail penjualan Gudang untuk banyak id sekaligus.
 *
 * Dulu halaman penagihan memanggil GET /api/get-penjualan-by-id/{id} satu per satu (1 request HTTP per
 * penjualan). Kini satu request GET /api/get-penjualan-by-ids (Gudang v1.7) per 200 id. Isi tiap elemen
 * sama persis dengan get-penjualan-by-id. Id yang tidak ada di hasil (Gudang versi lama, request gagal,
 * atau data terhapus) tetap diambil dengan cara lama, jadi hasil akhirnya tidak berubah.
 */
class PenjualanGudang
{
    public const BATAS_PER_REQUEST = 200;

    /**
     * @param  iterable<int|string>  $ids
     * @return array<int, mixed> id penjualan => respons seperti GET /api/get-penjualan-by-id/{id}
     */
    public static function ambilBanyak(iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $hasil = [];

        foreach ($ids->chunk(self::BATAS_PER_REQUEST) as $potongan) {
            try {
                $response = \ApiResponse::get('/api/get-penjualan-by-ids?ids=' . $potongan->implode(','));
                $data = $response->successful() ? $response->json() : null;
            } catch (\Throwable $e) {
                $data = null; // Gudang tidak terjangkau: biarkan cara lama di bawah yang menentukan
            }

            if (is_array($data) && array_is_list($data)) {
                foreach ($data as $penjualan) {
                    if (is_array($penjualan) && isset($penjualan['id'])) {
                        $hasil[(int) $penjualan['id']] = $penjualan;
                    }
                }
            }
        }

        foreach ($ids as $id) {
            if (! array_key_exists($id, $hasil)) {
                $hasil[$id] = \ApiResponse::get('/api/get-penjualan-by-id/' . $id)->json();
            }
        }

        return $hasil;
    }
}

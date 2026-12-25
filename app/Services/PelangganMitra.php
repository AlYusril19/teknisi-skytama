<?php

namespace App\Services;

use ApiResponse;
use Illuminate\Support\Collection;

/**
 * Data pelanggan (customer Gudang) milik akun mitra. Akun yang belum dihubungkan (customers.mitra_id kosong) = daftar kosong:
 * selalu saring dengan whereIn($ids), jangan where('customer_id', null) karena itu memuat data pihak lain.
 */
class PelangganMitra
{
    /** @return array{ids: Collection<int, int>, keterangan: ?string} keterangan = 'belum_terhubung' | 'gudang_gagal' | null */
    public static function untuk($userId): array
    {
        $respons = ApiResponse::get('/api/get-customer');
        $data = $respons->json();
        if (! $respons->successful() || ! is_array($data) || ! array_is_list($data)) {
            return ['ids' => collect(), 'keterangan' => 'gudang_gagal'];
        }
        $ids = collect($data)->where('mitra_id', $userId)->pluck('id')->filter()->map(fn ($id) => (int) $id)->values();

        return ['ids' => $ids, 'keterangan' => $ids->isEmpty() ? 'belum_terhubung' : null];
    }
}

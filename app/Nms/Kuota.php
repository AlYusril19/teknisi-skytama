<?php

namespace App\Nms;

use Illuminate\Support\Facades\DB;

/** Kuota (byte) pelanggan: hari ini dari sampel mentah, bulan ini = rollup harian bulan berjalan + hari ini. PPPoE & mitra. */
class Kuota
{
    /** @return array<int, array{hari: int, bulan: int}> */
    public static function hitung(string $awalan, string $kolomId, ?array $ids = null): array
    {
        $hariIni = now()->startOfDay();
        $q = DB::table($awalan . '_sampel')->where('waktu', '>=', $hariIni)
            ->selectRaw("{$kolomId} as kid, COALESCE(SUM(byte_unduh), 0) as u, COALESCE(SUM(byte_unggah), 0) as g")->groupBy($kolomId);
        $ids !== null && $q->whereIn($kolomId, $ids);
        $hari = $q->get()->keyBy('kid');
        $q = DB::table($awalan . '_rollup')->where('tingkat', 'hari')->where('waktu', '>=', now()->startOfMonth())->where('waktu', '<', $hariIni)
            ->selectRaw("{$kolomId} as kid, SUM(byte_unduh) as u, SUM(byte_unggah) as g")->groupBy($kolomId);
        $ids !== null && $q->whereIn($kolomId, $ids);
        $bulan = $q->get()->keyBy('kid');

        $hasil = [];
        foreach ($hari->keys()->merge($bulan->keys())->unique() as $id) {
            $h = $hari->get($id);
            $b = $bulan->get($id);
            $hasil[$id] = [
                'hari' => (int) ($h->u ?? 0) + (int) ($h->g ?? 0),
                'bulan' => (int) ($h->u ?? 0) + (int) ($h->g ?? 0) + (int) ($b->u ?? 0) + (int) ($b->g ?? 0),
            ];
        }

        return $hasil;
    }
}

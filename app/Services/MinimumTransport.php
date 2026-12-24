<?php

namespace App\Services;

use App\Models\Biaya;
use App\Models\LaporanKerja;
use App\Models\Tagihan;
use Illuminate\Support\Facades\Schema;

/**
 * Pengecualian transport: jarak mitra di bawah minimum KM = seluruh Biaya Transport (uang transport, BBM, ganti waktu) Rp0.
 * Diterapkan SESUDAH mesin hitung (rumus lama maupun baru) selesai, jadi rumusnya sendiri tidak berubah.
 *
 *  - Batas: biaya.transport_min_km per mitra, kosong = `transport_min_km` di Pengaturan Tagihan. 0 = tanpa minimum (default).
 *  - Yang dibandingkan: jarak sekali jalan yang diisi admin (tanpa toleransi). Tepat di batas = tetap ditagih.
 *  - Jarak kosong / 0 = belum diisi: tetap ditagih, admin diberi peringatan.
 */
class MinimumTransport
{
    public static function adaKolom(): bool
    {
        try {
            return Schema::hasColumn('biaya', 'transport_min_km');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Batas yang berlaku untuk mitra ini (0 = tanpa minimum). */
    public static function batas(?Biaya $biaya): float
    {
        $khusus = $biaya?->transport_min_km;

        return max(0.0, $khusus !== null && $khusus !== '' ? (float) $khusus : PengaturanTagihan::angka('transport_min_km'));
    }

    /**
     * Nolkan baris Biaya Transport pada hasil mesin hitung bila jaraknya di bawah minimum.
     *
     * @param array $hasil hasil mesin hitung: ['ok' => bool, 'baris' => [...], 'total'?, 'peringatan'?]
     * @param Biaya|null $biayaLuar Biaya sementara mitra tidak terdaftar (jarak dari form Accept)
     */
    public static function terapkan(LaporanKerja $laporan, array $hasil, ?Biaya $biayaLuar = null): array
    {
        if (empty($hasil['ok']) || ! $laporan->ditagihkan()) {
            return $hasil;
        }
        $kena = array_keys(array_filter($hasil['baris'], fn ($b) => str_starts_with($b['nama'], 'Biaya Transport')));
        $biaya = $laporan->isMitraLuar() ? $biayaLuar : Biaya::where('customer_id', $laporan->customer_id)->first();
        $batas = self::batas($biaya);
        if (! $kena || $batas <= 0) {
            return $hasil;
        }

        $jarak = (float) ($biaya->jarak_tempuh ?? 0);
        if ($jarak <= 0) {
            $hasil['peringatan'][] = 'Jarak tempuh mitra ini belum diisi, jadi minimum ' . self::km($batas) . ' km belum bisa dicek. Transport tetap ditagih.';

            return $hasil;
        }
        if (round($jarak, 2) >= round($batas, 2)) {
            return $hasil;
        }

        $alasan = 'Tidak ditagih: jarak ' . self::km($jarak) . ' km, di bawah minimum ' . self::km($batas) . ' km';
        foreach ($kena as $i) {
            $b = $hasil['baris'][$i];
            $b['rincian'] = ($b['rincian'] ?? []) + ['bebas_transport' => [
                'jarak_km' => $jarak,
                'minimum_km' => $batas,
                'nilai_semula' => round((float) $b['total']),
                'alasan' => $alasan,
            ]];
            $b['total'] = 0;
            $b['sebelum_diskon'] = 0; // bukan potongan diskon: di finance tercatat 0, bukan diskon 100%
            $hasil['baris'][$i] = $b;
        }
        if (isset($hasil['total'])) {
            $hasil['total'] = array_sum(array_column($hasil['baris'], 'total'));
        }
        $hasil['peringatan'][] = 'Transport ' . lcfirst($alasan) . '.';

        return $hasil;
    }

    /** Alasan untuk admin pada baris tagihan tersimpan (null = bukan pengecualian, atau nominalnya sudah diisi manual). */
    public static function alasan(Tagihan $t): ?string
    {
        $r = is_array($t->rincian) ? $t->rincian : [];

        return (float) $t->total_biaya == 0.0 ? ($r['bebas_transport']['alasan'] ?? null) : null;
    }

    /** 5.00 → "5", 2.5 → "2,5". */
    public static function km($angka): string
    {
        return rtrim(rtrim(number_format((float) $angka, 2, ',', ''), '0'), ',');
    }
}

<?php

namespace App\Services;

use App\Models\WorkOrderPelanggan;
use App\Services\Billing\BillingClient;
use App\Services\Billing\BillingTidakTersedia;
use Illuminate\Support\Facades\Cache;

/**
 * User PPPoE pelanggan work order, dibaca dari pemetaan PPPoE di Billing (hanya baca).
 * Hasil Billing disimpan di cache 10 menit. Bila Billing mati, cache kosong disimpan 1 menit
 * dan halaman WO tetap tampil tanpa PPPoE.
 */
class PppoePelanggan
{
    public const CACHE = 'billing:pppoe-wo';

    /**
     * @param  iterable<WorkOrderPelanggan>  $pelanggan
     * @return array<int, string> kunci = id work_order_pelanggan, isi = user PPPoE (dipisah koma bila lebih dari satu)
     */
    public static function untuk(iterable $pelanggan): array
    {
        $daftar = collect($pelanggan)->filter(fn ($p) => $p instanceof WorkOrderPelanggan);
        if ($daftar->isEmpty()) {
            return [];
        }
        $hasil = [];
        $peta = null;
        foreach ($daftar as $p) {
            $s = (array) $p->snapshot;
            if (! empty($s['pppoe'])) {
                $hasil[$p->id] = (string) $s['pppoe'];

                continue;
            }
            if ($p->manual || (empty($s['layanan']['id']) && empty($s['kode']))) {
                continue;
            }
            $peta ??= self::peta();
            $layananId = (int) ($s['layanan']['id'] ?? 0);
            $user = $layananId && isset($peta['layanan'][$layananId])
                ? [$peta['layanan'][$layananId]]
                : ($peta['kode'][mb_strtolower((string) ($s['kode'] ?? ''))] ?? []);
            if ($user) {
                $hasil[$p->id] = implode(', ', array_unique($user));
            }
        }

        return $hasil;
    }

    /** @return array{layanan: array<int, string>, kode: array<string, array<int, string>>} */
    public static function peta(): array
    {
        $ada = Cache::get(self::CACHE);
        if (is_array($ada)) {
            return $ada;
        }
        $billing = app(BillingClient::class);
        $kosong = ['layanan' => [], 'kode' => []];
        if (! $billing->siap()) {
            return $kosong;
        }
        try {
            $peta = $kosong;
            foreach ($billing->daftarPppoe() as $c) {
                if ($c['service_id']) {
                    $peta['layanan'][$c['service_id']] = $c['pppoe'];
                }
                if ($c['kode']) {
                    $peta['kode'][mb_strtolower($c['kode'])][] = $c['pppoe'];
                }
            }
            Cache::put(self::CACHE, $peta, 600);

            return $peta;
        } catch (BillingTidakTersedia $e) {
            Cache::put(self::CACHE, $kosong, 60);

            return $kosong;
        }
    }
}

<?php

namespace App\Services\Billing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klien API Billing Skytama (master pelanggan internet).
 *
 * Endpoint yang dipakai (sudah diperiksa di kode Billing, docs/API.md bagian 3):
 *  - GET /api/v1/customers?search=&status=&page=&per_page=   cari di kode, nama KTP, alias, no. HP
 *  - GET /api/v1/customers/{id | customer_code}              detail + services[] (paket, status layanan)
 *  - GET /api/v1/collection/villages                         daftar desa + jumlah pelanggan
 *  - GET /api/v1/customer-ratings?customer_codes=|village=   rating semu 1–10 (prioritas gangguan)
 *  - GET /api/v1/network/routers                            router MikroTik (last_seen_at, last_status)
 *  - GET /api/v1/network/mappings?state=offline              layanan PPPoE yang sedang offline (dipoll Billing tiap 5 menit)
 * Autentikasi server-ke-server: header X-API-Key (hak baca default Billing sudah cukup).
 * Web teknisi TIDAK menulis apa pun ke Billing.
 */
class BillingClient
{
    private const CACHE_DETIK = 60;

    public function siap(): bool
    {
        return filled(config('services.billing.url')) && filled(config('services.billing.key'));
    }

    /**
     * @return array{data: array<int, array>, meta: array}
     *
     * @throws BillingTidakTersedia
     */
    public function cariPelanggan(string $cari, int $halaman = 1, ?string $status = null, int $perHalaman = 15): array
    {
        $query = array_filter([
            'search' => trim($cari),
            'status' => $status,
            'page' => max(1, $halaman),
            'per_page' => min(100, max(1, $perHalaman)),
        ], fn ($v) => $v !== null && $v !== '');

        return Cache::remember('billing:cari:' . md5(json_encode($query)), self::CACHE_DETIK, function () use ($query) {
            $json = $this->get('customers', $query);

            return [
                'data' => array_values($json['data'] ?? []),
                'meta' => $json['meta'] ?? ['current_page' => 1, 'last_page' => 1, 'total' => count($json['data'] ?? [])],
            ];
        });
    }

    /**
     * Detail pelanggan, atau null jika tidak ditemukan / diarsipkan.
     *
     * @throws BillingTidakTersedia
     */
    public function pelanggan(int|string $idAtauKode, bool $termasukArsip = false): ?array
    {
        $idAtauKode = trim((string) $idAtauKode);
        if ($idAtauKode === '' || ! preg_match('/^[A-Za-z0-9_-]{1,40}$/', $idAtauKode)) {
            return null;
        }
        $kunci = 'billing:pelanggan:' . strtoupper($idAtauKode) . ($termasukArsip ? ':arsip' : '');

        return Cache::remember($kunci, self::CACHE_DETIK, function () use ($idAtauKode, $termasukArsip) {
            $json = $this->get('customers/' . rawurlencode($idAtauKode), $termasukArsip ? ['include_archived' => 1] : [], true);

            return $json['data'] ?? null;
        }) ?: null;
    }

    /**
     * Daftar desa pelanggan di Billing beserta jumlah pelanggannya.
     * Sumber: GET /api/v1/collection/villages (izin collection.view, termasuk hak baca bawaan API key).
     *
     * @return array<int, array{nama: string, jumlah: int}>
     *
     * @throws BillingTidakTersedia
     */
    public function daftarDesa(): array
    {
        return Cache::remember('billing:desa', 600, function () {
            $json = $this->get('collection/villages');

            return collect($json['data'] ?? [])
                ->filter(fn ($d) => filled($d['name'] ?? null))
                ->map(fn ($d) => ['nama' => (string) $d['name'], 'jumlah' => (int) ($d['customers'] ?? 0)])
                ->values()->all();
        });
    }

    /**
     * Rating semu 1–10 untuk sejumlah pelanggan (GET customer-ratings?customer_codes=...).
     * Pelanggan yang belum dinilai Billing tidak ada di hasil.
     *
     * @param  string[]  $kode
     * @return array<string, array{score:int, score_raw:float, tier:string, tier_label:?string}>  kunci = kode pelanggan
     *
     * @throws BillingTidakTersedia
     */
    public function ratingPelanggan(array $kode): array
    {
        $kode = array_values(array_unique(array_filter(array_map(fn ($k) => strtoupper(trim((string) $k)), $kode),
            fn ($k) => preg_match('/^[A-Z0-9_-]{1,40}$/', $k))));
        $hasil = [];
        foreach (array_chunk($kode, 100) as $potong) {
            $hasil += Cache::remember('billing:rating:' . md5(implode(',', $potong)), 600, function () use ($potong) {
                $json = $this->get('customer-ratings', ['customer_codes' => implode(',', $potong), 'per_page' => 100]);

                return collect($json['data'] ?? [])->filter(fn ($r) => filled($r['customer']['customer_code'] ?? null))
                    ->mapWithKeys(fn ($r) => [strtoupper($r['customer']['customer_code']) => self::ringkasRating($r)])->all();
            });
        }

        return $hasil;
    }

    /**
     * Rating seluruh pelanggan satu desa, tertinggi dulu (GET customer-ratings?village=...).
     *
     * @return array<int, array{kode:string, nama:string, score:int, score_raw:float, tier:string}>
     *
     * @throws BillingTidakTersedia
     */
    public function ratingDesa(string $desa): array
    {
        $desa = trim($desa);
        if ($desa === '') {
            return [];
        }

        return Cache::remember('billing:rating-desa:' . md5(mb_strtolower($desa)), 600, function () use ($desa) {
            $semua = [];
            $maksHalaman = (int) ceil(max(100, (int) config('fsm.maks_rating_desa', 500)) / 100);
            for ($hal = 1; $hal <= $maksHalaman; $hal++) {
                $json = $this->get('customer-ratings', ['village' => $desa, 'sort' => 'score_desc', 'per_page' => 100, 'page' => $hal]);
                foreach ($json['data'] ?? [] as $r) {
                    $semua[] = self::ringkasRating($r) + [
                        'kode' => (string) ($r['customer']['customer_code'] ?? ''),
                        'nama' => (string) ($r['customer']['display_name'] ?? $r['customer']['name'] ?? ''),
                    ];
                }
                if ($hal >= (int) ($json['meta']['last_page'] ?? 1)) {
                    break;
                }
            }

            return $semua;
        });
    }

    /**
     * Router MikroTik di Billing (tanpa cache: dipakai pemantau gangguan).
     *
     * @return array<int, array{id:int, nama:string, aktif:bool, last_seen_at:?string, last_status:?string}>
     *
     * @throws BillingTidakTersedia
     */
    public function routerJaringan(): array
    {
        $json = $this->get('network/routers');

        return collect($json['data'] ?? [])->map(fn ($r) => [
            'id' => (int) ($r['id'] ?? 0),
            'nama' => (string) ($r['name'] ?? ('Router #' . ($r['id'] ?? '?'))),
            'aktif' => (bool) ($r['is_active'] ?? true),
            'last_seen_at' => $r['last_seen_at'] ?? null,
            'last_status' => $r['last_status'] ?? null,
            'last_checked_at' => $r['last_checked_at'] ?? null, // kapan Billing terakhir mencoba menghubungi router
        ])->filter(fn ($r) => $r['id'] > 0)->values()->all();
    }

    /**
     * Semua layanan (aktif / suspend / pending) yang PPPoE-nya offline menurut Billing (sudah dipetakan).
     * Hasil Billing tetap memuat layanan terisolir (secret disabled / profile isolir), jadi status layanan,
     * network_state, profile, dan paket ikut dibawa supaya pemantau bisa mengecualikannya (Tahap 5).
     *
     * @return array<int, array{service_id:int, kode:?string, nama:?string, router_id:?int, router_nama:?string, pppoe:?string, last_synced_at:?string,
     *     status_layanan:?string, state:?string, profile:?string, profile_asal:?string, paket:?string}>
     *
     * @throws BillingTidakTersedia
     */
    public function layananOffline(int $maksHalaman = 50): array
    {
        $hasil = [];
        for ($hal = 1; $hal <= $maksHalaman; $hal++) {
            $json = $this->get('network/mappings', ['state' => 'offline', 'per_page' => 100, 'page' => $hal]);
            foreach ($json['data'] ?? [] as $m) {
                if (empty($m['service_id'])) {
                    continue;
                }
                $hasil[] = [
                    'service_id' => (int) $m['service_id'],
                    'kode' => $m['customer']['customer_code'] ?? null,
                    'nama' => $m['customer']['name'] ?? null,
                    'router_id' => isset($m['router']['id']) ? (int) $m['router']['id'] : null,
                    'router_nama' => $m['router']['name'] ?? null,
                    'pppoe' => $m['pppoe_username'] ?? null,
                    'last_synced_at' => $m['last_synced_at'] ?? null,
                    'status_layanan' => $m['service_status'] ?? null,
                    'state' => $m['network_state'] ?? null,
                    'profile' => $m['secret_profile'] ?? null,
                    'profile_asal' => $m['original_profile'] ?? null,
                    'paket' => $m['package'] ?? null,
                ];
            }
            if ($hal >= (int) ($json['meta']['last_page'] ?? 1)) {
                break;
            }
        }

        return $hasil;
    }

    private static function ringkasRating(array $r): array
    {
        return [
            'score' => (int) ($r['score'] ?? 0),
            'score_raw' => (float) ($r['score_raw'] ?? 0),
            'tier' => (string) ($r['tier'] ?? ''),
            'tier_label' => $r['tier_label'] ?? null,
        ];
    }

    /**
     * Snapshot data pelanggan yang disimpan di work order, supaya histori tetap konsisten
     * walau data di Billing berubah kemudian.
     */
    public static function snapshot(array $p, ?int $layananId = null): array
    {
        $layanan = collect($p['services'] ?? []);
        $dipilih = $layananId ? $layanan->firstWhere('id', $layananId) : null;
        $dipilih ??= $layanan->firstWhere('status', 'active') ?? $layanan->first();

        return [
            'id' => $p['id'] ?? null,
            'kode' => $p['customer_code'] ?? null,
            'nama' => $p['name'] ?? null,
            'alias' => $p['alias'] ?? null,
            'telepon' => $p['phone'] ?? null,
            'alamat' => $p['address'] ?? null,
            'desa' => $p['village'] ?? null,
            'lokasi_pemasangan' => $p['installation_location'] ?? null,
            'latitude' => $p['latitude'] ?? null,
            'longitude' => $p['longitude'] ?? null,
            'google_maps_url' => $p['google_maps_url'] ?? null,
            'status' => $p['status'] ?? null,
            'layanan' => $dipilih ? [
                'id' => $dipilih['id'] ?? null,
                'nomor' => $dipilih['service_number'] ?? null,
                'paket' => $dipilih['package']['name'] ?? null,
                'kecepatan' => isset($dipilih['package'])
                    ? trim(($dipilih['package']['download_speed'] ?? '') . ' / ' . ($dipilih['package']['upload_speed'] ?? ''), ' /')
                    : null,
                'status' => $dipilih['status'] ?? null,
                'aktivasi' => $dipilih['activation_date'] ?? null,
            ] : null,
            'diambil_at' => now()->toIso8601String(),
        ];
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('services.billing.url') . '/api/v1')
            ->withHeaders(['X-API-Key' => (string) config('services.billing.key')])
            ->acceptJson()
            ->timeout(max(1, (int) config('services.billing.timeout', 5)))
            ->connectTimeout(3)
            // ulangi hanya bila koneksi putus, bukan bila Billing menjawab error
            ->retry(2, 300, fn ($e) => $e instanceof ConnectionException, false);
    }

    /** @throws BillingTidakTersedia */
    private function get(string $path, array $query = [], bool $boleh404 = false): ?array
    {
        if (! $this->siap()) {
            throw new BillingTidakTersedia('Koneksi API Billing belum diatur (BILLING_API_URL / BILLING_API_KEY di .env).', 'konfigurasi');
        }

        try {
            $res = $this->http()->get($path, $query);
        } catch (ConnectionException $e) {
            Log::warning('API Billing tidak terhubung', ['path' => $path, 'pesan' => $e->getMessage()]);
            throw new BillingTidakTersedia('Server Billing tidak dapat dihubungi. Coba lagi beberapa saat.', 'koneksi');
        }

        if ($res->status() === 404 && $boleh404) {
            return null;
        }
        if ($res->successful()) {
            return $res->json() ?? [];
        }

        Log::warning('API Billing menolak permintaan', [
            'path' => $path,
            'status' => $res->status(),
            'pesan' => mb_substr((string) ($res->json('message') ?? $res->body()), 0, 300),
        ]);

        throw match (true) {
            in_array($res->status(), [401, 403], true) => new BillingTidakTersedia('API key Billing ditolak atau tidak punya hak baca pelanggan.', 'ditolak', $res->status()),
            $res->status() === 429 => new BillingTidakTersedia('Terlalu banyak permintaan ke Billing. Tunggu sebentar lalu coba lagi.', 'batas', 429),
            default => new BillingTidakTersedia('Billing sedang bermasalah (HTTP ' . $res->status() . ').', 'server', $res->status()),
        };
    }
}

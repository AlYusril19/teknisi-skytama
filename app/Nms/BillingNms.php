<?php

namespace App\Nms;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Baca data PPPoE dari Billing dengan Klien API KHUSUS BACA milik NMS (NMS_BILLING_API_KEY atau diisi di NMS → Kelola, izin network.monitoring.view).
 * Tidak memakai BILLING_API_KEY web teknisi dan tidak pernah menulis ke Billing.
 * Sumber: GET /api/v1/network/monitoring/clients?state=all&type=pppoe (pppoe_username, customer, ppp_address, paket).
 */
class BillingNms
{
    public function siap(): bool
    {
        return filled(config('services.billing.url')) && filled(KredensialNms::ambil('billing_key'));
    }

    /** Uji key: ambil 1 baris. @throws \RuntimeException */
    public function uji(): string
    {
        if (! filled(config('services.billing.url'))) {
            throw new \RuntimeException('BILLING_API_URL belum diisi di server.');
        }
        if (! filled(KredensialNms::ambil('billing_key'))) {
            throw new \RuntimeException('key Billing belum diisi.');
        }
        $res = Http::baseUrl(config('services.billing.url') . '/api/v1/')
            ->withHeaders(['X-API-Key' => (string) KredensialNms::ambil('billing_key'), 'Accept' => 'application/json'])
            ->timeout(max(2, (int) config('services.billing.timeout', 5)))
            ->get('network/monitoring/clients', ['state' => 'all', 'type' => 'pppoe', 'per_page' => 1]);
        if (in_array($res->status(), [401, 403], true)) {
            throw new \RuntimeException('Billing menolak key (HTTP ' . $res->status() . '). Pastikan izin network.monitoring.view dan IP server diizinkan.');
        }
        if (! $res->successful()) {
            throw new \RuntimeException('Billing menjawab HTTP ' . $res->status() . '.');
        }

        return 'Billing menerima key. Total pelanggan PPPoE: ' . ($res->json('meta.total') ?? count($res->json('data') ?? [])) . '.';
    }

    /** Hasil petaPppoe() yang masih tersimpan, tanpa memanggil Billing (kosong bila belum ada). */
    public function petaPppoeTersimpan(): array
    {
        return $this->siap() ? (array) Cache::get('nms:billing:pppoe', []) : [];
    }

    /**
     * @return array<string, array{kode: ?string, nama: ?string, paket: ?string, ip: ?string, state: ?string}> kunci = username PPPoE (huruf kecil)
     *
     * @throws \RuntimeException
     */
    public function petaPppoe(): array
    {
        if (! $this->siap()) {
            return [];
        }

        return Cache::remember('nms:billing:pppoe', max(30, (int) config('nms.billing.cache_detik', 240)), function () {
            $hasil = [];
            for ($hal = 1; $hal <= 20; $hal++) {
                $res = Http::baseUrl(config('services.billing.url') . '/api/v1/')
                    ->withHeaders(['X-API-Key' => (string) KredensialNms::ambil('billing_key'), 'Accept' => 'application/json'])
                    ->timeout(max(2, (int) config('services.billing.timeout', 5)))
                    ->get('network/monitoring/clients', ['state' => 'all', 'type' => 'pppoe', 'per_page' => 500, 'page' => $hal]);
                if (! $res->successful()) {
                    Log::info('NMS Billing ditolak', ['status' => $res->status()]);
                    throw new \RuntimeException('API Billing NMS gagal (HTTP ' . $res->status() . ').');
                }
                foreach ($res->json('data') ?? [] as $c) {
                    $u = mb_strtolower(trim((string) ($c['pppoe_username'] ?? '')));
                    if ($u === '') {
                        continue;
                    }
                    $hasil[$u] = [
                        'kode' => $c['customer']['code'] ?? null,
                        'nama' => ($c['customer']['name'] ?? null) ?: ($c['customer']['alias'] ?? null),
                        'paket' => $c['package_name'] ?? null,
                        'ip' => filter_var($c['ppp_address'] ?? null, FILTER_VALIDATE_IP) ? $c['ppp_address'] : null,
                        // state monitoring Billing (not_monitored = isolir/nonaktif); dipakai peta pelanggan
                        'state' => isset($c['state']) ? mb_substr((string) $c['state'], 0, 20) : null,
                    ];
                }
                if ($hal >= (int) ($res->json('meta.last_page') ?? 1)) {
                    break;
                }
            }

            return $hasil;
        });
    }

    /**
     * Layanan dedicated (mitra IP statis) dari Billing: GET network/monitoring/clients?state=all&type=dedicated.
     *
     * @return array<int, array{layanan_no: ?string, kode: ?string, nama: ?string, paket: ?string, ip: ?string, router: ?string}> kunci = service_id
     *
     * @throws \RuntimeException
     */
    public function daftarDedicated(): array
    {
        if (! $this->siap()) {
            return [];
        }

        return Cache::remember('nms:billing:dedicated', max(30, (int) config('nms.billing.cache_detik', 240)), function () {
            $hasil = [];
            for ($hal = 1; $hal <= 20; $hal++) {
                $res = Http::baseUrl(config('services.billing.url') . '/api/v1/')
                    ->withHeaders(['X-API-Key' => (string) KredensialNms::ambil('billing_key'), 'Accept' => 'application/json'])
                    ->timeout(max(2, (int) config('services.billing.timeout', 5)))
                    ->get('network/monitoring/clients', ['state' => 'all', 'type' => 'dedicated', 'per_page' => 500, 'page' => $hal]);
                if (! $res->successful()) {
                    Log::info('NMS Billing dedicated ditolak', ['status' => $res->status()]);
                    throw new \RuntimeException('API Billing NMS (dedicated) gagal (HTTP ' . $res->status() . ').');
                }
                foreach ($res->json('data') ?? [] as $c) {
                    $id = (int) ($c['service_id'] ?? 0);
                    if ($id <= 0 || ($c['type'] ?? 'dedicated') !== 'dedicated') {
                        continue;
                    }
                    $ip = trim((string) ($c['ip_address'] ?? ''));
                    $hasil[$id] = [
                        'layanan_no' => $c['service_number'] ?? null,
                        'kode' => $c['customer']['code'] ?? null,
                        'nama' => ($c['customer']['name'] ?? null) ?: ($c['customer']['alias'] ?? null),
                        'paket' => $c['package_name'] ?? null,
                        'ip' => filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null,
                        'router' => $c['router']['name'] ?? null,
                    ];
                }
                if ($hal >= (int) ($res->json('meta.last_page') ?? 1)) {
                    break;
                }
            }

            return $hasil;
        });
    }
}

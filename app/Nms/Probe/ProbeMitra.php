<?php

namespace App\Nms\Probe;

use App\Nms\BillingNms;
use App\Nms\Models\InterfaceNms;
use App\Nms\Models\Mitra;
use App\Nms\Putaran;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mitra dedicated IP statis (PTP per VLAN):
 *  1. daftar layanan dari Billing (type=dedicated, Klien API read-only),
 *  2. VLAN dicocokkan lewat subnet: IP mitra berada di subnet interface router mana (ipAddrTable dari ProbeSnmp),
 *     kecuali dipilih manual,
 *  3. bandwidth = trafik interface VLAN putaran ini (sisi router: keluar = unduh mitra, masuk = unggah mitra),
 *  4. ping IP mitra dari server.
 * VLAN down, atau IP tidak membalas padahal router hidup = mitra down (kejadian dicatat Analisis).
 */
class ProbeMitra implements Probe
{
    public function __construct(private BillingNms $billing, private PengujiPing $penguji) {}

    public function kode(): string
    {
        return 'mitra';
    }

    public static function aktif(): bool
    {
        return (bool) config('nms.mitra.aktif') && Mitra::tersedia();
    }

    public function jalankan(Collection $perangkat, Putaran $putaran): void
    {
        if (! self::aktif()) {
            return;
        }
        $this->sinkronBilling($putaran);
        $mitra = Mitra::where('di_billing', true)->orderBy('id')->get();
        if ($mitra->isEmpty()) {
            return;
        }
        $this->cocokkanVlan($mitra, $putaran);

        $c = config('nms.mitra');
        $pingHasil = [];
        if ($c['ping'] && ! $putaran->waktuHabis()) {
            $target = $mitra->filter(fn ($m) => $m->ip && ! ($m->perangkat_id && ($putaran->pingOk[$m->perangkat_id] ?? null) === false))
                ->pluck('ip', 'id')->all();
            if ($target) {
                $pingHasil = $this->penguji->ping($target, max(1, (int) $c['jumlah']));
            }
        } elseif ($c['ping']) {
            $putaran->catat('Ping mitra dilewati: batas waktu putaran habis.');
        }

        $interfaces = InterfaceNms::whereIn('id', $mitra->pluck('interface_id')->filter()->unique())->get()->keyBy('id');
        $sampel = [];
        foreach ($mitra as $m) {
            $routerDibaca = $m->perangkat_id && array_key_exists($m->perangkat_id, $putaran->ipInterface);
            $routerMati = $m->perangkat_id && ($putaran->pingOk[$m->perangkat_id] ?? null) === false;
            $if = $routerDibaca && $m->interface_id ? $interfaces->get($m->interface_id) : null;
            $vlanUp = $if?->up();
            [$byteIn, $byteOut] = $if ? ($putaran->byteInterface[$if->id] ?? [null, null]) : [null, null];
            $ping = $pingHasil[$m->id] ?? null;

            $ket = null;
            if ($routerMati) {
                $status = 'unknown';
            } elseif ($vlanUp === false) {
                $status = 'down';
                $ket = 'VLAN ' . $if->nama . ' down';
            } elseif ($ping && ! $ping['ok']) {
                $status = 'down';
                $ket = 'IP ' . $m->ip . ' tidak membalas ping' . ($vlanUp ? ' (VLAN ' . $if->nama . ' up)' : '');
            } elseif ($ping) {
                $status = ($ping['latensi_ms'] > (float) $c['ambang_latensi_ms'] || $ping['loss_persen'] >= (float) $c['ambang_loss_persen']) ? 'peringatan' : 'up';
            } else {
                $status = $vlanUp === true ? 'up' : 'unknown';
            }
            if ($status !== 'unknown') {
                $putaran->mitraDiperiksa[] = $m->id;
            }
            if ($status === 'down') {
                $putaran->mitraDown[$m->id] = $m->namaTampil() . ': ' . $ket;
            }

            if ($m->status !== $status) {
                $m->status = $status;
                $m->status_sejak = $putaran->waktu;
            }
            $m->vlan_up = $vlanUp;
            $m->unduh_bps = $if?->out_bps;
            $m->unggah_bps = $if?->in_bps;
            if ($ping) {
                $m->ping_ms = $ping['ok'] ? $ping['latensi_ms'] : null;
                $m->ping_loss = $ping['loss_persen'];
                $m->ping_at = $putaran->waktu;
            }
            $m->terakhir_cek = $putaran->waktu;
            $m->save();

            if ($if?->out_bps !== null || $if?->in_bps !== null || $ping) {
                $sampel[] = [
                    'mitra_id' => $m->id, 'waktu' => $putaran->waktu,
                    'unduh_bps' => $if?->out_bps, 'unggah_bps' => $if?->in_bps, 'byte_unduh' => $byteOut, 'byte_unggah' => $byteIn,
                    'ping_ms' => $ping && $ping['ok'] ? $ping['latensi_ms'] : null, 'ping_loss' => $ping['loss_persen'] ?? null,
                ];
            }
        }
        foreach (array_chunk($sampel, 500) as $potong) {
            DB::table('nms_mitra_sampel')->upsert($potong, ['mitra_id', 'waktu'], ['unduh_bps', 'unggah_bps', 'byte_unduh', 'byte_unggah', 'ping_ms', 'ping_loss']);
        }
    }

    /** Tambah / perbarui mitra dari Billing. Gagal = pakai data terakhir di database. */
    private function sinkronBilling(Putaran $putaran): void
    {
        if (! $this->billing->siap()) {
            return;
        }
        try {
            $daftar = $this->billing->daftarDedicated();
        } catch (\Throwable $e) {
            $putaran->catat('Data mitra dedicated dari Billing gagal: ' . $e->getMessage());

            return;
        }
        $lama = Mitra::all()->keyBy('layanan_id');
        foreach ($daftar as $id => $d) {
            $m = $lama->get($id) ?? new Mitra(['layanan_id' => $id]);
            $m->fill([
                'layanan_no' => $d['layanan_no'] ? mb_substr((string) $d['layanan_no'], 0, 40) : null,
                'pelanggan_kode' => $d['kode'] ? mb_substr((string) $d['kode'], 0, 40) : null,
                'pelanggan_nama' => $d['nama'] ? mb_substr((string) $d['nama'], 0, 120) : null,
                'paket' => $d['paket'] ? mb_substr((string) $d['paket'], 0, 80) : null,
                'router_billing' => $d['router'] ? mb_substr((string) $d['router'], 0, 80) : null,
                'ip' => $d['ip'],
                'di_billing' => true,
            ]);
            $m->isDirty() && $m->save();
        }
        Mitra::where('di_billing', true)->whereNotIn('layanan_id', array_keys($daftar) ?: [0])->update(['di_billing' => false]);
    }

    /** VLAN otomatis: interface router yang subnetnya memuat IP mitra (prefix terpanjang). Router yang tidak terbaca = tetap. */
    private function cocokkanVlan(Collection $mitra, Putaran $putaran): void
    {
        if (! $putaran->ipInterface) {
            return;
        }
        $jaringan = [];
        foreach ($putaran->ipInterface as $pid => $daftar) {
            foreach ($daftar as $a) {
                $mask = ip2long($a['mask']);
                $ip = ip2long($a['ip']);
                if ($mask === false || $ip === false) {
                    continue;
                }
                $prefix = substr_count(decbin($mask & 0xFFFFFFFF), '1');
                $jaringan[] = ['pid' => $pid, 'if_index' => $a['if_index'], 'mask' => $mask, 'net' => $ip & $mask, 'prefix' => $prefix,
                    'subnet' => long2ip($ip & $mask) . '/' . $prefix];
            }
        }
        $ifId = InterfaceNms::whereIn('perangkat_id', array_keys($putaran->ipInterface))->get(['id', 'perangkat_id', 'if_index'])
            ->mapWithKeys(fn ($i) => [$i->perangkat_id . '|' . $i->if_index => $i->id]);

        foreach ($mitra as $m) {
            if ($m->vlan_manual) {
                continue;
            }
            $ip = $m->ip ? ip2long($m->ip) : false;
            $cocok = null;
            if ($ip !== false) {
                foreach ($jaringan as $j) {
                    if (($ip & $j['mask']) === $j['net'] && $j['prefix'] >= 8 && (! $cocok || $j['prefix'] > $cocok['prefix'])) {
                        $cocok = $j;
                    }
                }
            }
            if ($cocok) {
                $m->perangkat_id = $cocok['pid'];
                $m->interface_id = $ifId[$cocok['pid'] . '|' . $cocok['if_index']] ?? null;
                $m->subnet = $cocok['subnet'];
            } elseif (! $m->perangkat_id || array_key_exists($m->perangkat_id, $putaran->ipInterface)) {
                // router lamanya terbaca tapi subnet sudah tidak ada (atau belum pernah cocok)
                $m->perangkat_id = null;
                $m->interface_id = null;
                $m->subnet = null;
            }
            $m->isDirty() && $m->save();
        }
    }
}

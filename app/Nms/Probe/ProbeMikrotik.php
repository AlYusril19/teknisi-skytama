<?php

namespace App\Nms\Probe;

use App\Nms\Models\InterfaceNms;
use App\Nms\Models\Tautan;
use App\Nms\Putaran;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tahap 1b: uji internet per ISP. Untuk tiap router induk yang hidup, satu koneksi API lalu /ping ke target
 * lewat jalur masing-masing ISP (routing-table / interface / src-address). Hasil: internet_ok/ms/loss di ISP,
 * sampel sensor "inet", dan Putaran::$internetIsp untuk Analisis (gateway hidup tapi internet gagal = ISP down).
 * Ping antar-link: router ujung A ping IP ujung B keluar lewat interface link (sensor "link", Putaran::$linkPing).
 */
class ProbeMikrotik implements Probe
{
    public function __construct(private PengujiMikrotik $penguji) {}

    public function kode(): string
    {
        return 'mikrotik';
    }

    public static function aktif(): bool
    {
        return (bool) config('nms.mikrotik.aktif') && filled(\App\Nms\KredensialNms::ambil('mikrotik_user'));
    }

    public function jalankan(Collection $perangkat, Putaran $putaran): void
    {
        if (! self::aktif()) {
            return;
        }
        $target = (string) config('nms.mikrotik.target', '8.8.8.8');
        $jumlah = max(1, (int) config('nms.mikrotik.jumlah', 3));
        $byId = $perangkat->keyBy('id');
        $isp = $perangkat->filter(fn ($p) => $p->jenis === 'isp' && $p->induk_id && $p->uji_lewat && filled($p->uji_nilai));
        $sampel = [];

        // pekerjaan per router: uji ISP miliknya + ping antar-link yang ia jadi sumbernya (satu koneksi API)
        $kerja = [];
        foreach ($isp->groupBy('induk_id') as $indukId => $daftar) {
            $kerja[$indukId]['isp'] = $daftar;
        }
        if (config('nms.mikrotik.ping_link', true)) {
            foreach (Tautan::with('a', 'b')->where('ping_aktif', true)->get() as $t) {
                if (! ($j = $t->jalurPing($byId))) {
                    continue;
                }
                [$sumber, $tujuan, $if] = $j;
                $seberang = $sumber->id === $t->a_perangkat_id ? $t->b_perangkat_id : $t->a_perangkat_id;
                if (($putaran->pingOk[$seberang] ?? null) === false) {
                    $t->forceFill(['ping_ok' => null, 'ping_ms' => null, 'ping_loss' => null, 'ping_at' => $putaran->waktu,
                        'ping_error' => 'Dilewati: ' . ($byId->get($seberang)?->nama ?? 'ujung seberang') . ' tidak menjawab ping server.'])->save();
                    continue;
                }
                $kerja[$sumber->id]['link'][] = [$t, $tujuan, $if];
            }
        }

        foreach ($kerja as $routerId => $k) {
            $router = $byId->get($routerId);
            $daftar = $k['isp'] ?? collect();
            $link = $k['link'] ?? [];
            if (! $router || ! filled($router->ip) || ($putaran->pingOk[$routerId] ?? null) === false) {
                continue; // router mati: ISP-nya sudah "terdampak", link-nya putus
            }
            if ($putaran->waktuHabis()) {
                $putaran->catat("Uji API MikroTik di {$router->nama} dilewati: batas waktu putaran habis.");
                continue;
            }
            $jalur = $daftar->mapWithKeys(fn ($p) => [$p->id => ['lewat' => $p->uji_lewat, 'nilai' => $p->uji_nilai]])->all();
            foreach ($link as [$t, $tujuan, $if]) {
                $jalur['link:' . $t->id] = ['lewat' => $if ? 'interface' : null, 'nilai' => $if, 'target' => $tujuan];
            }
            try {
                $hasil = $this->penguji->ping($router, $jalur, $target, $jumlah);
            } catch (\Throwable $e) {
                $putaran->catat("API MikroTik {$router->nama}: " . $e->getMessage());
                Log::info("NMS API MikroTik {$router->nama} gagal: " . $e->getMessage());
                $pesan = mb_substr('API router: ' . $e->getMessage(), 0, 200);
                foreach ($daftar as $p) {
                    $p->forceFill(['internet_ok' => null, 'internet_error' => $pesan, 'internet_at' => $putaran->waktu])->save();
                }
                foreach ($link as [$t]) {
                    $t->forceFill(['ping_ok' => null, 'ping_error' => $pesan, 'ping_at' => $putaran->waktu])->save();
                }
                continue;
            }
            foreach ($daftar as $p) {
                $h = $hasil[$p->id] ?? null;
                if (! $h) {
                    continue;
                }
                $putaran->internetIsp[$p->id] = (bool) $h['ok'];
                $p->forceFill([
                    'internet_ok' => (bool) $h['ok'], 'internet_ms' => $h['latensi_ms'], 'internet_loss' => $h['loss_persen'],
                    'internet_at' => $putaran->waktu, 'internet_error' => $h['error'] ? mb_substr($h['error'], 0, 200) : null,
                ])->save();
                $sampel[] = ['sensor' => 'inet', 'perangkat_id' => $p->id, 'interface_id' => null, 'waktu' => $putaran->waktu,
                    'nilai1' => $h['ok'] ? $h['latensi_ms'] : null, 'nilai2' => $h['loss_persen']];
            }
            foreach ($link as [$t]) {
                $h = $hasil['link:' . $t->id] ?? null;
                if (! $h) {
                    continue;
                }
                $putaran->linkPing[$t->id] = (bool) $h['ok'];
                $t->forceFill([
                    'ping_ok' => (bool) $h['ok'], 'ping_ms' => $h['latensi_ms'], 'ping_loss' => $h['loss_persen'],
                    'ping_at' => $putaran->waktu, 'ping_error' => $h['error'] ? mb_substr($h['error'], 0, 200) : null,
                ])->save();
                // sensor "link": perangkat = router sumber, interface_id = id link (grafik dibaca per link)
                $sampel[] = ['sensor' => 'link', 'perangkat_id' => $router->id, 'interface_id' => $t->id, 'waktu' => $putaran->waktu,
                    'nilai1' => $h['ok'] ? $h['latensi_ms'] : null, 'nilai2' => $h['loss_persen']];
            }
        }
        if ($sampel) {
            DB::table('nms_sampel')->insert($sampel);
        }
        $this->bacaVlan($perangkat, $putaran);
    }

    /**
     * Keterangan jalur VLAN di peta: router ujung link dibaca /interface/vlan (nama, vlan-id, interface induk),
     * disimpan ke nms_interface.vlan_id / induk_if. Jarang berubah, jadi paling sering tiap nms.mikrotik.vlan_menit.
     */
    private function bacaVlan(Collection $perangkat, Putaran $putaran): void
    {
        if (! config('nms.mikrotik.vlan', true)) {
            return;
        }
        $ujung = Tautan::all()->flatMap(fn ($t) => [$t->a_perangkat_id, $t->b_perangkat_id])->unique();
        $router = $perangkat->whereIn('id', $ujung)->whereIn('jenis', ['router_core', 'router_distribusi'])
            ->filter(fn ($p) => filled($p->ip) && ($putaran->pingOk[$p->id] ?? null) !== false);
        $jeda = max(1, (int) config('nms.mikrotik.vlan_menit', 60)) * 60;
        foreach ($router as $r) {
            if ($putaran->waktuHabis() || ! Cache::add('nms:vlan-cek:' . $r->id, 1, $jeda)) {
                continue;
            }
            try {
                $daftar = collect($this->penguji->vlan($r))->keyBy('nama');
            } catch (\Throwable $e) {
                Cache::forget('nms:vlan-cek:' . $r->id); // coba lagi putaran berikutnya
                $putaran->catat("Daftar VLAN {$r->nama}: " . $e->getMessage());

                continue;
            }
            foreach (InterfaceNms::where('perangkat_id', $r->id)->get() as $i) {
                $v = $daftar->get($i->nama);
                $i->forceFill(['vlan_id' => $v['vlan_id'] ?? null, 'induk_if' => $v['induk'] ?? null]);
                if ($i->isDirty()) {
                    $i->save();
                }
            }
        }
    }
}

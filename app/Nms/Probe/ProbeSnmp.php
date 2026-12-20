<?php

namespace App\Nms\Probe;

use App\Nms\Models\InterfaceNms;
use App\Nms\Putaran;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SNMP read-only ke router (snmp_aktif): CPU, memori, uptime, daftar interface, status interface,
 * trafik (bps dihitung dari selisih counter 64-bit). Router yang gagal ping dilewati supaya putaran cepat.
 */
class ProbeSnmp implements Probe
{
    public function __construct(private PengujiSnmp $penguji) {}

    public function kode(): string
    {
        return 'snmp';
    }

    public function jalankan(Collection $perangkat, Putaran $putaran): void
    {
        $intervalMaks = (int) config('nms.interval_menit', 5) * 60 * 3; // selisih counter > 3 putaran = tidak dipakai
        foreach ($perangkat as $p) {
            if (! $p->snmp_aktif || ! filled($p->ip) || ! in_array($p->jenis, ['router_core', 'router_distribusi'], true)) {
                continue;
            }
            if (($putaran->pingOk[$p->id] ?? true) === false) {
                continue;
            }
            if ($putaran->waktuHabis()) {
                $putaran->catat("SNMP {$p->nama} dilewati: batas waktu putaran habis.");
                continue;
            }
            try {
                $data = $this->penguji->baca($p);
            } catch (\Throwable $e) {
                $putaran->snmpGagal[$p->id] = $e->getMessage();
                $p->snmp_ok = false;
                $p->info = array_merge($p->info ?? [], ['snmp_error' => mb_substr($e->getMessage(), 0, 200), 'snmp_error_at' => $putaran->waktu->format('Y-m-d H:i')]);
                $p->terakhir_cek = $putaran->waktu;
                $p->save();
                Log::info("NMS SNMP {$p->nama} gagal: " . $e->getMessage());
                continue;
            }

            $p->snmp_ok = true;
            $p->cpu_persen = $data['cpu_persen'];
            $p->mem_persen = $data['mem_persen'];
            $p->uptime_detik = $data['sistem']['uptime_detik'];
            $p->info = array_filter(['sys_nama' => $data['sistem']['nama'], 'sys_deskripsi' => $data['sistem']['deskripsi']]);
            $p->terakhir_cek = $putaran->waktu;
            $p->save();

            $sampel = [[
                'sensor' => 'sistem', 'perangkat_id' => $p->id, 'interface_id' => null, 'waktu' => $putaran->waktu,
                'nilai1' => $data['cpu_persen'], 'nilai2' => $data['mem_persen'],
            ]];

            $lama = InterfaceNms::where('perangkat_id', $p->id)->get()->keyBy('nama');
            $putaran->dinamis[$p->id] = [];
            $putaran->ipInterface[$p->id] = $data['ip'] ?? [];
            foreach ($data['interfaces'] as $idx => $if) {
                if ($if['nama'] === '') {
                    continue;
                }
                if (str_starts_with($if['nama'], '<')) { // interface dinamis MikroTik (sesi PPPoE, L2TP, SSTP, OVPN)
                    $putaran->dinamis[$p->id][$idx] = $if;
                    continue;
                }
                $baris = $lama->get($if['nama']) ?? new InterfaceNms(['perangkat_id' => $p->id, 'nama' => $if['nama']]);
                [$inBps, $outBps, $byteIn, $byteOut] = $this->bps($baris, $if, $putaran, $intervalMaks);
                $baris->fill([
                    'if_index' => (int) $idx,
                    'alias' => $if['alias'],
                    'kecepatan_mbps' => $if['kecepatan_mbps'],
                    'oper_status' => $if['oper_status'],
                    'counter_in' => $if['in'],
                    'counter_out' => $if['out'],
                    'counter_at' => $putaran->waktu,
                    'in_bps' => $inBps,
                    'out_bps' => $outBps,
                    'terlihat_at' => $putaran->waktu,
                ]);
                $baris->save();
                if ($byteIn !== null || $byteOut !== null) {
                    $putaran->byteInterface[$baris->id] = [$byteIn, $byteOut];
                }
                if ($baris->dipantau && ($inBps !== null || $outBps !== null)) {
                    $sampel[] = [
                        'sensor' => 'if', 'perangkat_id' => $p->id, 'interface_id' => $baris->id, 'waktu' => $putaran->waktu,
                        'nilai1' => $inBps, 'nilai2' => $outBps,
                    ];
                }
            }
            foreach (array_chunk($sampel, 500) as $potong) {
                DB::table('nms_sampel')->insert($potong);
            }
        }
    }

    /**
     * bps (dan byte) dari selisih counter. Counter turun (router reboot / interface dibuat ulang) atau jeda terlalu lama
     * = sampel dilewati (null), supaya tidak muncul lonjakan palsu.
     *
     * @return array{0: ?float, 1: ?float, 2: ?int, 3: ?int} [in bps, out bps, byte masuk, byte keluar]
     */
    private function bps(InterfaceNms $lama, array $baru, Putaran $putaran, int $intervalMaks): array
    {
        if (! $lama->exists || ! $lama->counter_at) {
            return [null, null, null, null];
        }
        $detik = $lama->counter_at->diffInSeconds($putaran->waktu, false);
        if ($detik <= 0 || $detik > $intervalMaks) {
            return [null, null, null, null];
        }
        $selisih = function ($dulu, $kini): ?int {
            if ($dulu === null || $kini === null || $kini === '' || $dulu === '') {
                return null;
            }
            $d = (float) $kini - (float) $dulu;

            return $d < 0 ? null : (int) round($d);
        };
        $in = $selisih($lama->counter_in, $baru['in']);
        $out = $selisih($lama->counter_out, $baru['out']);

        return [$in === null ? null : round($in * 8 / $detik, 1), $out === null ? null : round($out * 8 / $detik, 1), $in, $out];
    }
}

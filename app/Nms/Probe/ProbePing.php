<?php

namespace App\Nms\Probe;

use App\Nms\Putaran;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Ping semua perangkat ber-IP (router, gateway ISP, acuan internet). Menyimpan latensi & loss. */
class ProbePing implements Probe
{
    public function __construct(private PengujiPing $penguji) {}

    public function kode(): string
    {
        return 'ping';
    }

    public function jalankan(Collection $perangkat, Putaran $putaran): void
    {
        $target = $perangkat->filter(fn ($p) => $p->jenis !== 'server' && filled($p->ip))->pluck('ip', 'id')->all();
        if (! $target) {
            return;
        }
        $hasil = $this->penguji->ping($target);
        $sampel = [];
        foreach ($perangkat as $p) {
            if (! isset($hasil[$p->id])) {
                continue;
            }
            $h = $hasil[$p->id];
            $putaran->pingOk[$p->id] = (bool) $h['ok'];
            $p->latensi_ms = $h['ok'] ? $h['latensi_ms'] : null;
            $p->loss_persen = $h['loss_persen'];
            $p->terakhir_cek = $putaran->waktu;
            $p->save();
            $sampel[] = [
                'sensor' => 'ping', 'perangkat_id' => $p->id, 'interface_id' => null, 'waktu' => $putaran->waktu,
                'nilai1' => $h['ok'] ? $h['latensi_ms'] : null, 'nilai2' => $h['loss_persen'],
            ];
        }
        foreach (array_chunk($sampel, 500) as $potong) {
            DB::table('nms_sampel')->insert($potong);
        }
    }
}

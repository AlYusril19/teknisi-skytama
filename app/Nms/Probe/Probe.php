<?php

namespace App\Nms\Probe;

use App\Nms\Putaran;
use Illuminate\Support\Collection;

/**
 * Satu jenis pemeriksaan (sensor) NMS. Didaftarkan di config('nms.probe'), dijalankan berurutan tiap putaran.
 * Probe menyimpan hasilnya sendiri (kolom perangkat, nms_interface, nms_sampel) dan boleh menaruh hasil
 * sementara di $putaran untuk probe / analisis berikutnya.
 */
interface Probe
{
    public function kode(): string;

    /** @param  Collection<int, \App\Nms\Models\Perangkat>  $perangkat */
    public function jalankan(Collection $perangkat, Putaran $putaran): void;
}

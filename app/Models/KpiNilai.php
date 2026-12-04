<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Nilai KPI satu teknisi pada satu periode. nilai_akhir = koreksi admin bila ada, selain itu nilai_sistem. */
class KpiNilai extends Model
{
    protected $table = 'kpi_nilai';

    protected $guarded = ['id'];

    protected $casts = [
        'rincian' => 'array',
        'nilai_sistem' => 'float',
        'koreksi' => 'float',
        'nilai_akhir' => 'float',
        'insentif' => 'integer',
        'koreksi_at' => 'datetime',
    ];

    public function periode()
    {
        return $this->belongsTo(KpiPeriode::class, 'kpi_periode_id');
    }
}

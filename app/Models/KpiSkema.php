<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Skema KPI: tanggung jawab yang dinilai (komponen + bobot), aturan nilai, dan role yang dibebani. */
class KpiSkema extends Model
{
    protected $table = 'kpi_skema';

    protected $guarded = ['id'];

    protected $casts = ['aktif' => 'boolean', 'komponen' => 'array', 'nilai' => 'array', 'peran' => 'array'];

    public function pengguna()
    {
        return $this->hasMany(KpiSkemaUser::class, 'kpi_skema_id');
    }
}

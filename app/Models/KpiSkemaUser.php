<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pengecualian per pengguna: pakai skema lain dari role-nya, atau tidak dinilai (kpi_skema_id null). */
class KpiSkemaUser extends Model
{
    protected $table = 'kpi_skema_user';

    protected $guarded = ['id'];

    public function skema()
    {
        return $this->belongsTo(KpiSkema::class, 'kpi_skema_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jadwal ulang WO oleh teknisi karena pelanggan tidak di rumah (langsung berlaku, admin bisa menolak). */
class WorkOrderJadwalUlang extends Model
{
    protected $table = 'work_order_jadwal_ulang';

    protected $guarded = ['id'];

    protected $casts = [
        'jadwal_lama' => 'datetime',
        'jadwal_baru' => 'datetime',
        'diputuskan_at' => 'datetime',
    ];

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Komentar terbuka di satu work order (tim teknisi WO + admin). */
class WorkOrderKomentar extends Model
{
    protected $table = 'work_order_komentar';

    protected $guarded = ['id'];

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }
}

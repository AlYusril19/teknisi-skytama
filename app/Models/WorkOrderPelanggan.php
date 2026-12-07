<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pelanggan yang terdampak satu work order (snapshot dari Billing atau isi manual). */
class WorkOrderPelanggan extends Model
{
    protected $table = 'work_order_pelanggan';

    protected $guarded = ['id'];

    protected $casts = [
        'snapshot' => 'array',
        'manual' => 'boolean',
    ];

    /** Garansi perbaikan: setiap pelanggan masuk WO (semua jalur pembuatan WO) dicek terhadap WO selesai sebelumnya. */
    protected static function booted(): void
    {
        static::created(function (self $p) {
            if ($wo = WorkOrder::find($p->work_order_id)) {
                \App\Services\DisiplinWorkOrder::tandaiGaransi($wo);
            }
        });
    }
}

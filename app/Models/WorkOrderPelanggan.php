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
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Riwayat status work order. Append-only. */
class WorkOrderLog extends Model
{
    protected $table = 'work_order_log';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['created_at' => 'datetime'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Catatan aktivitas penting. Append-only: tidak ada fitur ubah / hapus. */
class AuditLog extends Model
{
    protected $table = 'audit_log';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = [
        'sebelum' => 'array',
        'sesudah' => 'array',
        'created_at' => 'datetime',
    ];
}

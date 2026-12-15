<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Langganan notifikasi push web satu perangkat (absensi tahap A4). */
class PushLangganan extends Model
{
    protected $table = 'push_langganan';

    protected $guarded = ['id'];

    protected $hidden = ['endpoint', 'p256dh', 'auth'];

    protected $casts = ['terakhir_dipakai' => 'datetime'];
}

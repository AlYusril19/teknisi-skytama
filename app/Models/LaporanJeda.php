<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu waktu tunda / break pada laporan kerja. user_id null = berlaku untuk tim yang ikut jam laporan. */
class LaporanJeda extends Model
{
    protected $table = 'laporan_jeda';

    protected $guarded = ['id'];

    protected $casts = ['mulai' => 'datetime', 'selesai' => 'datetime'];
}

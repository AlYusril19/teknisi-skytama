<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Area kerja tempat absen sah: titik + radius. divisi null = semua, 'magang' = khusus anak magang. */
class AbsenArea extends Model
{
    protected $table = 'absen_area';

    protected $fillable = ['nama', 'lat', 'lng', 'radius_m', 'divisi', 'aktif', 'diubah_oleh'];

    protected $casts = ['lat' => 'float', 'lng' => 'float', 'radius_m' => 'integer', 'aktif' => 'boolean'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kantor keberangkatan satu orang pada satu laporan (App\Services\KantorLaporan). */
class LaporanKantor extends Model
{
    protected $table = 'laporan_kantor';

    protected $fillable = ['laporan_id', 'user_id', 'area_id', 'nama', 'pusat', 'sumber', 'tanggal_absen', 'jarak_km', 'jarak_cadangan', 'koreksi'];

    protected $casts = ['area_id' => 'integer', 'pusat' => 'boolean', 'jarak_km' => 'float', 'jarak_cadangan' => 'boolean', 'tanggal_absen' => 'date', 'koreksi' => 'array'];
}

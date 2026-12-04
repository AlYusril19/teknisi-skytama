<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Jam hadir satu orang pada satu laporan. Tidak ada baris = orang itu ikut jam laporan.
 */
class LaporanKehadiran extends Model
{
    protected $table = 'laporan_kehadiran';

    protected $guarded = ['id'];

    protected $casts = ['mulai' => 'datetime', 'selesai' => 'datetime'];

    public function laporan()
    {
        return $this->belongsTo(LaporanKerja::class, 'laporan_id');
    }
}

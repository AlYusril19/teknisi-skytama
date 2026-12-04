<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jadwal kerja tetap mingguan satu pengguna: satu baris per hari (shift atau jam sendiri). */
class JadwalKerjaPola extends Model
{
    protected $table = 'jadwal_kerja_pola';

    protected $guarded = ['id'];

    protected $casts = ['hari' => 'integer'];

    public function shift()
    {
        return $this->belongsTo(ShiftKerja::class, 'shift_kerja_id');
    }
}

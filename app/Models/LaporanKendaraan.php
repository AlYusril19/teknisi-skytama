<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kendaraan yang dipakai tiap orang pada satu laporan. kendaraan_id null = bersama (ikut rekan). */
class LaporanKendaraan extends Model
{
    protected $table = 'laporan_kendaraan';

    protected $fillable = ['laporan_id', 'user_id', 'peran', 'kendaraan_id', 'koreksi'];

    protected $casts = ['koreksi' => 'array'];

    public function kendaraan()
    {
        return $this->belongsTo(Kendaraan::class);
    }

    public function laporan()
    {
        return $this->belongsTo(LaporanKerja::class, 'laporan_id');
    }

    public function sendiri(): bool
    {
        return $this->kendaraan_id !== null;
    }
}

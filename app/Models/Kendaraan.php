<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Kendaraan extends Model
{
    use HasFactory;
    protected $table = 'kendaraan';

    protected $fillable = [
        'nama',
        'jenis',
        'konsumsi_bbm',
        'harga_bbm',
        'aktif',
        'keterangan',
        'kepemilikan',
        'menit_per_km',
        'penyusutan_per_km',
    ];

    protected $casts = [
        'konsumsi_bbm' => 'decimal:2',
        'harga_bbm' => 'decimal:2',
        'aktif' => 'boolean',
    ];

    public function laporanKerja()
    {
        return $this->hasMany(LaporanKerja::class);
    }
}

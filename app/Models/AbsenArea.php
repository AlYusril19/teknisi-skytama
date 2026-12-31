<?php

namespace App\Models;

use App\Services\KantorLaporan;
use Illuminate\Database\Eloquent\Model;

/** Area kerja tempat absen sah: titik + radius. divisi null = semua, 'magang' = khusus anak magang. */
class AbsenArea extends Model
{
    protected $table = 'absen_area';

    protected $fillable = ['nama', 'lat', 'lng', 'radius_m', 'divisi', 'aktif', 'diubah_oleh', 'kantor', 'kantor_id'];

    protected $casts = ['lat' => 'float', 'lng' => 'float', 'radius_m' => 'integer', 'aktif' => 'boolean', 'kantor_id' => 'integer'];

    protected static function booted(): void
    {
        static::saved(fn () => KantorLaporan::lupakan());
        static::deleted(fn () => KantorLaporan::lupakan());
    }

    /** pusat | cabang | bagian | bukan (App\Services\KantorLaporan). Belum diatur: area magang bukan kantor, area lain dianggap cabang. */
    public function jenisKantor(): string
    {
        return $this->kantor ?: ($this->divisi === 'magang' ? 'bukan' : 'cabang');
    }
}

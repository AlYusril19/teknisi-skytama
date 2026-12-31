<?php

namespace App\Models;

use App\Services\KantorLaporan;
use Illuminate\Database\Eloquent\Model;

/** Kantor tetap satu staf: dipakai menghitung transport di mana pun ia absen (App\Services\KantorLaporan). */
class KantorTetap extends Model
{
    protected $table = 'kantor_tetap';

    protected $fillable = ['user_id', 'area_id', 'diubah_oleh'];

    protected $casts = ['user_id' => 'integer', 'area_id' => 'integer'];

    protected static function booted(): void
    {
        static::saved(fn () => KantorLaporan::lupakan());
        static::deleted(fn () => KantorLaporan::lupakan());
    }
}

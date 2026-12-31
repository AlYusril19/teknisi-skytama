<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kantor tempat seorang anak magang dijadwalkan pada satu tanggal (App\Services\JadwalKantor). */
class JadwalKantor extends Model
{
    protected $table = 'jadwal_kantor';

    protected $guarded = ['id'];

    protected $casts = ['user_id' => 'integer', 'area_id' => 'integer', 'oleh' => 'integer', 'oleh_pic' => 'boolean', 'tanggal' => 'date'];

    protected static function booted(): void
    {
        static::saved(fn () => \App\Services\JadwalKantor::lupakan());
        static::deleted(fn () => \App\Services\JadwalKantor::lupakan());
    }
}

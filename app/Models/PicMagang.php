<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Penunjukan PIC magang satu kantor cabang (App\Services\PicMagang). */
class PicMagang extends Model
{
    protected $table = 'pic_magang';

    protected $fillable = ['user_id', 'area_id', 'diubah_oleh'];

    protected $casts = ['user_id' => 'integer', 'area_id' => 'integer'];

    protected static function booted(): void
    {
        static::saved(fn () => \App\Services\PicMagang::lupakan());
        static::deleted(fn () => \App\Services\PicMagang::lupakan());
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Riwayat notifikasi per user (pusat notifikasi). Lihat App\Services\PusatNotifikasi. */
class Notifikasi extends Model
{
    protected $table = 'notifikasi';

    protected $fillable = ['user_id', 'jenis', 'judul', 'isi', 'url', 'laporan_id', 'dibaca_at'];

    protected $casts = ['dibaca_at' => 'datetime'];

    public function scopeMilik($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeBelumDibaca($query)
    {
        return $query->whereNull('dibaca_at');
    }
}

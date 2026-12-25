<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kas tunai perusahaan (Cash Finance, Kas Brankas): tempat uang tunai masuk / keluar. Tidak tampil ke mitra. */
class KasTunai extends Model
{
    protected $table = 'kas_tunai';

    protected $fillable = ['nama', 'aktif', 'urutan'];

    protected $casts = ['aktif' => 'boolean', 'urutan' => 'integer'];

    public function scopeAktif($q)
    {
        return $q->where('aktif', true);
    }

    public function scopeUrut($q)
    {
        return $q->orderBy('urutan')->orderBy('id');
    }
}

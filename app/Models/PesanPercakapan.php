<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Percakapan pribadi antara dua user (user_satu = id terkecil). */
class PesanPercakapan extends Model
{
    protected $table = 'pesan_percakapan';

    protected $guarded = ['id'];

    protected $casts = ['pesan_terakhir_at' => 'datetime'];

    public function pesan()
    {
        return $this->hasMany(Pesan::class, 'percakapan_id');
    }

    public function pesanTerakhir()
    {
        return $this->belongsTo(Pesan::class, 'pesan_terakhir_id');
    }

    public function scopeMilik($q, int $userId)
    {
        return $q->where(fn ($w) => $w->where('user_satu', $userId)->orWhere('user_dua', $userId));
    }

    public function punya(int $userId): bool
    {
        return (int) $this->user_satu === $userId || (int) $this->user_dua === $userId;
    }

    public function lawan(int $userId): int
    {
        return (int) $this->user_satu === $userId ? (int) $this->user_dua : (int) $this->user_satu;
    }

    /** Kolom penanda baca milik user ini. */
    public function kolomBaca(int $userId): string
    {
        return (int) $this->user_satu === $userId ? 'baca_satu' : 'baca_dua';
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Penunjukan admin magang: berlaku setelah disetujui admin Skytama (izin magang.setujui). */
class MagangPengelola extends Model
{
    protected $table = 'magang_pengelola';

    protected $guarded = ['id'];

    protected $casts = ['diputus_at' => 'datetime'];

    public const STATUS = [
        'menunggu' => ['Menunggu persetujuan', 'bg-label-warning'],
        'disetujui' => ['Disetujui', 'bg-label-success'],
        'ditolak' => ['Ditolak', 'bg-label-danger'],
        'dicabut' => ['Dicabut', 'bg-label-secondary'],
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function badge(): string
    {
        [$l, $w] = self::STATUS[$this->status] ?? [$this->status, 'bg-label-secondary'];

        return '<span class="badge ' . $w . '">' . e($l) . '</span>';
    }
}

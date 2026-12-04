<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengecualian di muka untuk pemantau gangguan: pelanggan sengaja dimatikan / tidak di rumah
 * sampai tanggal tertentu. Selama aktif, pemantau tidak membuat gangguan baru untuk pelanggan itu.
 */
class GangguanPengecualian extends Model
{
    protected $table = 'gangguan_pengecualian';

    protected $guarded = ['id'];

    protected $casts = [
        'mulai_at' => 'datetime',
        'sampai_at' => 'datetime',
        'dicabut_at' => 'datetime',
    ];

    public const JENIS = [
        'sengaja' => 'Sengaja dimatikan',
        'tidak_di_rumah' => 'Pelanggan tidak di rumah',
    ];

    /** Berlaku sekarang: belum dicabut, sudah mulai, belum lewat batas. */
    public function scopeAktif($q)
    {
        $now = now();

        return $q->whereNull('dicabut_at')
            ->where(fn ($w) => $w->whereNull('mulai_at')->orWhere('mulai_at', '<=', $now))
            ->where(fn ($w) => $w->whereNull('sampai_at')->orWhere('sampai_at', '>=', $now));
    }

    public function label(): string
    {
        return (self::JENIS[$this->jenis] ?? $this->jenis) . ': ' . $this->alasan
            . ($this->sampai_at ? ' (s/d ' . $this->sampai_at->format('d-m-Y H:i') . ')' : ' (sampai dicabut)');
    }
}

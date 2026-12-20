<?php

namespace App\Nms\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Sesi PPPoE pelanggan di router (NMS Tahap 2/3): bandwidth & ping kualitas terakhir. */
class Pppoe extends Model
{
    protected $table = 'nms_pppoe';

    protected $guarded = ['id'];

    protected $casts = [
        'online' => 'boolean',
        'counter_at' => 'datetime',
        'terlihat_at' => 'datetime',
        'ping_at' => 'datetime',
    ];

    public const KUALITAS = ['baik' => 'Baik', 'buruk' => 'Buruk', 'tak_balas' => 'Tidak membalas ping'];

    public static function tersedia(): bool
    {
        try {
            return Schema::hasTable('nms_pppoe');
        } catch (\Throwable) {
            return false;
        }
    }

    public function perangkat()
    {
        return $this->belongsTo(Perangkat::class, 'perangkat_id');
    }

    public function namaTampil(): string
    {
        return $this->pelanggan_nama ?: $this->username;
    }
}

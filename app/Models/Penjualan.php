<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Penjualan extends Model
{
    use HasFactory;
    protected $table = 'penjualan';
    protected $fillable = [
        'penjualan_id',
        'penagihan_id',
        'total_biaya',
        'tanggal_penjualan',
    ];

    protected static function booted(): void
    {
        static::created(function (Penjualan $p) {
            if ($p->penagihan_id && ($pg = Penagihan::find($p->penagihan_id))) {
                \App\Services\DiskonTagihan::bekukan($pg);
            }
        });
    }
}

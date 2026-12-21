<?php

namespace App\Nms\Models;

use Illuminate\Database\Eloquent\Model;

/** Pasangan username PPPoE pelanggan ke ODP, plus status terakhir hasil AnalisisTitik. */
class TitikPelanggan extends Model
{
    protected $table = 'nms_titik_pelanggan';

    protected $guarded = ['id'];

    protected $casts = ['status_sejak' => 'datetime'];

    public const STATUS_LABEL = [
        'online' => 'Online', 'offline' => 'Offline', 'abaikan' => 'Tidak dipantau (isolir / belum online)', 'tak_tahu' => 'Tidak diketahui (router)',
    ];

    /** State Billing yang tidak dihitung (isolir / nonaktif / belum pernah online). */
    public const STATE_ABAIKAN = ['not_monitored', 'never_online'];

    public function titik()
    {
        return $this->belongsTo(Titik::class, 'titik_id');
    }
}

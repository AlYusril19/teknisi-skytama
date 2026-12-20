<?php

namespace App\Nms\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Mitra dedicated IP statis (PTP per VLAN): data dari Billing, bandwidth dari interface VLAN, ping dari server. */
class Mitra extends Model
{
    protected $table = 'nms_mitra';

    protected $guarded = ['id'];

    protected $casts = [
        'di_billing' => 'boolean',
        'vlan_manual' => 'boolean',
        'vlan_up' => 'boolean',
        'status_sejak' => 'datetime',
        'ping_at' => 'datetime',
        'terakhir_cek' => 'datetime',
    ];

    public static function tersedia(): bool
    {
        try {
            return Schema::hasTable('nms_mitra');
        } catch (\Throwable) {
            return false;
        }
    }

    public function perangkat()
    {
        return $this->belongsTo(Perangkat::class, 'perangkat_id');
    }

    public function vlan()
    {
        return $this->belongsTo(InterfaceNms::class, 'interface_id');
    }

    public function namaTampil(): string
    {
        return $this->pelanggan_nama ?: ($this->layanan_no ?: 'Layanan #' . $this->layanan_id);
    }
}

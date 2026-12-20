<?php

namespace App\Nms\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Perangkat yang dipantau NMS: server (titik pantau), router core/distribusi, ISP, acuan internet. */
class Perangkat extends Model
{
    protected $table = 'nms_perangkat';

    protected $guarded = ['id'];

    protected $hidden = ['snmp_community'];

    public const JENIS = [
        'router_core' => 'Router core',
        'router_distribusi' => 'Router distribusi',
        'isp' => 'ISP / upstream',
        'acuan' => 'Acuan internet (IP publik)',
        'server' => 'Server NMS (titik pantau)',
    ];

    /** Jenis yang menjadi simpul jalur (dihitung di analisis ring). */
    public const SIMPUL = ['server', 'router_core', 'router_distribusi'];

    public const STATUS_LABEL = [
        'up' => 'Up', 'peringatan' => 'Peringatan', 'down' => 'Down', 'terdampak' => 'Terdampak', 'unknown' => 'Belum ada data',
    ];

    protected $casts = [
        'snmp_aktif' => 'boolean',
        'aktif' => 'boolean',
        'snmp_ok' => 'boolean',
        'internet_ok' => 'boolean',
        'internet_at' => 'datetime',
        'snmp_community' => 'encrypted',
        'info' => 'array',
        'status_sejak' => 'datetime',
        'terakhir_cek' => 'datetime',
    ];

    public static function tersedia(): bool
    {
        try {
            return Schema::hasTable('nms_perangkat');
        } catch (\Throwable) {
            return false;
        }
    }

    public function induk()
    {
        return $this->belongsTo(self::class, 'induk_id');
    }

    public function isp()
    {
        return $this->hasMany(self::class, 'induk_id')->where('jenis', 'isp')->orderBy('urutan');
    }

    public function interfaces()
    {
        return $this->hasMany(InterfaceNms::class, 'perangkat_id')->orderBy('if_index');
    }

    public function adalahSimpul(): bool
    {
        return in_array($this->jenis, self::SIMPUL, true);
    }

    public function labelJenis(): string
    {
        return self::JENIS[$this->jenis] ?? $this->jenis;
    }

    public function labelStatus(): string
    {
        return self::STATUS_LABEL[$this->status] ?? $this->status;
    }

    /** Interface WAN ISP ini di router induk (null bila belum terbaca SNMP). */
    public function interfaceWan(): ?InterfaceNms
    {
        if ($this->jenis !== 'isp' || ! $this->induk_id || ! $this->if_wan) {
            return null;
        }

        return InterfaceNms::where('perangkat_id', $this->induk_id)->where('nama', $this->if_wan)->first();
    }
}

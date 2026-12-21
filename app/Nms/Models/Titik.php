<?php

namespace App\Nms\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Titik jaringan akses pelanggan: OLT, PON, ODC, ODP (docs/RANCANGAN-NMS-PETA-PELANGGAN.md).
 * induk_id = titik hulu (kabel dari induk). ODP boleh berinduk ODP (estafet).
 */
class Titik extends Model
{
    protected $table = 'nms_titik';

    protected $guarded = ['id'];

    public const JENIS = ['olt' => 'OLT', 'pon' => 'PON', 'odc' => 'ODC', 'odp' => 'ODP'];

    /** Jenis induk yang diizinkan per jenis titik. */
    public const INDUK_BOLEH = ['olt' => [], 'pon' => ['olt'], 'odc' => ['olt', 'pon', 'odc'], 'odp' => ['olt', 'pon', 'odc', 'odp']];

    public const STATUS_LABEL = [
        'up' => 'Normal', 'sebagian' => 'Sebagian offline', 'down' => 'Down (cek di sini)', 'terdampak' => 'Terdampak',
        'kosong' => 'Tanpa pelanggan dipantau', 'unknown' => 'Belum ada data',
    ];

    protected $casts = [
        'aktif' => 'boolean',
        'ping_ok' => 'boolean',
        'status_sejak' => 'datetime',
        'ping_at' => 'datetime',
        'lat' => 'float',
        'lng' => 'float',
        'x' => 'float',
        'y' => 'float',
    ];

    public static function tersedia(): bool
    {
        try {
            return Schema::hasTable('nms_titik') && Schema::hasTable('nms_titik_pelanggan');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Saklar fitur + tabel ada + PPPoE NMS aktif (status sesi berasal dari Tahap 2). */
    public static function aktif(): bool
    {
        return (bool) config('nms.titik.aktif') && (bool) config('nms.pppoe.aktif') && self::tersedia();
    }

    public function induk()
    {
        return $this->belongsTo(self::class, 'induk_id');
    }

    public function anak()
    {
        return $this->hasMany(self::class, 'induk_id');
    }

    public function pelanggan()
    {
        return $this->hasMany(TitikPelanggan::class, 'titik_id');
    }

    public function labelJenis(): string
    {
        return self::JENIS[$this->jenis] ?? strtoupper($this->jenis);
    }

    public function labelStatus(): string
    {
        return self::STATUS_LABEL[$this->status] ?? $this->status;
    }

    public function namaLengkap(): string
    {
        return $this->labelJenis() . ' ' . $this->nama;
    }

    public function linkMaps(): ?string
    {
        return $this->lat !== null && $this->lng !== null
            ? 'https://www.google.com/maps?q=' . $this->lat . ',' . $this->lng
            : null;
    }

    /** id titik ini + semua turunannya (untuk mencegah induk melingkar). @return int[] */
    public function idTurunan(): array
    {
        $semua = self::pluck('induk_id', 'id')->all();
        $hasil = [$this->id];
        $antre = [$this->id];
        while ($antre) {
            $id = array_shift($antre);
            foreach ($semua as $anak => $induk) {
                if ((int) $induk === (int) $id && ! in_array($anak, $hasil, true)) {
                    $hasil[] = $anak;
                    $antre[] = $anak;
                }
            }
        }

        return $hasil;
    }
}

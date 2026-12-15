<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Izin telat / setengah hari per tanggal shift (docs/RANCANGAN-ABSENSI.md tahap A3). */
class AbsenIzin extends Model
{
    protected $table = 'absen_izin';

    protected $guarded = ['id'];

    public const JENIS = [
        'telat' => 'Izin telat',
        'setengah_hari' => 'Izin setengah hari',
    ];

    public const STATUS = [
        'menunggu' => ['Menunggu persetujuan', 'warning'],
        'disetujui' => ['Disetujui', 'success'],
        'ditolak' => ['Ditolak', 'danger'],
        'batal' => ['Dibatalkan', 'secondary'],
    ];

    public const POTONGAN = [
        'tanpa' => 'Tanpa potongan KPI',
        'ringan' => 'Potongan ringan',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'putus_at' => 'datetime',
        'lat' => 'float',
        'lng' => 'float',
    ];

    /** Izin yang masih berlaku untuk menghitung status (menunggu atau disetujui). */
    public function berlaku(): bool
    {
        return in_array($this->status, ['menunggu', 'disetujui'], true);
    }
}

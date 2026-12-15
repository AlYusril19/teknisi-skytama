<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pendaftaran wajah untuk absensi (docs/RANCANGAN-ABSENSI.md tahap A2).
 * ciri = daftar sampel, masing-masing 128 angka ciri wajah, terenkripsi di database.
 */
class AbsenWajah extends Model
{
    protected $table = 'absen_wajah';

    protected $guarded = ['id'];

    protected $hidden = ['ciri'];

    public const STATUS = [
        'menunggu' => 'Menunggu persetujuan',
        'disetujui' => 'Terdaftar',
        'ditolak' => 'Ditolak',
        'diganti' => 'Diganti pendaftaran baru',
        'dihapus' => 'Dihapus admin',
    ];

    protected $casts = [
        'ciri' => 'encrypted:array',
        'jumlah_sampel' => 'integer',
        'setuju_at' => 'datetime',
        'berlaku_sampai' => 'date',
        'putus_at' => 'datetime',
    ];
}

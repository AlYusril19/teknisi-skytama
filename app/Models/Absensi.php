<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris absensi per orang per tanggal shift (docs/RANCANGAN-ABSENSI.md).
 * Kolom masuk_* dan pulang_* berpasangan; *_sah: sah | menunggu | disetujui | ditolak.
 */
class Absensi extends Model
{
    protected $table = 'absensi';

    protected $guarded = ['id'];

    public const STATUS = [
        'awal' => 'Datang lebih awal',
        'tepat' => 'Tepat waktu',
        'telat' => 'Terlambat',
        'tidak_hadir' => 'Tidak hadir (lewat ½ shift)',
    ];

    public const SAH = [
        'sah' => 'Sah',
        'menunggu' => 'Menunggu persetujuan',
        'disetujui' => 'Disetujui admin',
        'ditolak' => 'Ditolak admin',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'jadwal_mulai' => 'datetime',
        'jadwal_selesai' => 'datetime',
        'masuk_at' => 'datetime',
        'pulang_at' => 'datetime',
        'masuk_putus_at' => 'datetime',
        'pulang_putus_at' => 'datetime',
        'masuk_lat' => 'float',
        'masuk_lng' => 'float',
        'pulang_lat' => 'float',
        'pulang_lng' => 'float',
        'masuk_wajah_jarak' => 'float',
        'pulang_wajah_jarak' => 'float',
        'masuk_kedip' => 'boolean',
        'pulang_kedip' => 'boolean',
        'urgensi' => 'boolean',
        'urgensi_at' => 'datetime',
    ];

    /** Hasil pencocokan wajah (tahap A2). */
    public const WAJAH = [
        'cocok' => 'Wajah cocok',
        'tidak_cocok' => 'Wajah tidak cocok',
        'belum_daftar' => 'Wajah belum terdaftar',
        'kedaluwarsa' => 'Pendaftaran wajah kedaluwarsa',
        'tidak_terdeteksi' => 'Wajah tidak terdeteksi',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Absen masuk / pulang dianggap berlaku (sah atau disetujui admin). */
    public function berlaku(string $jenis): bool
    {
        return $this->{$jenis . '_at'} && in_array($this->{$jenis . '_sah'}, ['sah', 'disetujui'], true);
    }
}

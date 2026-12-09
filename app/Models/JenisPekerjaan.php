<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Master jenis work order. Tingkat kesulitan & durasi standar dipakai agar penilaian KPI adil. */
class JenisPekerjaan extends Model
{
    protected $table = 'jenis_pekerjaan';

    protected $guarded = ['id'];

    protected $casts = [
        'tingkat_kesulitan' => 'integer',
        'durasi_standar_menit' => 'integer',
        'bobot_kpi' => 'decimal:2',
        'perlu_qc' => 'boolean',
        'perlu_pelanggan' => 'boolean',
        'aktif' => 'boolean',
    ];

    public const KESULITAN = [1 => 'Mudah', 2 => 'Sedang', 3 => 'Sulit', 4 => 'Sangat sulit', 5 => 'Khusus/ahli'];

    /** Jenis kegiatan di form laporan kerja lama untuk tiap jenis pekerjaan (lainnya: project). */
    public const KEGIATAN_LAPORAN = [
        'instalasi' => 'pemasangan',
        'perbaikan' => 'perbaikan',
        'ganti_perangkat' => 'perbaikan',
        'migrasi' => 'migrasi',
        'pemutusan' => 'pemutusan',
        'aktivasi_kembali' => 'pemasangan', // pelanggan eks terminated / suspend disambung kembali
    ];

    public function scopeAktif($q)
    {
        return $q->where('aktif', true);
    }
}

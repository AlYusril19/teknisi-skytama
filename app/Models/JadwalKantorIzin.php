<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** Permintaan sebuah kantor untuk mengambil anak magang yang sudah dijadwalkan di kantor lain. */
class JadwalKantorIzin extends Model
{
    protected $table = 'jadwal_kantor_izin';

    protected $guarded = ['id'];

    protected $casts = ['tanggal' => 'array', 'user_id' => 'integer', 'shift_kerja_id' => 'integer', 'dari_area_id' => 'integer', 'ke_area_id' => 'integer', 'diputus_at' => 'datetime'];

    public const STATUS = [
        'menunggu' => ['Menunggu izin', 'warning'],
        'disetujui' => ['Disetujui', 'success'],
        'ditolak' => ['Ditolak', 'danger'],
        'dibatalkan' => ['Dibatalkan', 'secondary'],
    ];

    public function shift()
    {
        return $this->belongsTo(ShiftKerja::class, 'shift_kerja_id');
    }

    public function labelTanggal(): string
    {
        return \App\Services\JadwalKantor::labelTanggal($this->tanggal);
    }

    /** Semua tanggalnya sudah lewat. */
    public function lewat(): bool
    {
        return Carbon::parse(max($this->tanggal))->lt(today());
    }
}

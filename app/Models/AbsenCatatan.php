<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catatan disiplin absen (docs/RANCANGAN-ABSENSI.md tahap A3): telat, tidak hadir, lupa absen pulang, pulang cepat.
 * Alur seperti WorkOrderCatatan: aktif -> staf mengajukan alasan (diajukan) -> admin mengecualikan atau tetap berlaku.
 * Pengurangan KPI-nya dihitung di tahap A5.
 */
class AbsenCatatan extends Model
{
    protected $table = 'absen_catatan';

    protected $guarded = ['id'];

    public const JENIS = [
        'telat' => 'Terlambat masuk',
        'tidak_hadir' => 'Tidak hadir',
        'lupa_pulang' => 'Lupa absen pulang',
        'pulang_cepat' => 'Pulang sebelum shift selesai',
    ];

    public const STATUS = [
        'aktif' => ['Berlaku', 'danger'],
        'diajukan' => ['Alasan diajukan', 'warning'],
        'dikecualikan' => ['Dikecualikan', 'success'],
    ];

    protected $casts = [
        'tanggal' => 'date',
        'menit' => 'integer',
        'diajukan_at' => 'datetime',
        'diputus_at' => 'datetime',
    ];

    /** Uraian singkat, mis. "Terlambat masuk 15 menit". */
    public function uraian(): string
    {
        $t = self::JENIS[$this->jenis] ?? $this->jenis;
        if ($this->menit > 0 && in_array($this->jenis, ['telat', 'pulang_cepat'], true)) {
            $t .= ' ' . $this->menit . ' menit';
        }

        return $t . ($this->bobot === 'ringan' ? ' (potongan ringan)' : '');
    }
}

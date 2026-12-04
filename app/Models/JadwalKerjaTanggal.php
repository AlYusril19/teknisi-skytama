<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Jadwal kerja satu pengguna pada satu tanggal, menimpa jadwal tetap: tukar shift, libur / cuti (admin),
 * atau jam hadir sebenarnya dari web absensi (sumber = absensi).
 */
class JadwalKerjaTanggal extends Model
{
    protected $table = 'jadwal_kerja_tanggal';

    protected $guarded = ['id'];

    protected $casts = ['tanggal' => 'date', 'mulai_at' => 'datetime', 'selesai_at' => 'datetime'];

    public const STATUS = [
        'kerja' => 'Kerja',
        'libur' => 'Libur',
        'cuti' => 'Cuti',
        'izin' => 'Izin',
        'sakit' => 'Sakit',
    ];

    public function shift()
    {
        return $this->belongsTo(ShiftKerja::class, 'shift_kerja_id');
    }
}

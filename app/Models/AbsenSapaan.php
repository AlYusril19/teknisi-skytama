<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Bank template sapaan web absensi (tahap A4). Isian: {nama} {shift} {jam} {tanggal} {sampai}. */
class AbsenSapaan extends Model
{
    protected $table = 'absen_sapaan';

    protected $guarded = ['id'];

    protected $casts = ['aktif' => 'boolean'];

    public const JENIS = [
        'pagi' => 'Sapaan sebelum shift',
        'tepat' => 'Absen tepat waktu',
        'awal' => 'Datang lebih awal',
        'sakit' => 'Izin sakit disetujui',
        'izin' => 'Izin / cuti disetujui',
        'kembali' => 'Selamat bekerja kembali',
        'izin_telat' => 'Izin telat disetujui',
    ];
}

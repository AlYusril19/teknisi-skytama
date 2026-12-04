<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pengajuan cuti / izin / sakit. Disetujui admin → tanggal-tanggalnya tercatat di jadwal kerja (sumber = pengajuan). */
class PengajuanIzin extends Model
{
    protected $table = 'pengajuan_izin';

    protected $guarded = ['id'];

    protected $casts = ['mulai' => 'date', 'selesai' => 'date', 'diputuskan_at' => 'datetime'];

    public const JENIS = ['cuti' => 'Cuti', 'izin' => 'Izin', 'sakit' => 'Sakit'];

    /** Jenis yang wajib melampirkan bukti. */
    public const WAJIB_BUKTI = ['izin', 'sakit'];

    public const STATUS = [
        'menunggu' => ['Menunggu', 'bg-label-warning'],
        'disetujui' => ['Disetujui', 'bg-label-success'],
        'ditolak' => ['Ditolak', 'bg-label-danger'],
        'dibatalkan' => ['Dibatalkan', 'bg-label-secondary'],
    ];

    public function badge(): string
    {
        [$l, $w] = self::STATUS[$this->status] ?? [$this->status, 'bg-label-secondary'];

        return '<span class="badge ' . $w . '">' . e($l) . '</span>';
    }

    public function jumlahHari(): int
    {
        return $this->mulai->diffInDays($this->selesai) + 1;
    }
}

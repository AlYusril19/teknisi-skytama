<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Aduan kejanggalan dari mitra (hitungan tagihan / pekerjaan teknisi). Bila diterima, masuk pengurangan KPI pelanggar. */
class AduanMitra extends Model
{
    protected $table = 'aduan_mitra';

    protected $guarded = ['id'];

    protected $casts = ['diputuskan_at' => 'datetime'];

    public const KATEGORI = [
        'hitungan' => 'Hitungan tagihan janggal',
        'pekerjaan' => 'Pekerjaan teknisi tidak sesuai',
        'lainnya' => 'Lainnya',
    ];

    public const DUGAAN = [
        'admin' => 'Kesalahan admin',
        'teknisi' => 'Kesalahan teknisi',
        'tidak_tahu' => 'Belum tahu',
    ];

    public const STATUS = [
        'baru' => 'Baru',
        'diproses' => 'Sedang diperiksa',
        'diterima' => 'Diterima (terbukti)',
        'ditolak' => 'Ditolak',
    ];

    private const WARNA = ['baru' => 'bg-label-danger', 'diproses' => 'bg-label-warning', 'diterima' => 'bg-label-success', 'ditolak' => 'bg-label-secondary'];

    public function penagihan()
    {
        return $this->belongsTo(Penagihan::class, 'penagihan_id')->withTrashed();
    }

    public function laporan()
    {
        return $this->belongsTo(LaporanKerja::class, 'laporan_kerja_id');
    }

    public function badgeStatus(): string
    {
        return '<span class="badge ' . (self::WARNA[$this->status] ?? 'bg-label-secondary') . '">' . e(self::STATUS[$this->status] ?? $this->status) . '</span>';
    }

    public function terbuka(): bool
    {
        return in_array($this->status, ['baru', 'diproses'], true);
    }
}

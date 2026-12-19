<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catatan disiplin teknisi per WO (mengurangi KPI kecuali dikecualikan admin):
 * garansi (keluhan berulang dalam masa garansi), telat mulai, terlalu lama tanpa update status,
 * status dibuat sekaligus, di luar lokasi / tanpa GPS, laporan telat.
 */
class WorkOrderCatatan extends Model
{
    protected $table = 'work_order_catatan';

    protected $guarded = ['id'];

    protected $casts = ['bobot' => 'float', 'diajukan_at' => 'datetime', 'diputus_at' => 'datetime'];

    public const JENIS = [
        'garansi' => 'Keluhan berulang (masa garansi)',
        'telat_mulai' => 'Terlambat mulai mengerjakan',
        'lama_kerja' => 'Status tidak diperbarui (melebihi batas waktu kerja)',
        'sekaligus' => 'Status dibuat sekaligus (tidak real-time)',
        'lokasi' => 'Di luar lokasi / tanpa GPS',
        'laporan' => 'Laporan kerja terlambat dikirim',
        'tutup_kerja' => 'WO ditutup otomatis: sedang dikerjakan terlalu lama',
        'tutup_tunda' => 'WO ditutup otomatis: tertunda terlalu lama',
    ];

    /** Kunci pengaturan pengurangan KPI per jenis. */
    public const KURANG = [
        'garansi' => 'kpi_kurang_garansi',
        'telat_mulai' => 'kpi_kurang_telat_mulai',
        'lama_kerja' => 'kpi_kurang_lama_kerja',
        'sekaligus' => 'kpi_kurang_sekaligus',
        'lokasi' => 'kpi_kurang_lokasi',
        'laporan' => 'kpi_kurang_laporan',
        'tutup_kerja' => 'kpi_kurang_tutup_kerja',
        'tutup_tunda' => 'kpi_kurang_tutup_tunda',
    ];

    public const PENYEBAB = [
        'kelalaian' => 'Kelalaian / hasil pekerjaan sebelumnya kurang baik',
        'alam' => 'Faktor alam (petir, angin, banjir, pohon tumbang)',
        'pihak_lain' => 'Kerusakan oleh pihak lain (proyek, kendaraan, hewan)',
        'pelanggan' => 'Perangkat / kelalaian pelanggan',
        'jaringan' => 'Gangguan jaringan di luar pekerjaan sebelumnya',
        'lain' => 'Lainnya (jelaskan)',
    ];

    public const STATUS = [
        'aktif' => ['Mengurangi KPI', 'bg-label-danger'],
        'diajukan' => ['Pengecualian diajukan', 'bg-label-warning'],
        'dikecualikan' => ['Dikecualikan', 'bg-label-success'],
    ];

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function referensi()
    {
        return $this->belongsTo(WorkOrder::class, 'referensi_wo_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function badge(): string
    {
        [$l, $w] = self::STATUS[$this->status] ?? [$this->status, 'bg-label-secondary'];

        return '<span class="badge ' . $w . '">' . e($l) . '</span>';
    }

    public function label(): string
    {
        return self::JENIS[$this->jenis] ?? $this->jenis;
    }
}

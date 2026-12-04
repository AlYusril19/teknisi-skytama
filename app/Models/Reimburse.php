<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengajuan reimburse teknisi. Tidak masuk tagihan mitra.
 * - dari laporan kerja (laporan_id terisi): BBM kendaraan mandiri, lewat form laporan
 * - mandiri (laporan_id NULL): teknisi mengajukan sendiri di menu Reimburse BBM, kendaraan kantor maupun mandiri
 */
class Reimburse extends Model
{
    protected $table = 'reimburse';

    public const STATUS = ['diajukan' => 'Diajukan', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak'];

    protected $fillable = [
        'laporan_id', 'user_id', 'kendaraan_id', 'jenis', 'tanggal_beli', 'nominal', 'foto_nota', 'keterangan',
        'status', 'nominal_disetujui', 'catatan_admin', 'diproses_oleh', 'diproses_pada',
    ];

    protected $casts = [
        'nominal' => 'decimal:2',
        'nominal_disetujui' => 'decimal:2',
        'diproses_pada' => 'datetime',
        'tanggal_beli' => 'date',
    ];

    public function laporan()
    {
        return $this->belongsTo(LaporanKerja::class, 'laporan_id');
    }

    public function kendaraan()
    {
        return $this->belongsTo(Kendaraan::class);
    }

    public function urlNota(): ?string
    {
        return $this->foto_nota ? asset('storage/' . $this->foto_nota) : null;
    }

    public function badge(): string
    {
        return ['diajukan' => 'bg-label-warning', 'disetujui' => 'bg-label-success', 'ditolak' => 'bg-label-danger'][$this->status] ?? 'bg-label-secondary';
    }

    public function komentar()
    {
        return $this->hasMany(ReimburseKomentar::class)->orderBy('id');
    }

    public function mandiri(): bool
    {
        return $this->laporan_id === null;
    }

    /** Teknisi pemilik boleh mengubah/menghapus selama belum disetujui. */
    public function bolehDiubahPemilik(): bool
    {
        return $this->status !== 'disetujui';
    }

    public function judul(): string
    {
        return 'Reimburse #' . $this->id . ($this->kendaraan ? ' · ' . $this->kendaraan->nama : '');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengajuan reimburse teknisi. Tidak masuk tagihan mitra.
 * - dari laporan kerja (laporan_id terisi): kendaraan pribadi, dibuat admin lewat tombol Klaim (App\Services\KlaimKendaraan, kolom klaim terisi).
 *   Tanpa klaim = nota BBM yang dulu diajukan teknisi lewat form laporan (sebelum 29 Des 2026).
 * - mandiri (laporan_id NULL): teknisi mengajukan sendiri di menu Reimburse BBM untuk kendaraan kantor
 */
class Reimburse extends Model
{
    protected $table = 'reimburse';

    public const STATUS = ['diajukan' => 'Diajukan', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'dicairkan' => 'Dicairkan'];

    /** Sudah diputuskan admin dan tidak boleh diubah teknisi / form laporan. "dicairkan" = sudah ditransfer (integrasi finance). */
    public const TERKUNCI = ['disetujui', 'dicairkan'];

    protected $fillable = [
        'laporan_id', 'user_id', 'kendaraan_id', 'jenis', 'tanggal_beli', 'nominal', 'foto_nota', 'keterangan',
        'status', 'nominal_disetujui', 'catatan_admin', 'diproses_oleh', 'diproses_pada', 'pencairan_id', 'klaim', 'klaim_kunci',
    ];

    protected $casts = [
        'nominal' => 'decimal:2',
        'nominal_disetujui' => 'decimal:2',
        'diproses_pada' => 'datetime',
        'tanggal_beli' => 'date',
        'klaim' => 'array',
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
        return ['diajukan' => 'bg-label-warning', 'disetujui' => 'bg-label-success', 'ditolak' => 'bg-label-danger', 'dicairkan' => 'bg-label-info'][$this->status] ?? 'bg-label-secondary';
    }

    /** Pencairan (transfer akhir bulan) yang memuat reimburse ini. */
    public function pencairan()
    {
        return $this->belongsTo(PencairanReimburse::class, 'pencairan_id');
    }

    public function komentar()
    {
        return $this->hasMany(ReimburseKomentar::class)->orderBy('id');
    }

    public function mandiri(): bool
    {
        return $this->laporan_id === null;
    }

    /** Teknisi pemilik boleh mengubah/menghapus selama belum disetujui (atau dicairkan). */
    public function bolehDiubahPemilik(): bool
    {
        return ! in_array($this->status, self::TERKUNCI, true);
    }

    public function judul(): string
    {
        return 'Reimburse #' . $this->id . ($this->kendaraan ? ' · ' . $this->kendaraan->nama : '');
    }
}

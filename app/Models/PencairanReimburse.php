<?php

namespace App\Models;

use App\Casts\TeksTerenkripsi;
use Illuminate\Database\Eloquent\Model;

/**
 * Pencairan reimburse akhir bulan: satu transfer / pembayaran ke satu teknisi untuk satu periode.
 * Tidak pernah dihapus; koreksi = status "dibatalkan" (reimburse di dalamnya kembali "disetujui").
 * Rekening tujuan adalah salinan saat dicairkan (terenkripsi), tidak ikut berubah bila profil teknisi diubah.
 */
class PencairanReimburse extends Model
{
    protected $table = 'pencairan_reimburse';

    public const METODE = [
        'transfer' => 'Transfer',
        'tunai' => 'Tunai',
        'sudah_dibayar' => 'Sudah dibayar sebelumnya',
    ];

    protected $fillable = [
        'periode', 'user_id', 'jumlah_reimburse', 'total', 'rekening_sumber_id', 'kas_id', 'tanggal_bayar',
        'bank_tujuan', 'rekening_tujuan', 'atas_nama_tujuan', 'metode', 'nomor_referensi', 'waktu_transfer',
        'bukti_transfer', 'catatan', 'rincian', 'status', 'dicairkan_oleh', 'dicairkan_at',
        'dibatalkan_oleh', 'dibatalkan_at', 'alasan_batal',
    ];

    protected $casts = [
        'rekening_tujuan' => TeksTerenkripsi::class,
        'rincian' => 'array',
        'tanggal_bayar' => 'date',
        'waktu_transfer' => 'datetime',
        'dicairkan_at' => 'datetime',
        'dibatalkan_at' => 'datetime',
    ];

    protected $hidden = ['rekening_tujuan'];

    /** Tanggal uang keluar. Data lama belum punya tanggal_bayar: pakai jam transfer, lalu saat dicatat. */
    public const TANGGAL_BAYAR = 'COALESCE(pencairan_reimburse.tanggal_bayar, DATE(pencairan_reimburse.waktu_transfer), DATE(pencairan_reimburse.dicairkan_at))';

    public function tanggalBayar(): ?\Carbon\Carbon
    {
        return $this->tanggal_bayar ?? $this->waktu_transfer ?? $this->dicairkan_at;
    }

    public function reimburse()
    {
        return $this->hasMany(Reimburse::class, 'pencairan_id');
    }

    public function rekeningSumber()
    {
        return $this->belongsTo(RekeningBank::class, 'rekening_sumber_id');
    }

    public function kas()
    {
        return $this->belongsTo(KasTunai::class, 'kas_id');
    }

    /** "BRI ****8812 a.n. BUDI" atau null bila tanpa rekening (tunai / sudah dibayar). */
    public function tujuanTersamar(): ?string
    {
        if (! $this->bank_tujuan && ! $this->rekening_tujuan) {
            return null;
        }

        return trim($this->bank_tujuan . ' ****' . substr((string) $this->rekening_tujuan, -4) . ($this->atas_nama_tujuan ? ' a.n. ' . $this->atas_nama_tujuan : ''));
    }

    public function urlBukti(): ?string
    {
        return $this->bukti_transfer ? route('bukti.pencairan', $this->id) : null;
    }

    /** Nama bulan periode, mis. "Desember 2026". */
    public function namaPeriode(): string
    {
        return \Carbon\Carbon::createFromFormat('Y-m-d', $this->periode . '-01')->translatedFormat('F Y');
    }
}

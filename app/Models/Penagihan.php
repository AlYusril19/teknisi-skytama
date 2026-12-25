<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Penagihan extends Model
{
    use HasFactory;
    // tagihan yang dihapus = dibatalkan; barisnya tetap ada untuk web finance (App\Services\PembatalanTagihan)
    use SoftDeletes;
    protected $table = 'penagihan';
    protected $fillable = [
        'customer_id',
        'mitra_luar_id',
        'user_id',
        'tanggal_tagihan',
        'tanggal_jatuh_tempo',
        'tanggal_lunas',
        'diskon',
        'status',
        'keterangan',
        'pelanggan_nama', // salinan nama & akun mitra saat invoice dibuat
        'pelanggan_mitra_id',
    ];

    protected $casts = ['dibatalkan_at' => 'datetime'];

    public function laporan_kerja()
    {
        return $this->hasMany(LaporanKerja::class, 'penagihan_id');
    }

    public function pembayaran()
    {
        return $this->hasMany(Pembayaran::class, 'penagihan_id');
    }

    /** Penagihan mitra tidak terdaftar (customer_id kosong). */
    public function mitraLuar()
    {
        return $this->belongsTo(MitraLuar::class, 'mitra_luar_id');
    }

    public function penjualan()
    {
        return $this->hasMany(Penjualan::class, 'penagihan_id');
    }

    /** Total tagihan = tagihan laporan kerja + penjualan barang (rumus sama dengan controller pembayaran). */
    public function totalNominal(): float
    {
        if ($this->trashed()) { // batal: isinya sudah dilepas, pakai nilai yang dibekukan
            return (float) $this->total_tagihan;
        }

        return (float) $this->laporan_kerja->flatMap->tagihan->sum('total_biaya') + (float) $this->penjualan->sum('total_biaya');
    }

    /** Pembayaran yang belum dibatalkan (dikonfirmasi + menunggu konfirmasi): dasar hitung sisa tagihan. */
    public function totalDibayar(): float
    {
        return (float) $this->pembayaran->where('status', '!=', 'cancel')->sum('jumlah_dibayar');
    }

    /** Pembayaran sah (sudah dikonfirmasi / dicatat admin, tidak dibatalkan): dasar status lunas / angsur. */
    public function totalDikonfirmasi(): float
    {
        return (float) $this->pembayaran->whereNotIn('status', Pembayaran::STATUS_BELUM_SAH)->sum('jumlah_dibayar');
    }

    /** Pembayaran mitra yang masih menunggu konfirmasi admin. */
    public function totalMenunggu(): float
    {
        return (float) $this->pembayaran->where('status', 'pending')->sum('jumlah_dibayar');
    }

    /** Nomor invoice, sama persis dengan helper getInv() tanpa query ulang. */
    public function nomorInvoice(): string
    {
        if (! $this->customer_id && $this->mitra_luar_id) { // mitra tidak terdaftar: awalan ML
            return 'ML' . $this->mitra_luar_id . $this->user_id . \Carbon\Carbon::parse($this->tanggal_tagihan)->format('ym') . $this->id;
        }

        return $this->customer_id . $this->user_id . \Carbon\Carbon::parse($this->tanggal_tagihan)->format('ym') . $this->id;
    }

    /** [label, warna] status tagihan untuk badge. */
    public function statusTampil(): array
    {
        if ($this->trashed()) {
            return ['Dibatalkan', 'secondary'];
        }

        return match ($this->status) {
            'lunas' => ['Lunas', 'success'],
            'angsur' => ['Diangsur', 'warning'],
            default => ['Belum dibayar', 'danger'],
        };
    }
}

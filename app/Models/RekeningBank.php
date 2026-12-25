<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Rekening bank perusahaan: tujuan transfer pembayaran tagihan mitra (dikelola admin). */
class RekeningBank extends Model
{
    protected $table = 'rekening_bank';

    protected $fillable = ['nama_bank', 'kode_bank', 'nomor_rekening', 'atas_nama', 'cabang', 'catatan', 'aktif', 'urutan'];

    protected $casts = ['aktif' => 'boolean', 'urutan' => 'integer'];

    public function scopeAktif($q)
    {
        return $q->where('aktif', true);
    }

    public function scopeUrut($q)
    {
        return $q->orderBy('urutan')->orderBy('nama_bank')->orderBy('id');
    }

    public function pembayaran()
    {
        return $this->hasMany(Pembayaran::class, 'bank_id');
    }

    public function pencairan()
    {
        return $this->hasMany(PencairanReimburse::class, 'rekening_sumber_id');
    }

    /** "BCA · 1234567890 a.n. PT Contoh" */
    public function label(): string
    {
        return "{$this->nama_bank} · {$this->nomor_rekening} a.n. {$this->atas_nama}";
    }
}

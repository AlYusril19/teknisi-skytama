<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Saldo satu mitra: pelanggan Gudang (customer_id) atau mitra tidak terdaftar (mitra_luar_id).
 * Kolom saldo hanya diubah lewat App\Services\SaldoMitraLayanan (baris ini dikunci lebih dulu).
 */
class SaldoMitra extends Model
{
    protected $table = 'saldo_mitra';

    protected $fillable = ['customer_id', 'mitra_luar_id', 'nama', 'saldo'];

    protected $casts = ['customer_id' => 'integer', 'mitra_luar_id' => 'integer', 'saldo' => 'integer'];

    public function pencairan()
    {
        return $this->hasMany(PencairanSaldo::class, 'saldo_mitra_id');
    }

    public function label(): string
    {
        return $this->nama ?: ($this->customer_id ? 'Pelanggan #' . $this->customer_id : 'Mitra tidak terdaftar #' . $this->mitra_luar_id);
    }

    /** Halaman tagihan pemilik saldo. */
    public function urlTagihan(): string
    {
        return $this->customer_id ? route('penagihan-admin.show', $this->customer_id) : route('mitra-luar.index');
    }
}

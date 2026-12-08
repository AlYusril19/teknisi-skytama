<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pembayaran extends Model
{
    use HasFactory;
    protected $table = 'pembayaran';
    protected $fillable = [
        'bank_id',
        'metode',
        'nama_pengirim',
        'penagihan_id',
        'customer_id',
        'tanggal_bayar',
        'tanggal_konfirmasi',
        'jumlah_dibayar',
        'status',
        'bukti_bayar',
        'catatan'
    ];

    /** Metode bayar. Data lama: null (tidak dicatat). */
    public const METODE = ['transfer' => 'Transfer bank', 'tunai' => 'Tunai'];

    /** Rekening perusahaan tujuan transfer (kolom bank_id). */
    public function rekening()
    {
        return $this->belongsTo(RekeningBank::class, 'bank_id');
    }

    /** Ringkasan cara bayar untuk ditampilkan: "Transfer · BCA 123..." / "Tunai" / null bila tidak dicatat. */
    public function caraBayar(): ?string
    {
        if ($this->metode === 'tunai') {
            return 'Tunai';
        }
        if ($this->metode === 'transfer' || $this->bank_id) {
            return 'Transfer' . ($this->rekening ? " · {$this->rekening->nama_bank} {$this->rekening->nomor_rekening}" : '');
        }

        return null;
    }

    /** [label, warna] status pembayaran untuk badge. */
    public function statusTampil(): array
    {
        return match ($this->status) {
            'pending' => ['Menunggu konfirmasi', 'warning'],
            'cancel' => ['Dibatalkan', 'danger'],
            'manual' => ['Dicatat admin', 'info'],
            default => ['Dikonfirmasi', 'success'],
        };
    }

    public function penagihan() {
        return $this->belongsTo(Penagihan::class, 'penagihan_id', 'id')
            ->with('laporan_kerja.tagihan');
    }
}

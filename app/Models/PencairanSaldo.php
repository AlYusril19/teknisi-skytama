<?php

namespace App\Models;

use App\Casts\TeksTerenkripsi;
use Illuminate\Database\Eloquent\Model;

/**
 * Uang yang keluar dari saldo mitra. Saldo sudah dikurangi sejak diajukan; ditolak / dibatalkan = saldo kembali.
 * Nama kolom uangnya sama dengan PencairanReimburse, supaya API finance memperlakukan keduanya sama.
 */
class PencairanSaldo extends Model
{
    protected $table = 'pencairan_saldo';

    public const JENIS = ['pencairan' => 'Pencairan saldo', 'transfer_kembali' => 'Transfer kembali'];

    public const METODE = ['transfer' => 'Transfer', 'tunai' => 'Tunai'];

    /** Status yang memakai saldo (dicadangkan atau sudah dibayar). */
    public const MEMAKAI_SALDO = ['menunggu', 'disetujui', 'dicairkan'];

    protected $guarded = ['id'];

    protected $casts = [
        'total' => 'integer',
        'rekening_tujuan' => TeksTerenkripsi::class,
        'tanggal_bayar' => 'date',
        'waktu_transfer' => 'datetime',
        'diputus_at' => 'datetime',
        'dicairkan_at' => 'datetime',
        'dibatalkan_at' => 'datetime',
    ];

    protected $hidden = ['rekening_tujuan'];

    public function saldoMitra()
    {
        return $this->belongsTo(SaldoMitra::class, 'saldo_mitra_id');
    }

    public function rekeningSumber()
    {
        return $this->belongsTo(RekeningBank::class, 'rekening_sumber_id');
    }

    public function kas()
    {
        return $this->belongsTo(KasTunai::class, 'kas_id');
    }

    public function urlBukti(): ?string
    {
        return $this->bukti_transfer ? route('bukti.pencairan-saldo', $this->id) : null;
    }

    /** [label, warna] untuk badge. */
    public function statusTampil(): array
    {
        return match ($this->status) {
            'menunggu' => ['Menunggu persetujuan', 'warning'],
            'disetujui' => ['Disetujui, belum dibayar', 'info'],
            'dicairkan' => ['Dibayar', 'success'],
            'ditolak' => ['Ditolak', 'danger'],
            default => ['Dibatalkan', 'secondary'],
        };
    }
}

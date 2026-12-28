<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Aturan tanggal mulai periode kerja: pengajuan admin & riwayatnya. Lihat App\Services\PeriodeKerja. */
class AturanPeriode extends Model
{
    protected $table = 'periode_kerja';

    protected $guarded = ['id'];

    protected $casts = ['tanggal_mulai' => 'integer', 'berlaku' => 'date', 'diputus_at' => 'datetime'];

    public function judul(): string
    {
        return 'Periode kerja ' . \App\Services\PeriodeKerja::teks($this->tanggal_mulai) . ', mulai periode '
            . $this->berlaku->copy()->locale('id')->translatedFormat('F Y');
    }

    /** [label, warna] untuk badge. */
    public function statusTampil(): array
    {
        return match ($this->status) {
            'menunggu' => ['Menunggu persetujuan', 'warning'],
            'disetujui' => ['Disetujui', 'success'],
            'ditolak' => ['Ditolak', 'danger'],
            default => ['Ditarik', 'secondary'],
        };
    }
}

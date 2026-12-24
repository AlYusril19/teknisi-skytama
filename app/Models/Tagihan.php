<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tagihan extends Model
{
    use HasFactory;
    protected $table = 'tagihan';

    protected $fillable = [
        'laporan_id', 
        'nama_biaya', 
        'total_biaya',
        'rincian',
        'total_sebelum_diskon',
        'potongan_diskon',
    ];

    protected $casts = [
        'rincian' => 'array',
    ];

    /** Baris berdiskon yang nilai aslinya tidak bisa diketahui (mis. diskon 100%): kolom sebelum diskon dibiarkan kosong. */
    public bool $diskonTidakDiketahui = false;

    /** Keterangan untuk admin di bawah baris transport: alasan batas KM & diskon ganti waktu. Null bila baris sudah diubah manual. */
    public function catatanTransport(): ?string
    {
        $diskon = is_array($this->rincian) && empty($this->rincian['manual']) ? ($this->rincian['perjalanan']['catatan_diskon'] ?? null) : null;

        return implode('. ', array_filter([\App\Services\BatasTransport::alasan($this), $diskon])) ?: null;
    }

    protected static function booted(): void
    {
        // baris tanpa info diskon (biaya barang, baris manual baru): sebelum diskon = nilai tagihan
        static::creating(function (Tagihan $t) {
            if ($t->total_sebelum_diskon === null && ! $t->diskonTidakDiketahui && \App\Services\DiskonTagihan::adaKolom()) {
                $t->forceFill(\App\Services\DiskonTagihan::kolom((float) $t->total_biaya, null));
            }
        });
        // isi invoice berubah: total invoice dibekukan ulang (tercatat di audit log)
        static::saved(fn (Tagihan $t) => \App\Services\DiskonTagihan::bekukanLaporan($t->laporan_id, 'baris tagihan laporan #' . $t->laporan_id . ' diubah'));
        static::deleted(fn (Tagihan $t) => \App\Services\DiskonTagihan::bekukanLaporan($t->laporan_id, 'baris tagihan laporan #' . $t->laporan_id . ' dihapus'));
    }
}

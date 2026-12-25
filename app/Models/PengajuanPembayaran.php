<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pengajuan ubah / batal pembayaran oleh admin, diputus superadmin. Lihat App\Services\PersetujuanPembayaran. */
class PengajuanPembayaran extends Model
{
    protected $table = 'pengajuan_pembayaran';

    protected $guarded = ['id'];

    protected $casts = ['sebelum' => 'array', 'sesudah' => 'array', 'diputus_at' => 'datetime'];

    /** Kolom pembayaran yang boleh diubah => label. */
    public const KOLOM = [
        'jumlah_dibayar' => 'Nominal',
        'tanggal_bayar' => 'Tanggal bayar',
        'metode' => 'Cara bayar',
        'bank_id' => 'Rekening tujuan',
        'kas_id' => 'Kas penerima',
        'nama_pengirim' => 'Nama pengirim',
        'bank_pengirim' => 'Bank pengirim',
        'rekening_pengirim' => 'Rekening pengirim',
        'nomor_referensi' => 'No. referensi',
        'waktu_transfer' => 'Jam transfer',
    ];

    public function pembayaran()
    {
        return $this->belongsTo(Pembayaran::class, 'pembayaran_id');
    }

    public function penagihan()
    {
        return $this->belongsTo(Penagihan::class, 'penagihan_id')->withTrashed();
    }

    /** @return array<int, array{0: string, 1: string, 2: string}> [label, sebelum, diajukan] siap tampil */
    public function perubahan(): array
    {
        $hasil = [];
        foreach (self::KOLOM as $kolom => $label) {
            if (array_key_exists($kolom, $this->sesudah ?? [])) {
                $hasil[] = [$label, self::tampil($kolom, $this->sebelum[$kolom] ?? null), self::tampil($kolom, $this->sesudah[$kolom])];
            }
        }

        return $hasil;
    }

    private static function tampil(string $kolom, $nilai): string
    {
        if ($nilai === null || $nilai === '') {
            return $kolom === 'metode' ? 'Tidak dicatat' : '-';
        }

        return (string) match ($kolom) {
            'jumlah_dibayar' => formatRupiah($nilai),
            'tanggal_bayar' => \Carbon\Carbon::parse($nilai)->translatedFormat('d M Y'),
            'waktu_transfer' => \Carbon\Carbon::parse($nilai)->translatedFormat('d M Y H:i'),
            'metode' => Pembayaran::METODE[$nilai] ?? $nilai,
            'kas_id' => KasTunai::find($nilai)?->nama ?? 'Kas #' . $nilai,
            'bank_id' => RekeningBank::find($nilai)?->label() ?? 'Rekening #' . $nilai,
            default => $nilai,
        };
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

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Perubahan gaji: pengajuan admin (diputus superadmin / owner) dan riwayatnya. Lihat App\Services\PersetujuanGaji. */
class PengajuanGaji extends Model
{
    protected $table = 'pengajuan_gaji';

    protected $guarded = ['id'];

    protected $casts = ['sebelum' => 'array', 'sesudah' => 'array', 'diputus_at' => 'datetime'];

    /** Kolom yang ditampilkan => label. */
    public const KOLOM = [
        'nama' => 'Nama item',
        'jenis' => 'Jenis',
        'jumlah' => 'Nominal',
        'aktif' => 'Status',
    ] + ItemGaji::SIFAT;

    public function judul(): string
    {
        return match ($this->jenis) {
            'tambah' => "Tambah {$this->item_nama} untuk {$this->pemilik_nama}",
            'ubah' => "Ubah {$this->item_nama} milik {$this->pemilik_nama}",
            'hapus' => "Hapus {$this->item_nama} dari {$this->pemilik_nama}",
            'kosongkan' => "Kosongkan gaji {$this->pemilik_nama}",
            default => "Ubah item gaji {$this->item_nama}",
        };
    }

    /** @return array<int, array{0: string, 1: string, 2: string}> [label, sekarang, diajukan] siap tampil */
    public function perubahan(): array
    {
        if ($this->jenis === 'kosongkan') {
            return array_map(fn ($b) => [$b['nama'] ?? 'Item #' . $b['item_gaji_id'], self::nominal($b), 'dihapus'], $this->sebelum ?? []);
        }
        if ($this->jenis === 'hapus') {
            return [['Nominal', self::nominal($this->sebelum ?? []), 'dihapus']];
        }
        $hasil = [];
        foreach (self::KOLOM as $kolom => $label) {
            if (! array_key_exists($kolom, $this->sesudah ?? [])) {
                continue;
            }
            $lama = $this->sebelum[$kolom] ?? null;
            $baru = $this->sesudah[$kolom];
            if ($this->jenis === 'tambah' || $lama != $baru) {
                $hasil[] = [$label, $this->jenis === 'tambah' ? '-' : self::tampil($kolom, $lama), self::tampil($kolom, $baru)];
            }
        }

        return $hasil;
    }

    private static function nominal(array $b): string
    {
        return (($b['jenis'] ?? '') === 'potong' ? '-' : '') . formatRupiah($b['jumlah'] ?? 0) . (($b['aktif'] ?? 1) ? '' : ' (nonaktif)');
    }

    private static function tampil(string $kolom, $nilai): string
    {
        return match (true) {
            $kolom === 'aktif' => $nilai ? 'Aktif' : 'Nonaktif',
            isset(ItemGaji::SIFAT[$kolom]) => $nilai ? 'Ya' : 'Tidak',
            $kolom === 'jumlah' => $nilai === null ? '-' : formatRupiah($nilai),
            default => (string) $nilai,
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

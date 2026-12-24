<?php

namespace App\Services;

use App\Models\LaporanKerja;
use App\Models\Penagihan;
use App\Models\Tagihan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan tagihan sebelum diskon (integrasi finance tahap 1, docs/RANCANGAN-INTEGRASI-FINANCE.md).
 *
 * - tagihan.total_biaya tetap = nilai yang ditagihkan (sudah dipotong diskon). Rumus tagihan TIDAK berubah;
 *   mesin hitung hanya ikut melaporkan nilai sebelum faktor diskon.
 * - tagihan.total_sebelum_diskon & potongan_diskon: nilai asli & besar potongan per baris.
 * - penagihan.total_*: total invoice dibekukan; dihitung ulang bila isi invoice berubah (tercatat di audit log).
 * Aman sebelum migration dijalankan: semua method diam bila kolom belum ada.
 */
class DiskonTagihan
{
    private static ?bool $adaTagihan = null;
    private static ?bool $adaPenagihan = null;

    public static function adaKolom(): bool
    {
        return self::$adaTagihan ??= Schema::hasColumn('tagihan', 'total_sebelum_diskon') && Schema::hasColumn('tagihan', 'potongan_diskon');
    }

    public static function adaKolomPenagihan(): bool
    {
        return self::$adaPenagihan ??= Schema::hasColumn('penagihan', 'total_tagihan');
    }

    public static function reset(): void
    {
        self::$adaTagihan = self::$adaPenagihan = null;
    }

    /**
     * Kolom diskon untuk satu baris tagihan baru. $sebelum null = baris tanpa diskon (sebelum = total).
     *
     * @return array<string, float|null>
     */
    public static function kolom(float $total, ?float $sebelum): array
    {
        if (! self::adaKolom()) {
            return [];
        }
        $total = round($total);
        $sebelum = $sebelum === null ? $total : max($total, round($sebelum));

        return ['total_sebelum_diskon' => $sebelum, 'potongan_diskon' => $sebelum - $total];
    }

    /**
     * Baris diubah manual oleh admin: nilai baru dianggap nilai yang ditagihkan, dengan PERSEN potongan baris yang sama
     * seperti sebelumnya (baris tanpa diskon tetap tanpa diskon). Dipanggil sebelum baris diperbarui.
     *
     * @return array<string, float|null>
     */
    public static function kolomUbahManual(Tagihan $t, float $totalBaru, $diskonLaporan = null): array
    {
        if (! self::adaKolom()) {
            return [];
        }
        $sebelumLama = $t->total_sebelum_diskon !== null ? (float) $t->total_sebelum_diskon : self::hitungBalik($t, $diskonLaporan === null ? null : (float) $diskonLaporan);
        if ($sebelumLama === null) {
            return ['total_sebelum_diskon' => null, 'potongan_diskon' => null];
        }
        $totalLama = (float) $t->total_biaya;
        if ($sebelumLama <= $totalLama) {
            return self::kolom($totalBaru, null); // tanpa diskon
        }
        $sisa = $totalLama / $sebelumLama; // bagian yang ditagihkan setelah diskon
        if ($sisa <= 0) {
            return ['total_sebelum_diskon' => null, 'potongan_diskon' => null];
        }

        return self::kolom($totalBaru, $totalBaru / $sisa);
    }

    /** Persen diskon yang berlaku untuk baris (dari rincian mesin hitung, cadangan: diskon laporan). */
    public static function persen(Tagihan $t, ?float $diskonLaporan = null): float
    {
        $r = is_array($t->rincian) ? $t->rincian : [];
        $p = $r['diskon_persen'] ?? null;
        if ($p === null && preg_match('/\(([\d.]+)% Off\)/', (string) $t->nama_biaya, $m)) {
            $p = $m[1];
        }

        return max(0.0, min(100.0, (float) ($p ?? $diskonLaporan ?? 0)));
    }

    /**
     * Hitung balik nilai sebelum diskon untuk baris lama (tanpa catatan). Null = tidak bisa dipastikan
     * (diskon 100%, baris diubah manual saat berdiskon, atau transport tanpa rincian perjalanan).
     */
    public static function hitungBalik(Tagihan $t, ?float $diskonLaporan = null): ?float
    {
        $total = (float) $t->total_biaya;
        $nama = (string) $t->nama_biaya;
        $kenaDiskon = str_starts_with($nama, 'Biaya Kerja') || str_starts_with($nama, 'Biaya Lembur') || str_starts_with($nama, 'Biaya Transport');
        if (! $kenaDiskon) {
            return $total; // biaya barang, baris manual tanpa diskon, dll.
        }
        $d = self::persen($t, $diskonLaporan);
        $r = is_array($t->rincian) ? $t->rincian : [];
        // diskon khusus ganti waktu perjalanan (mesin baru)
        $potonganWaktu = empty($r['manual']) && str_starts_with($nama, 'Biaya Transport') ? (float) ($r['perjalanan']['potongan_waktu'] ?? 0) : 0.0;
        if ($d <= 0) {
            return $total + $potonganWaktu;
        }
        if (! empty($r['manual'])) {
            // admin memberi diskon lewat ubah manual: nilai sebelum diubah (tanpa "% Off") = nilai asli
            $asal = $r['manual']['sebelum'] ?? null;
            if (is_array($asal) && isset($asal['total']) && ! str_contains((string) ($asal['nama'] ?? ''), '% Off')
                && str_contains($nama, '% Off') && (float) $asal['total'] >= $total) {
                return round((float) $asal['total']);
            }

            return null;
        }
        if ($d >= 100) {
            return null;
        }
        $faktor = (100 - $d) / 100;
        if (str_starts_with($nama, 'Biaya Transport')) {
            // biaya perjalanan (jarak) tidak kena diskon laporan
            $perjalanan = $r['perjalanan']['total'] ?? null;
            if ($perjalanan === null) {
                return null;
            }
            $kena = $total - (float) $perjalanan;

            return $kena < 0 ? null : round((float) $perjalanan + $potonganWaktu + $kena / $faktor);
        }

        return round($total / $faktor);
    }

    /**
     * Bekukan total invoice dari baris tagihan laporan-laporannya + penjualan barang.
     * Tidak mengubah rumus: total_tagihan = Penagihan::totalNominal(). Perubahan nilai tercatat di audit log.
     */
    public static function bekukan(Penagihan $p, string $sebab = 'dibuat'): void
    {
        if (! self::adaKolomPenagihan()) {
            return;
        }
        try {
            $p->load('laporan_kerja.tagihan', 'penjualan');
            $baris = $p->laporan_kerja->flatMap->tagihan;
            $barang = (float) $p->penjualan->sum('total_biaya');
            $tagihan = (float) $baris->sum('total_biaya') + $barang;
            $sebelum = null;
            $diskon = null;
            if (self::adaKolom() && $baris->every(fn ($t) => $t->total_sebelum_diskon !== null)) {
                $sebelum = (float) $baris->sum('total_sebelum_diskon') + $barang;
                $diskon = (float) $baris->sum('potongan_diskon');
            }

            $baru = ['total_sebelum_diskon' => $sebelum, 'total_diskon' => $diskon, 'total_tagihan' => $tagihan];
            $lama = ['total_sebelum_diskon' => self::angka($p->total_sebelum_diskon), 'total_diskon' => self::angka($p->total_diskon), 'total_tagihan' => self::angka($p->total_tagihan)];
            if ($lama === $baru && $p->total_dibekukan_at) {
                return;
            }
            $p->forceFill($baru + ['total_dibekukan_at' => now()])->saveQuietly();

            if ($sebab !== 'dibuat' && $lama['total_tagihan'] !== null) {
                Audit::catat('penagihan.total_berubah', $p, null, 'Total invoice ' . $p->nomorInvoice() . ' berubah (' . $sebab . ')', $lama, $baru);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal membekukan total penagihan ' . $p->id . ': ' . $e->getMessage());
        }
    }

    /** Bekukan ulang invoice tempat laporan ini berada (bila ada). */
    public static function bekukanLaporan($laporanId, string $sebab): void
    {
        if (! self::adaKolomPenagihan() || ! $laporanId) {
            return;
        }
        $pid = LaporanKerja::whereKey($laporanId)->value('penagihan_id');
        if ($pid && ($p = Penagihan::find($pid))) {
            self::bekukan($p, $sebab);
        }
    }

    private static function angka($v): ?float
    {
        return $v === null ? null : (float) $v;
    }
}

<?php

namespace App\Services\Performa;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Nama, kategori, dan satuan barang Gudang untuk membaca isi laporan lama (docs/RANCANGAN-PERFORMA.md §2).
 *
 * Disimpan terus di cache: barang yang sudah diarsip tidak ada di GET /api/get-barang, jadi diambil satu per satu
 * lewat GET /api/get-barang/{id} (sedikit per halaman; Gudang membatasi 60 request/menit). Hanya membaca.
 */
class BarangPerforma
{
    private const KUNCI = 'performa:barang';

    private const SEGAR_DETIK = 600;

    /** Barang arsip yang diambil satu per satu dalam satu halaman. */
    private const PER_HALAMAN = 15;

    /** Bukan kabel walau namanya memuat "kabel" / kategorinya Kabel. */
    private const BUKAN_KABEL = '/\bties?\b|patch\s*cord|patchcore|klem|clamp|hanger|joint|closure|roset|adaptor|adapter|htb|tester|tang\b/i';

    /** Jenis kasus dari barang yang dipakai: kunci => [label, pola nama]. */
    public const KASUS = [
        'kabel' => 'Tarik kabel',
        'htb' => 'HTB / media converter',
        'router' => 'Router / modem',
        'adaptor' => 'Adaptor',
        'odp' => 'ODP / splitter / roset',
        'sambung' => 'Sambung fiber (sleeve / pigtail)',
        'patchcord' => 'Patchcord',
        'tanpa' => 'Tanpa barang (cek / setting)',
    ];

    /**
     * @param  array<int|string>  $perlu  id barang yang dipakai laporan
     * @return array{barang: array<int, array{nama: string, kategori: ?string, satuan: ?string}>, belum: int}
     *   belum = barang yang namanya belum terbaca (dicoba lagi saat halaman dibuka berikutnya)
     */
    public static function daftar(array $perlu): array
    {
        $simpan = Cache::get(self::KUNCI);
        $simpan = is_array($simpan) ? $simpan : ['pada' => 0, 'barang' => [], 'hilang' => []];
        $ubah = false;
        if (time() - $simpan['pada'] >= self::SEGAR_DETIK) {
            $data = self::ambil('/api/get-barang');
            if ($data !== null) {
                foreach ($data as $b) {
                    self::masukkan($simpan['barang'], $b);
                }
                $simpan['pada'] = time();
                $ubah = true;
            }
        }
        $belum = [];
        foreach (array_unique(array_map('intval', $perlu)) as $id) {
            if ($id > 0 && ! isset($simpan['barang'][$id]) && ($simpan['hilang'][$id] ?? 0) < time()) {
                $belum[] = $id;
            }
        }
        if ($simpan['pada'] > 0) { // Gudang pernah terbaca: sisanya barang arsip
            foreach (array_slice($belum, 0, self::PER_HALAMAN) as $id) {
                $status = null;
                $b = self::ambil('/api/get-barang/' . $id, $status);
                if ($b !== null && self::masukkan($simpan['barang'], $b)) {
                    $ubah = true;
                } elseif ($status === 404) {
                    $simpan['hilang'][$id] = time() + 86400;
                    $ubah = true;
                } else {
                    break; // Gudang bermasalah / jatah habis: lanjut di halaman berikutnya
                }
            }
        }
        if ($ubah) {
            Cache::forever(self::KUNCI, $simpan);
        }

        return ['barang' => $simpan['barang'], 'belum' => count(array_filter($belum, fn ($id) => ! isset($simpan['barang'][$id]) && ! isset($simpan['hilang'][$id])))];
    }

    /** Kabel bersatuan meter: 'fo' / 'utp', atau null bila bukan kabel. */
    public static function kabel(array $b): ?string
    {
        $satuan = mb_strtolower(trim((string) $b['satuan']));
        if (preg_match(self::BUKAN_KABEL, $b['nama'])) {
            return null;
        }
        $bernama = (bool) preg_match('/kabel|cable|drop\s*core|\b\d+\s*(c|core)\b|\butp\b|\bftp\b/i', $b['nama']);
        $meter = in_array($satuan, ['m', 'meter', 'mtr'], true);
        // barang tanpa kategori: dikenali dari namanya (semua kabel di Gudang dicatat dalam meter)
        if (! ($meter || (blank($b['kategori']) && $bernama))) {
            return null;
        }

        return preg_match('/\butp\b|\bftp\b|\blan\b/i', $b['nama']) ? 'utp' : 'fo';
    }

    /** Kasus sebuah barang selain kabel, atau null. */
    public static function kasus(array $b): ?string
    {
        $nama = $b['nama'];
        $kategori = mb_strtolower((string) $b['kategori']);

        return match (true) {
            str_contains($kategori, 'adaptor') || (bool) preg_match('/adaptor|adapter/i', $nama) => 'adaptor',
            str_contains($kategori, 'htb') || (bool) preg_match('/\bhtb\b/i', $nama) => 'htb',
            (bool) preg_match('/router|modem/', $kategori) || (bool) preg_match('/\brouter\b|\bmodem\b|\bont\b|\bonu\b/i', $nama) => 'router',
            (bool) preg_match('/split|\bodp\b|roset|\bbox\b/i', $nama) => 'odp',
            (bool) preg_match('/sle+v|protect|pigtail/i', $nama) => 'sambung',
            (bool) preg_match('/patch/i', $nama) => 'patchcord',
            default => null,
        };
    }

    private static function masukkan(array &$daftar, $b): bool
    {
        if (! is_array($b) || empty($b['id']) || ! isset($b['nama_barang'])) {
            return false;
        }
        $daftar[(int) $b['id']] = ['nama' => (string) $b['nama_barang'], 'kategori' => $b['kategori']['nama_kategori'] ?? null, 'satuan' => $b['kategori']['satuan'] ?? null];

        return true;
    }

    private static function ambil(string $alamat, ?int &$status = null): ?array
    {
        try {
            $res = \ApiResponse::get($alamat);
            $status = $res->status();
            $data = $res->successful() ? $res->json() : null;

            return is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            Log::info('Barang untuk performa teknisi gagal dibaca: ' . $e->getMessage());

            return null;
        }
    }
}

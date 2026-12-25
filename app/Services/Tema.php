<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tema tampilan per pengguna (warna, terang/gelap, gaya kartu, sidebar gelap, navbar, lebar isi). Lihat docs/DOKUMENTASI.md §5d.
 *
 * - Saklar `tema_pengguna` (Pengaturan Umum → Tampilan), bawaan mati = tampilan lama untuk semua orang.
 * - Disimpan di server, jadi ikut di semua perangkat. Pengguna tanpa pilihan tidak memuat CSS tambahan sama sekali.
 * - Atribut & warna ditulis server di <html>, sehingga halaman tidak berkedip saat dibuka.
 */
class Tema
{
    public const SAKLAR = 'tema_pengguna';

    /** Saklar tampilan baru (public/css/tampilan-baru.css): berlaku untuk semua pengguna, terpisah dari pilihan tema. */
    public const SAKLAR_GAYA = 'tampilan_baru';

    public const BAWAAN = ['tema' => 'terang', 'warna' => '#696cff', 'kulit' => 'bawaan', 'sisi' => 'terang', 'bar' => 'lengket', 'isi' => 'ringkas'];

    public const PILIHAN = [
        'tema' => ['terang' => 'Terang', 'gelap' => 'Gelap', 'sistem' => 'Ikut perangkat'],
        'kulit' => ['bawaan' => 'Bawaan', 'garis' => 'Bergaris'],
        'sisi' => ['terang' => 'Ikut tema', 'gelap' => 'Gelap'],
        'bar' => ['lengket' => 'Menempel', 'statis' => 'Ikut bergulir', 'sembunyi' => 'Tersembunyi'], // perlu tampilan baru
        'isi' => ['ringkas' => 'Ringkas', 'lebar' => 'Lebar'],
    ];

    public const WARNA = ['#696cff' => 'Ungu (bawaan)', '#0d9394' => 'Hijau toska', '#ffab1d' => 'Kuning', '#eb3d63' => 'Merah muda', '#2092ec' => 'Biru'];

    /** Kontras minimal tulisan putih di atas tombol; warna yang lebih muda digelapkan otomatis. */
    private const KONTRAS_TOMBOL = 3.0;

    public static function aktif(): bool
    {
        return self::nyala(self::SAKLAR);
    }

    public static function gayaBaru(): bool
    {
        return self::nyala(self::SAKLAR_GAYA);
    }

    private static function nyala(string $saklar): bool
    {
        try {
            return (string) PengaturanTagihan::get($saklar) === '1';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Pilihan pengguna yang sedang login, dilengkapi nilai bawaan. */
    public static function milik(?int $userId = null): array
    {
        $userId ??= (int) session('user_id');
        $kunci = 'tema:' . $userId;
        $memo = request()->attributes;
        if (! $memo->has($kunci)) {
            try {
                $isi = $userId ? json_decode((string) DB::table('tema_pengguna')->where('user_id', $userId)->value('isi'), true) : null;
            } catch (\Throwable $e) {
                Log::info('Tema pengguna dilewati: ' . $e->getMessage()); // tabel belum ada
                $isi = null;
            }
            $memo->set($kunci, self::rapikan((array) $isi));
        }

        return $memo->get($kunci);
    }

    public static function simpan(int $userId, array $isi): array
    {
        $isi = self::rapikan($isi);
        if ($isi === self::BAWAAN) {
            DB::table('tema_pengguna')->where('user_id', $userId)->delete();
        } else {
            DB::table('tema_pengguna')->updateOrInsert(['user_id' => $userId], ['isi' => json_encode($isi), 'updated_at' => now()]);
        }
        request()->attributes->set('tema:' . $userId, $isi);

        return $isi;
    }

    /** Hanya nilai yang dikenal yang lolos, jadi aman ditulis ke atribut HTML. */
    private static function rapikan(array $isi): array
    {
        $hasil = self::BAWAAN;
        foreach (self::PILIHAN as $k => $boleh) {
            if (is_string($isi[$k] ?? null) && isset($boleh[$isi[$k]])) {
                $hasil[$k] = $isi[$k];
            }
        }
        if (is_string($isi['warna'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $isi['warna'])) {
            $hasil['warna'] = strtolower($isi['warna']);
        }

        return $hasil;
    }

    /** Apakah halaman ini perlu CSS tema: saklar menyala dan pengguna memilih selain bawaan. */
    public static function dipakai(): bool
    {
        return self::aktif() && self::milik() !== self::BAWAAN;
    }

    /** Atribut untuk <html>, sudah siap cetak. Kosong bila tampilan baru dan tema tidak dipakai. */
    public static function html(): string
    {
        $teks = self::gayaBaru() ? ' data-gaya="baru"' : '';
        if (! self::dipakai()) {
            return $teks;
        }
        foreach (self::atribut(self::milik()) as $k => $v) {
            $teks .= ' ' . $k . '="' . e($v) . '"';
        }

        return $teks;
    }

    /** @return array<string, string> */
    public static function atribut(array $isi): array
    {
        $gaya = '';
        foreach (self::turunan($isi['warna']) as $nama => $rgb) {
            $gaya .= "--tm-{$nama}:" . (in_array($nama, ['ut', 'utg'], true) ? 'rgb(' . implode(',', $rgb) . ')' : implode(',', $rgb)) . ';';
        }

        return ['data-tema' => $isi['tema'], 'data-kulit' => $isi['kulit'], 'data-sisi' => $isi['sisi'], 'data-bar' => $isi['bar'], 'data-isi' => $isi['isi'], 'style' => $gaya];
    }

    /**
     * Warna turunan yang tetap terbaca apa pun pilihan pengguna.
     * u = tombol, ud = tombol disorot, ut = tulisan di latar terang, utg = tulisan di latar gelap.
     */
    public static function turunan(string $hex): array
    {
        $rgb = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        $putih = [255, 255, 255];
        $u = self::sampai($rgb, [0, 0, 0], $putih, self::KONTRAS_TOMBOL);

        return [
            'u' => $u,
            'ud' => self::campur($u, [0, 0, 0], .1),
            'ut' => self::sampai($u, [0, 0, 0], $putih, 4.0),
            'utg' => self::sampai($u, $putih, [43, 47, 66], 5.5),
        ];
    }

    /** Campur $rgb sedikit demi sedikit ke $tujuan sampai kontrasnya terhadap $latar cukup. */
    private static function sampai(array $rgb, array $tujuan, array $latar, float $min): array
    {
        for ($i = 0; $i <= 20; $i++) {
            $c = self::campur($rgb, $tujuan, $i * .05);
            if (self::kontras($c, $latar) >= $min) {
                return $c;
            }
        }

        return $tujuan;
    }

    private static function campur(array $a, array $b, float $k): array
    {
        return array_map(fn ($x, $y) => (int) round($x + ($y - $x) * $k), $a, $b);
    }

    /** Rasio kontras WCAG. */
    public static function kontras(array $a, array $b): float
    {
        $l = function (array $c) {
            [$r, $g, $b] = array_map(fn ($v) => ($v /= 255) <= .03928 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4, $c);

            return .2126 * $r + .7152 * $g + .0722 * $b;
        };
        [$x, $y] = [$l($a), $l($b)];

        return (max($x, $y) + .05) / (min($x, $y) + .05);
    }
}

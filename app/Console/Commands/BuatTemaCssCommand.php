<?php

namespace App\Console\Commands;

use App\Services\Tema;
use Illuminate\Console\Command;

/**
 * Membuat public/css/tema.css (tema pengguna, lihat App\Services\Tema dan docs/DOKUMENTASI.md §5d).
 * Jalankan ulang setelah mengubah salah satu SUMBER. Hasilnya di-commit, tidak perlu dijalankan di server.
 *
 * Cara kerja: semua deklarasi warna dari CSS sumber disalin dengan urutan yang sama, warnanya diganti variabel.
 * Warna ungu bawaan → warna pilihan pengguna; warna netral → pasangan terang/gelap yang dihitung otomatis.
 */
class BuatTemaCssCommand extends Command
{
    protected $signature = 'tema:css';

    protected $description = 'Buat ulang public/css/tema.css dari CSS Sneat dan CSS aplikasi';

    /** berkas => awalan selector. Awalan "html " dipakai untuk CSS yang dimuat setelah tema.css. */
    private const SUMBER = [
        'sneat/assets/vendor/css/core.css' => '',
        'sneat/assets/vendor/css/theme-default.css' => '',
        'sneat/assets/vendor/libs/select2/select2.css' => '',
        'css/app.css' => 'html ',
        'css/pesan.css' => 'html ',
    ];

    private const PROP = '/^(color|background(-color|-image)?|border(-(top|right|bottom|left|color|block|inline))*(-color)?|box-shadow|fill|stroke|outline(-color)?|text-decoration-color|--bs-[\w-]+)$/';

    /** Turunan ungu bawaan (105,108,255) => tingkat. */
    private const UTAMA = ['#696cff' => 'u', '#5f61e6' => 'ud', '#5a5dd9' => 'ud', '#595cd9' => 'ud', '#5456cc' => 'ud', '#4f51bf' => 'ud',
        '#e7e7ff' => .16, '#e1e2ff' => .18, '#e0e1ff' => .2, '#d1d4f1' => .18, '#c3c4ff' => .38, '#a5a7ff' => .55, '#f5f5ff' => .07, '#878aff' => .8];

    /** @var array<string, array{0: string, 1: string}> nama variabel => [terang, gelap] */
    private array $var = [];

    public function handle(): int
    {
        $css = '';
        foreach (self::SUMBER as $berkas => $awalan) {
            $isi = preg_replace(['#/\*.*?\*/#s', '/@charset[^;]+;/'], '', file_get_contents(public_path($berkas)));
            $css .= $this->blok($isi, $awalan);
        }
        $terang = $gelap = '';
        ksort($this->var);
        foreach ($this->var as $nama => [$t, $g]) {
            $terang .= "$nama:$t;";
            $gelap .= "$nama:$g;";
        }
        // warna bawaan: panel Tampilan memuat CSS ini sebelum <html> punya pilihan pengguna, tanpa ini semua warna utama hilang
        $tangan = 'html{' . Tema::atribut(Tema::BAWAAN)['style'] . "}\n" . file_get_contents(resource_path('css/tema-tambahan.css'));
        $tangan = str_replace(['/*TERANG*/', '/*GELAP*/'], [$terang, $gelap], preg_replace('#/\*(?!TERANG|GELAP).*?\*/#s', '', $tangan));
        $tangan = trim(preg_replace(['/\s+/', '/\s*([{};,])\s*/', '/:\s+/', '/;}/'], [' ', '$1', ':', '}'], $tangan));
        [$variabel, $khusus] = explode('@pisah;', $tangan);
        $hasil = "/* Dibuat oleh `php artisan tema:css`. Jangan diubah langsung: ubah resources/css/tema-tambahan.css. */\n" . $variabel . "\n" . $css . "\n" . $khusus . "\n";
        file_put_contents(public_path('css/tema.css'), $hasil);
        $this->info(sprintf('tema.css %d KB (gzip %d KB), %d warna', strlen($hasil) / 1024, strlen(gzencode($hasil)) / 1024, count($this->var)));

        return self::SUCCESS;
    }

    private function blok(string $css, string $awalan): string
    {
        $keluar = '';
        $i = 0;
        $n = strlen($css);
        while ($i < $n) {
            $buka = strpos($css, '{', $i);
            if ($buka === false) {
                break;
            }
            $kepala = trim(substr($css, $i, $buka - $i));
            $dalam = 1;
            for ($j = $buka + 1; $j < $n && $dalam; $j++) {
                $dalam += $css[$j] === '{' ? 1 : ($css[$j] === '}' ? -1 : 0);
            }
            $isi = substr($css, $buka + 1, $j - $buka - 2);
            $i = $j;
            if (str_starts_with($kepala, '@media') || str_starts_with($kepala, '@supports')) {
                $anak = str_contains($kepala, 'print') ? '' : $this->blok($isi, $awalan);
                $keluar .= $anak === '' ? '' : $kepala . '{' . $anak . '}';
            } elseif ($kepala[0] !== '@' && ! str_contains($kepala, '[dir=rtl]') && ! str_contains($kepala, 'dark-style')) {
                $keluar .= $this->aturan($kepala, $isi, $awalan);
            }
        }

        return $keluar;
    }

    private function aturan(string $selektor, string $isi, string $awalan): string
    {
        $hasil = [];
        // titik koma di dalam url(data:...) bukan pemisah
        foreach (preg_split('/;(?![^(]*\))/', $isi) as $d) {
            [$prop, $nilai] = array_map('trim', explode(':', $d, 2) + ['', '']);
            if ($nilai === '' || ! preg_match(self::PROP, $prop) || str_contains($nilai, '--tm-')) {
                continue;
            }
            // deklarasi tanpa warna tidak perlu disalin
            if (! preg_match('/#[0-9a-f]{3,8}\b|rgba?\(|var\(|transparent|currentColor|inherit|none|unset|initial/i', $nilai) || preg_match('/font|size|line-height|gradient|gutter/', $prop)) {
                continue;
            }
            $hasil[] = $prop . ':' . $this->nilai($prop, $nilai);
        }
        if (! $hasil) {
            return '';
        }
        $selektor = preg_replace(['/\s+/', '/\s*([,>+~])\s*/'], [' ', '$1'], $selektor);
        if ($awalan !== '' && $selektor !== ':root') {
            $selektor = $awalan . preg_replace('/,(?![^(]*\))/', ',' . $awalan, $selektor);
        }

        return $selektor . '{' . implode(';', $hasil) . '}';
    }

    private function nilai(string $prop, string $nilai): string
    {
        $peran = match (true) {
            (bool) preg_match('/shadow/', $prop) => 's',
            (bool) preg_match('/^border|outline|border/', $prop) => 'g',
            (bool) preg_match('/^background|bg/', $prop) => 'l',
            default => 't',
        };
        if (str_starts_with($prop, '--bs-') && str_ends_with($prop, '-rgb')) {
            return $prop === '--bs-primary-rgb' ? 'var(--tm-u)' : $nilai;
        }

        return preg_replace_callback('/url\([^)]*\)|#[0-9a-f]{3,8}\b|rgba?\([\d\s.,%]+\)/i', function ($m) use ($peran) {
            return str_starts_with($m[0], 'url') ? $m[0] : $this->warna(strtolower($m[0]), $peran);
        }, preg_replace('/\s+/', ' ', $nilai));
    }

    private function warna(string $w, string $peran): string
    {
        [$r, $g, $b, $a] = $this->urai($w);
        $hex = sprintf('#%02x%02x%02x', $r, $g, $b);
        if (isset(self::UTAMA[$hex])) {
            $t = self::UTAMA[$hex];
            if (is_float($t)) {
                return "rgba(var(--tm-u),$t)";
            }
            if ($a < 1) {
                return "rgba(var(--tm-$t),$a)";
            }

            return $peran === 't' && $t === 'u' ? 'var(--tm-utama-teks)' : "rgb(var(--tm-$t))";
        }
        // ungu pucat lain = ungu bawaan dicampur putih: hitung kadarnya
        $kadar = (255 - $r) / 150;
        if ($a >= 1 && $b > 235 && $kadar > .06 && max([$r, $g, $b]) - min([$r, $g, $b]) > 14 && abs($r - $g) < 6) {
            return 'rgba(var(--tm-u),' . round($kadar, 2) . ')';
        }
        $gelap = $this->gelap([$r, $g, $b], $a, $peran);
        $asli = $a < 1 ? "rgba($r,$g,$b,$a)" : $hex;
        if ($gelap === null || $gelap === $asli) {
            return $asli;
        }
        $nama = '--' . $peran . substr($hex, 1) . ($a < 1 ? '-' . round($a * 1000) : '');
        $this->var[$nama] = [$asli, $gelap];

        return "var($nama)";
    }

    /** Padanan warna di mode gelap menurut perannya: t(eks), l(atar), g(aris), s(bayangan). null = tidak berubah. */
    private function gelap(array $rgb, float $a, string $peran): ?string
    {
        [$r, $g, $b] = $rgb;
        $terang = ($r * .299 + $g * .587 + $b * .114) / 255;
        $jenuh = max($rgb) - min($rgb);
        $netral = $jenuh < 60 && ! ($terang > .75 && $jenuh > 22);
        if ($peran === 's') {
            return $netral && $terang < .7 ? 'rgba(0,0,0,' . round(min(.6, $a * 1.6), 2) . ')' : ($terang > .95 && $a >= 1 ? '#2b2f42' : null);
        }
        if ($a < 1) { // lapisan tembus pandang: gelap di atas terang menjadi terang di atas gelap
            if ($peran === 'l' && $netral && $terang < .5 && $a >= .4) {
                return $terang < .2 && $a > .8 ? null : 'rgba(8,11,20,' . min(.7, $a + .1) . ')'; // penutup layar tetap gelap
            }
            if ($netral && $terang < .5) {
                return 'rgba(' . ($peran === 't' ? '214,221,236' : '170,182,214') . ',' . ($peran === 'g' ? round(min(1, $a * 1.3), 2) : $a) . ')';
            }

            return $peran === 'l' && $netral && $terang > .9 && $a > .85 ? 'rgba(43,47,66,.95)' : null;
        }
        if ($netral) {
            return match ($peran) {
                't' => $terang > .85 ? null : ($terang < .4 ? '#d9dfec' : ($terang < .52 ? '#b4bed0' : ($terang < .6 ? '#9da9be' : '#8b97ad'))),
                'l' => $terang > .985 ? '#2b2f42' : ($terang > .955 ? '#202434' : ($terang > .8 ? '#383d54' : null)),
                'g' => $terang > .985 ? '#2b2f42' : ($terang > .7 ? '#434960' : null),
            };
        }
        // warna status pucat (label, alert): jadi rona tipis di atas kartu gelap
        if ($terang > .78 && $peran !== 't') {
            $campur = fn ($c, $k) => (int) round($k * .8 + max(0, 255 - (255 - $c) * 4) * .2);

            return sprintf('#%02x%02x%02x', $campur($r, 43), $campur($g, 47), $campur($b, 66));
        }
        // tulisan berwarna status: dimudakan sampai terbaca di atas label gelap
        if ($peran === 't') {
            $c = $rgb;
            while (Tema::kontras($c, [64, 62, 78]) < 4.5) {
                $c = array_map(fn ($v) => min(255, (int) ceil($v + (255 - $v) * .08)), $c);
            }

            return sprintf('#%02x%02x%02x', ...$c);
        }

        return null;
    }

    /** @return array{0: int, 1: int, 2: int, 3: float} */
    private function urai(string $w): array
    {
        if ($w[0] === '#') {
            $h = substr($w, 1);
            $h = strlen($h) < 5 ? preg_replace('/(.)/', '$1$1', $h) : $h;

            return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2)), strlen($h) > 6 ? round(hexdec(substr($h, 6, 2)) / 255, 2) : 1.0];
        }
        preg_match_all('/[\d.]+/', $w, $m);

        return [(int) $m[0][0], (int) $m[0][1], (int) $m[0][2], (float) ($m[0][3] ?? 1)];
    }
}

<?php

namespace App\Services\Performa;

/**
 * Hitungan murni performa pengerjaan (tanpa DB). Lihat docs/RANCANGAN-PERFORMA.md §3.
 *
 * log(menit) = pengaruh pekerjaan (jenis, kabel, barang, ...) + pengaruh tiap orang × porsinya di tim, dengan
 * penyusutan (ridge): orang yang datanya sedikit ditarik ke rata-rata. Orang yang bergantian rekan bisa
 * dipisahkan pengaruhnya; yang selalu berpasangan tidak, dan itu terlihat dari keyakinan yang rendah.
 *
 * Baris masukan: ['menit' => float, 'fitur' => [nama => nilai], 'porsi' => [uid => 0..1, jumlah 1], 'bobot' => 0..1]
 */
class ModelPerforma
{
    /** Kekuatan penyusutan pengaruh orang dan pengaruh pekerjaan (diuji dengan backup production Des 2026). */
    public const SUSUT_ORANG = 8.0;
    public const SUSUT_FITUR = 2.0;

    /** Fitur yang muncul di kurang dari sekian laporan diabaikan. */
    private const FITUR_MIN = 3;

    /** Laporan minimal supaya hitungan ada artinya. */
    public const LAPORAN_MIN = 20;

    /** @param array<string, float> $w */
    private function __construct(private array $w, private array $v, private array $ix, public readonly float $ragam)
    {
    }

    public static function latih(array $baris): ?self
    {
        $baris = array_values($baris);
        $n = count($baris);
        if ($n < self::LAPORAN_MIN) {
            return null;
        }
        $hitung = [];
        foreach ($baris as $b) {
            foreach ($b['fitur'] as $k => $_) {
                $hitung[$k] = ($hitung[$k] ?? 0) + 1;
            }
        }
        $ix = ['1' => 0];
        $susut = [1e-6];
        foreach ($hitung as $k => $c) {
            if ($c >= self::FITUR_MIN) {
                $ix['f' . $k] = count($susut);
                $susut[] = self::SUSUT_FITUR;
            }
        }
        foreach ($baris as $b) {
            foreach ($b['porsi'] as $u => $_) {
                if (! isset($ix['o' . $u])) {
                    $ix['o' . $u] = count($susut);
                    $susut[] = self::SUSUT_ORANG;
                }
            }
        }

        $k = count($susut);
        $a = array_fill(0, $k, array_fill(0, $k, 0.0));
        $r = array_fill(0, $k, 0.0);
        $data = [];
        foreach ($baris as $b) {
            $x = self::vektor($b, $ix);
            $y = log($b['menit']);
            $data[] = [$x, $y, $b['bobot']];
            foreach ($x as $i => $vi) {
                $t = $vi * $b['bobot'];
                $r[$i] += $t * $y;
                foreach ($x as $j => $vj) {
                    $a[$i][$j] += $t * $vj;
                }
            }
        }
        foreach ($susut as $i => $s) {
            $a[$i][$i] += $s;
        }
        $t = self::akarBalik($a); // balikan A = T'T
        if ($t === null) {
            return null;
        }
        $w = array_fill(0, $k, 0.0);
        $diag = array_fill(0, $k, 0.0);
        foreach ($t as $br) {
            $z = self::kali($br, $r);
            foreach ($br as $j => $tj) {
                $w[$j] += $tj * $z;
                $diag[$j] += $tj * $tj;
            }
        }
        $bebas = (float) $k; // derajat bebas yang benar-benar terpakai setelah penyusutan
        foreach ($susut as $i => $s) {
            $bebas -= $s * $diag[$i];
        }
        $v = []; // ragam bersama, cukup untuk antarorang
        $io = array_values(array_filter($ix, fn ($i, $nama) => ((string) $nama)[0] === 'o', ARRAY_FILTER_USE_BOTH));
        foreach ($io as $i) {
            foreach ($io as $j) {
                $v[$i][$j] = 0.0;
                for ($b = max($i, $j); $b < $k; $b++) {
                    $v[$i][$j] += $t[$b][$i] * $t[$b][$j];
                }
            }
        }
        $sisa = 0.0;
        foreach ($data as [$x, $y, $bobot]) {
            $sisa += $bobot * ($y - self::kali($x, $w)) ** 2;
        }

        return new self($w, $v, $ix, max(1e-4, $sisa / max(1.0, $n - $bebas)));
    }

    /** @return int[] id orang yang punya pengaruh di model */
    public function orang(): array
    {
        return array_values(array_map(fn ($k) => (int) substr($k, 1), array_filter(array_map('strval', array_keys($this->ix)), fn ($k) => $k[0] === 'o')));
    }

    /** Perkiraan menit normal untuk pekerjaan ini bila dikerjakan orang rata-rata dari $acuan. */
    public function menitNormal(array $baris, array $acuan): float
    {
        $x = self::vektor(['porsi' => []] + $baris, $this->ix);

        return exp(self::kali($x, $this->w) + $this->rata($acuan));
    }

    /**
     * Selisih kecepatan orang A terhadap rata-rata $acuan (daftar uid; satu uid = dibandingkan langsung).
     *
     * @return array{rasio: float, yakin: float}|null rasio waktu (0,8 = butuh 80% waktu) dan keyakinan arah 0,5..1
     */
    public function banding(int $a, array $acuan): ?array
    {
        $ia = $this->ix['o' . $a] ?? null;
        $ib = array_values(array_filter(array_map(fn ($u) => $this->ix['o' . $u] ?? null, $acuan), fn ($i) => $i !== null));
        if ($ia === null || ! $ib) {
            return null;
        }
        $c = [$ia => 1.0];
        foreach ($ib as $i) {
            $c[$i] = ($c[$i] ?? 0.0) - 1 / count($ib);
        }
        $d = $ragam = 0.0;
        foreach ($c as $i => $ci) {
            $d += $ci * $this->w[$i];
            foreach ($c as $j => $cj) {
                $ragam += $ci * $cj * $this->v[$i][$j];
            }
        }
        $sd = sqrt(max(0.0, $ragam * $this->ragam));

        return ['rasio' => exp($d), 'yakin' => $sd > 1e-9 ? self::normal(abs($d) / $sd) : 0.5];
    }

    /**
     * Uji akurasi: kesimpulan "A lebih cepat dari B" dari satu bagian data dicocokkan dengan bagian yang tidak dilihat.
     *
     * Beberapa batas keyakinan diuji sekaligus.
     *
     * @param  float[]  $batas
     * @return array{acak: array<int, array{uji: int, cocok: int}>, waktu: array<int, array{uji: int, cocok: int}>} kunci = urutan $batas
     *   acak = belah dua acak $ulang kali; waktu = separuh lama menebak separuh terbaru
     */
    public static function ujiAkurasi(array $baris, array $orang, array $batas, int $ulang = 12): array
    {
        $nol = array_fill(0, count($batas), ['uji' => 0, 'cocok' => 0]);
        $hasil = ['acak' => $nol, 'waktu' => $nol];
        $baris = array_values($baris);
        $tengah = intdiv(count($baris), 2);
        if ($tengah < self::LAPORAN_MIN) {
            return $hasil;
        }
        $urut = $baris;
        usort($urut, fn ($a, $b) => [$a['tanggal'] ?? '', $a['id'] ?? 0] <=> [$b['tanggal'] ?? '', $b['id'] ?? 0]);
        self::cocokkan(array_slice($urut, 0, $tengah), array_slice($urut, $tengah), $orang, $batas, $hasil['waktu']);
        mt_srand(20261228); // hasil uji sama setiap kali halaman dihitung ulang
        for ($u = 0; $u < $ulang; $u++) {
            for ($i = count($baris) - 1; $i > 0; $i--) {
                $j = mt_rand(0, $i);
                [$baris[$i], $baris[$j]] = [$baris[$j], $baris[$i]];
            }
            self::cocokkan(array_slice($baris, 0, $tengah), array_slice($baris, $tengah), $orang, $batas, $hasil['acak']);
        }
        mt_srand();

        return $hasil;
    }

    private static function cocokkan(array $a, array $b, array $orang, array $batas, array &$hasil): void
    {
        $ma = self::latih($a);
        $mb = self::latih($b);
        if (! $ma || ! $mb) {
            return;
        }
        foreach ($orang as $i => $x) {
            foreach (array_slice($orang, $i + 1) as $y) {
                $p = $ma->banding($x, [$y]);
                $q = $mb->banding($x, [$y]);
                foreach ($p && $q ? $batas : [] as $n => $yakin) {
                    if ($p['yakin'] >= $yakin) {
                        $hasil[$n]['uji']++;
                        $hasil[$n]['cocok'] += ($p['rasio'] - 1) * ($q['rasio'] - 1) > 0 ? 1 : 0;
                    }
                }
            }
        }
    }

    private function rata(array $acuan): float
    {
        $nilai = [];
        foreach ($acuan as $u) {
            if (isset($this->ix['o' . $u])) {
                $nilai[] = $this->w[$this->ix['o' . $u]];
            }
        }

        return $nilai ? array_sum($nilai) / count($nilai) : 0.0;
    }

    /** @return array<int, float> posisi => nilai */
    private static function vektor(array $b, array $ix): array
    {
        $x = [0 => 1.0];
        foreach ($b['fitur'] as $k => $v) {
            if (isset($ix['f' . $k]) && $v != 0) {
                $x[$ix['f' . $k]] = (float) $v;
            }
        }
        foreach ($b['porsi'] as $u => $p) {
            if (isset($ix['o' . $u])) {
                $x[$ix['o' . $u]] = (float) $p;
            }
        }

        return $x;
    }

    private static function kali(array $x, array $w): float
    {
        $s = 0.0;
        foreach ($x as $i => $v) {
            $s += $v * $w[$i];
        }

        return $s;
    }

    /** Peluang normal baku kumulatif (Abramowitz & Stegun 26.2.17). */
    private static function normal(float $z): float
    {
        $t = 1 / (1 + 0.2316419 * $z);
        $p = exp(-$z * $z / 2) / sqrt(2 * M_PI) * $t
            * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937 + $t * (-1.821255978 + $t * 1.330274429))));

        return 1 - $p;
    }

    /** Balikan akar Cholesky: matriks segitiga bawah T dengan balikan(A) = T'T. Null = tidak bisa dibalik. */
    private static function akarBalik(array $a): ?array
    {
        $n = count($a);
        $l = [];
        for ($i = 0; $i < $n; $i++) {
            $li = [];
            for ($j = 0; $j <= $i; $j++) {
                $s = $a[$i][$j];
                $lj = $j === $i ? $li : $l[$j];
                for ($c = 0; $c < $j; $c++) {
                    $s -= $li[$c] * $lj[$c];
                }
                if ($j === $i) {
                    if ($s <= 1e-12) {
                        return null;
                    }
                    $li[$j] = sqrt($s);
                } else {
                    $li[$j] = $s / $lj[$j];
                }
            }
            $l[$i] = $li;
        }
        $t = [];
        for ($i = 0; $i < $n; $i++) {
            $ti = array_fill(0, $i + 1, 0.0);
            foreach ($l[$i] as $c => $lic) {
                if ($c < $i && $lic != 0.0) {
                    foreach ($t[$c] as $j => $v) {
                        $ti[$j] -= $lic * $v;
                    }
                }
            }
            $ti[$i] = 1.0;
            foreach ($ti as $j => $v) {
                $ti[$j] = $v / $l[$i][$i];
            }
            $t[$i] = $ti;
        }

        return $t;
    }
}

<?php

namespace App\Services\Performa;

use App\Models\LaporanKerja;
use App\Models\Pengaturan;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderCatatan;
use App\Services\Audit;
use App\Services\KehadiranLaporan;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Performa pengerjaan teknisi: siapa menyelesaikan pekerjaan serupa lebih cepat, termasuk dari kerja tim.
 * Rancangan & hasil uji: docs/RANCANGAN-PERFORMA.md.
 *
 * - Hanya untuk analisis pemegang izin performa.lihat. Tidak masuk KPI, gaji, notifikasi, atau portal teknisi.
 * - Hanya membaca laporan berstatus selesai; tidak ada tabel sendiri (pengaturan di tabel `pengaturan`).
 * - Hitungannya di ModelPerforma, nama & satuan barang di BarangPerforma.
 */
class PerformaTeknisi
{
    public const IZIN = 'performa.lihat';

    public const DEFAULTS = [
        'performa_kabel_min_meter' => '15', // kabel sepanjang ini ke atas = tarik kabel
        'performa_min_laporan' => '8',      // di bawah ini tertulis "data belum cukup"
        'performa_yakin_persen' => '80',    // di bawah ini tertulis "belum bisa dibedakan"
        'performa_akun_bersama' => '',      // id user dipisah koma; kosong = akun bernama "Magang"
    ];

    public const PERIODE = [3 => '3 bulan', 6 => '6 bulan', 12 => '12 bulan', 24 => '24 bulan', 0 => 'Semua data'];

    public const KELOMPOK = ['sendiri' => 'Sendiri', 'mitra' => 'Mitra', 'semua' => 'Gabungan'];

    public const JENIS = ['perbaikan' => 'Perbaikan', 'pemasangan' => 'Pemasangan', 'migrasi' => 'Migrasi', 'pemutusan' => 'Pemutusan', 'project' => 'Project', 'mitra' => 'Mitra (jenis belum diisi)'];

    /** Kelas panjang kabel: kunci => [label, dari, sampai (tidak termasuk)]. */
    public const KABEL = ['pendek' => ['di bawah 100 m', 0, 100], 'sedang' => ['100 – 299 m', 100, 300], 'panjang' => ['300 m ke atas', 300, PHP_INT_MAX]];

    /** Durasi di luar rentang ini dianggap salah isi (menit). */
    private const MENIT_MIN = 3;
    private const MENIT_MAKS = 720;

    /** Kabel sepanjang ini biasanya proyek yang dilanjutkan beberapa hari; hanya dihitung di filter Project. */
    private const PROYEK_METER = 1000;

    /** Mulai ditekan sejauh ini dari lokasi (meter) = waktu perjalanan ikut terhitung. */
    private const JAUH_METER = 500;

    /** Kesimpulan hanya ditampilkan bila uji akurasinya minimal sekian, dari pengujian minimal sekian. */
    public const AKURASI_TARGET = 0.8;
    public const UJI_MIN = 10;

    /** Bobot laporan: jam dari tombol WO lebih dipercaya daripada jam yang diketik. */
    private const BOBOT_WO = 1.0;
    private const BOBOT_KETIK = 0.8;
    private const BOBOT_JAUH = 0.5;

    /** Kata di keterangan yang menandai isi pekerjaan. */
    private const KATA = ['cek|periksa', 'sambung|splic|splais', 'krimp', 'ganti', 'pasang', 'tarik|penarikan', 'restart', 'server|jembatan', 'hujan|jeda|istirahat',
        'putus', 'setting|konfig', 'rapi', 'router', 'odp', 'pindah', 'tiang', 'ambil', 'bantu|lanjut'];

    /* ===== Pengaturan ===== */

    public static function pengaturan(): array
    {
        try {
            $ada = Pengaturan::whereIn('kunci', array_keys(self::DEFAULTS))->pluck('nilai', 'kunci')->all();
        } catch (\Throwable $e) {
            $ada = [];
        }

        return array_merge(self::DEFAULTS, array_filter($ada, fn ($v) => $v !== null));
    }

    public static function simpanPengaturan(array $data, $userId): void
    {
        $lama = self::pengaturan();
        $baru = array_map('strval', array_intersect_key($data, self::DEFAULTS));
        foreach ($baru as $k => $v) {
            Pengaturan::updateOrCreate(['kunci' => $k], ['nilai' => $v, 'diubah_oleh' => $userId]);
        }
        Audit::catat('performa.pengaturan', 'Pengaturan', null, 'Pengaturan performa teknisi diubah', array_intersect_key($lama, $baru), $baru);
    }

    /** @return int[] akun yang dipakai bergantian: tetap dihitung sebagai rekan, tidak dinilai sebagai orang. */
    public static function akunBersama(): array
    {
        $isi = trim((string) self::pengaturan()['performa_akun_bersama']);
        if ($isi !== '') {
            return array_values(array_filter(array_map('intval', explode(',', $isi))));
        }

        return User::where('name', 'Magang')->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    /** Filter dari query string, nilai asing diganti bawaan. */
    public static function filter(array $q): array
    {
        $pilih = fn (string $k, array $boleh, $bawaan) => is_scalar($q[$k] ?? null) && array_key_exists($q[$k], $boleh) ? $q[$k] : $bawaan;

        return [
            'periode' => (int) $pilih('periode', self::PERIODE, 6),
            'kelompok' => (string) $pilih('kelompok', self::KELOMPOK, 'sendiri'),
            'jenis' => (string) $pilih('jenis', self::JENIS, ''),
            'kasus' => (string) $pilih('kasus', BarangPerforma::KASUS, ''),
            'kabel' => (string) $pilih('kabel', self::KABEL, ''),
        ];
    }

    /* ===== Hasil ===== */

    /**
     * Hasil lengkap satu filter (disimpan sampai laporan / pengaturan berubah). $sampai = akhir bulan untuk rekap (RekapTim).
     *
     * @return array{jumlah: int, lewat: array, orang: array, jenis: array, kabel: array, akurasi: array, baris: array, belum_barang: int, siap: bool}
     */
    public static function hasil(array $filter, ?string $sampai = null): array
    {
        $dari = match (true) {
            ! $filter['periode'] => null,
            $sampai !== null => Carbon::parse($sampai)->startOfMonth()->subMonths($filter['periode'] - 1)->toDateString(), // N bulan penuh
            default => now()->startOfDay()->subMonths($filter['periode'])->toDateString(),
        };
        $atur = self::pengaturan();
        $barang = BarangPerforma::daftar(self::idBarang($dari, $sampai));
        $bersama = self::akunBersama();
        $kunci = 'performa:hasil:' . md5(json_encode([1, $filter, $dari, $sampai, $atur, $bersama, self::versi(), md5(serialize($barang['barang']))]));

        return Cache::remember($kunci, now()->addHours(6), fn () => self::hitung($filter, $dari, $atur, $barang['barang'], $bersama, $sampai)) + ['belum_barang' => $barang['belum']];
    }

    private static function hitung(array $filter, ?string $dari, array $atur, array $barang, array $bersama, ?string $sampai = null): array
    {
        [$semua, $lewat] = self::baca($dari, $barang, max(1.0, (float) $atur['performa_kabel_min_meter']), $sampai);
        $proyek = $filter['jenis'] === 'project';
        $baris = array_values(array_filter($semua, function ($b) use ($filter, $proyek, &$lewat) {
            $cocok = ($filter['kelompok'] === 'semua' || $b['mitra'] === ($filter['kelompok'] === 'mitra'))
                && ($filter['jenis'] === '' || $b['jenis'] === $filter['jenis'])
                && ($filter['kasus'] === '' || in_array($filter['kasus'], $b['kasus'], true))
                && ($filter['kabel'] === '' || ($b['tarik'] && $b['meter'] >= self::KABEL[$filter['kabel']][1] && $b['meter'] < self::KABEL[$filter['kabel']][2]));
            if ($cocok && $b['proyek'] && ! $proyek) {
                $lewat['proyek']++;

                return false;
            }

            return $cocok;
        }));

        $minimal = max(1, (int) $atur['performa_min_laporan']);
        $yakin = min(0.99, max(0.5, (float) $atur['performa_yakin_persen'] / 100));
        $orang = self::orang($baris, $bersama, $minimal);
        $dinilai = array_keys(array_filter($orang, fn ($o) => $o['dinilai']));
        $acuan = array_keys(array_filter($orang, fn ($o) => $o['dinilai'] && $o['aktif'])) ?: $dinilai;
        $model = ModelPerforma::latih($baris);
        $akurasi = self::akurasi($baris, $dinilai, $yakin);
        $batas = $akurasi['batas'];

        foreach ($orang as $u => &$o) {
            $b = $model && $o['dinilai'] && count($acuan) > 1 ? $model->banding($u, $acuan) : null;
            $o += ['rasio' => $b['rasio'] ?? null, 'yakin' => $b['yakin'] ?? null, 'hasil' => self::kesimpulan($b, $batas), 'banding' => []];
            foreach ($b ? $dinilai : [] as $lain) {
                if ($lain !== $u && ($p = $model->banding($u, [$lain]))) {
                    $o['banding'][$lain] = $p + ['hasil' => self::kesimpulan($p, $batas)];
                }
            }
        }
        unset($o);
        uasort($orang, fn ($a, $b) => [$a['rasio'] === null, $a['rasio'], -$a['laporan']] <=> [$b['rasio'] === null, $b['rasio'], -$b['laporan']]);
        $ringkas = [];
        foreach ($baris as &$b) {
            $b['normal'] = $model?->menitNormal($b, $acuan);
            $ringkas[] = array_diff_key($b, ['fitur' => 1, 'bobot' => 1]); // yang disimpan di cache
        }
        unset($b);

        return [
            'siap' => $model !== null && count($acuan) > 1,
            'jumlah' => count($baris),
            'lewat' => $lewat,
            'orang' => $orang,
            'jenis' => self::perJenis($baris),
            'kabel' => self::perKabel($baris),
            'akurasi' => $akurasi,
            'baris' => $ringkas,
        ];
    }

    /**
     * Uji akurasi, lalu pilih batas keyakinan terendah (mulai dari pengaturan) yang lolos AKURASI_TARGET.
     * Tidak ada yang lolos = batas null: angka tetap tampil, tetapi tidak ada kesimpulan cepat / lambat.
     *
     * @return array{batas: ?float, uji: int, cocok: int, waktu: array{uji: int, cocok: int}}
     */
    private static function akurasi(array $baris, array $dinilai, float $yakin): array
    {
        $pilihan = array_values(array_unique(array_merge([$yakin], array_filter([0.85, 0.9, 0.95, 0.99], fn ($y) => $y > $yakin))));
        $uji = ModelPerforma::ujiAkurasi($baris, $dinilai, $pilihan);
        foreach ($pilihan as $i => $y) {
            $a = $uji['acak'][$i];
            if ($a['uji'] >= self::UJI_MIN && $a['cocok'] / $a['uji'] >= self::AKURASI_TARGET) {
                return ['batas' => $y, 'waktu' => $uji['waktu'][$i]] + $a;
            }
        }

        return ['batas' => null, 'waktu' => $uji['waktu'][0]] + $uji['acak'][0];
    }

    private static function kesimpulan(?array $b, ?float $yakin): string
    {
        return match (true) {
            $b === null => 'kurang',
            $yakin === null || $b['yakin'] < $yakin => 'setara',
            default => $b['rasio'] < 1 ? 'cepat' : 'lambat',
        };
    }

    /** Pekerjaan paling mirip yang dikerjakan orang lain, terdekat dulu. */
    public static function kembar(array $b, array $semua, int $kecuali, int $jumlah = 5): array
    {
        $nilai = [];
        foreach ($semua as $i => $s) {
            if ($s['id'] === $b['id'] || $s['jenis'] !== $b['jenis'] || $s['tarik'] !== $b['tarik'] || isset($s['porsi'][$kecuali])) {
                continue;
            }
            $n = 2.0 * self::mirip($b['kasus'], $s['kasus']) + 2.0 * self::mirip($b['kata'], $s['kata']);
            $n += array_intersect($b['pelanggan'], $s['pelanggan']) ? 3 : 0;
            $n += $b['desa'] !== '' && $b['desa'] === $s['desa'] ? 1 : 0;
            $n -= $b['tarik'] ? 2 * abs(log($b['meter'] / $s['meter'])) : 0;
            $n -= abs($b['tim'] - $s['tim']) + ($b['malam'] !== $s['malam'] ? 0.3 : 0);
            $nilai[$i] = $n;
        }
        arsort($nilai);

        return array_map(fn ($i) => $semua[$i], array_slice(array_keys($nilai), 0, $jumlah));
    }

    /** Kemiripan dua daftar, 0..1 (irisan dibagi gabungan). */
    private static function mirip(array $a, array $b): float
    {
        $gabung = count(array_unique(array_merge($a, $b)));

        return $gabung ? count(array_intersect($a, $b)) / $gabung : 1.0;
    }

    /* ===== Membaca laporan ===== */

    private static function versi(): string
    {
        $l = LaporanKerja::where('status', 'selesai')->selectRaw('COUNT(*) n, MAX(updated_at) u, SUM(id) s')->first();
        $bagian = [$l->n, $l->u, $l->s];
        foreach ([\App\Models\LaporanKehadiran::class, \App\Models\LaporanJeda::class, WorkOrder::class, WorkOrderCatatan::class, User::class] as $m) {
            try {
                $bagian[] = $m === User::class ? User::selectRaw("SUM(CRC32(CONCAT(id, name, COALESCE(status, '')))) v")->value('v') // updated_at berubah tiap sinkron
                    : $m::when($m === WorkOrder::class, fn ($q) => $q->whereNotNull('laporan_kerja_id'))->selectRaw("CONCAT_WS('/', MAX(updated_at), COUNT(*)) v")->value('v');
            } catch (\Throwable $e) {
                $bagian[] = '-'; // tabel belum ada
            }
        }

        return implode('|', $bagian);
    }

    private static function laporan(?string $dari, ?string $sampai)
    {
        return LaporanKerja::where('status', 'selesai')->when($dari, fn ($q) => $q->where('tanggal_kegiatan', '>=', $dari))
            ->when($sampai, fn ($q) => $q->where('tanggal_kegiatan', '<=', $sampai));
    }

    private static function relasi(): array
    {
        return array_merge(['teknisi'], KehadiranLaporan::tersedia() ? ['kehadiran'] : [], \App\Services\JedaLaporan::tersedia() ? ['jeda'] : []);
    }

    private static function jenis(LaporanKerja $l): string
    {
        $jenis = (string) $l->jenis_kegiatan;
        if ($jenis === 'mitra') {
            $jenis = (string) ($l->jenis_pekerjaan_mitra ?: 'mitra');
        }

        return isset(self::JENIS[$jenis]) ? $jenis : 'project';
    }

    /**
     * Semua pekerjaan selesai dalam rentang tanggal (tanpa penyaringan untuk hitungan kecepatan).
     *
     * @return array{tim: array, orang: array<int, array{laporan: int, menit: float, meter: float}>, jenis: array, belum_barang: int}
     */
    public static function kegiatan(string $dari, string $sampai): array
    {
        $ambang = max(1.0, (float) self::pengaturan()['performa_kabel_min_meter']);
        $barang = BarangPerforma::daftar(self::idBarang($dari, $sampai));
        $kosong = ['laporan' => 0, 'menit' => 0.0, 'meter' => 0.0];
        $tim = $kosong;
        $orang = $jenis = [];
        foreach (self::laporan($dari, $sampai)->with(self::relasi())->get() as $l) {
            try {
                $panjang = [];
                foreach (self::isiBarang($l->barang) as [$id, $n]) {
                    if (isset($barang['barang'][$id]) && $k = BarangPerforma::kabel($barang['barang'][$id])) {
                        $panjang[$k] = ($panjang[$k] ?? 0) + $n;
                    }
                }
                $meter = max([0, ...array_values($panjang)]) >= $ambang ? array_sum($panjang) : 0.0;
                $tim['laporan']++;
                $tim['meter'] += $meter;
                $jenis[self::jenis($l)][] = $l->durasiBersihDetik() / 60;
                foreach (KehadiranLaporan::peserta($l) as $p) {
                    $menit = max(0, $p['selesai']->getTimestamp() - $p['mulai']->getTimestamp()
                        - \App\Services\JedaLaporan::detik($l, (int) $p['user_id'], $p['mulai'], $p['selesai'])) / 60;
                    $o = $orang[(int) $p['user_id']] ?? $kosong;
                    $orang[(int) $p['user_id']] = ['laporan' => $o['laporan'] + 1, 'menit' => $o['menit'] + $menit, 'meter' => $o['meter'] + $meter];
                    $tim['menit'] += $menit;
                }
            } catch (\Throwable $e) {
                Log::info('Laporan ' . $l->id . ' dilewati di rekap tim: ' . $e->getMessage());
            }
        }
        $jenis = array_map(fn ($m) => ['jumlah' => count($m), 'median' => self::median($m)], $jenis);
        uasort($jenis, fn ($a, $b) => $b['jumlah'] <=> $a['jumlah']);

        return ['tim' => $tim, 'orang' => $orang, 'jenis' => $jenis, 'belum_barang' => $barang['belum']];
    }

    private static function idBarang(?string $dari, ?string $sampai = null): array
    {
        $id = [];
        self::laporan($dari, $sampai)
            ->select(['id', 'barang', 'barang_kembali'])->toBase()->orderBy('id')->each(function ($l) use (&$id) {
                foreach (array_merge(self::isiBarang($l->barang), self::isiBarang($l->barang_kembali)) as [$i]) {
                    $id[$i] = $i;
                }
            }, 500);

        return array_values($id);
    }

    /** @return array<int, array{0: int, 1: float}> [id barang, jumlah] */
    private static function isiBarang($json): array
    {
        $data = is_string($json) ? json_decode($json, true) : $json;
        $hasil = [];
        foreach (is_array($data) ? $data : [] as $b) {
            if (is_array($b) && (int) ($b['id'] ?? 0) > 0 && (float) ($b['jumlah'] ?? 0) > 0) {
                $hasil[] = [(int) $b['id'], (float) $b['jumlah']];
            }
        }

        return $hasil;
    }

    /** @return array{0: array, 1: array<string, int>} [baris siap hitung, jumlah yang dilewati per alasan] */
    private static function baca(?string $dari, array $barang, float $ambang, ?string $sampai = null): array
    {
        $baris = [];
        $lewat = ['durasi' => 0, 'otomatis' => 0, 'proyek' => 0];
        self::laporan($dari, $sampai)->with(self::relasi())
            ->chunkById(500, function ($potongan) use (&$baris, &$lewat, $barang, $ambang) {
                $wo = WorkOrder::with(['jenis', 'pelanggan', 'log' => fn ($q) => $q->where('aksi', 'mulai')])
                    ->whereIn('laporan_kerja_id', $potongan->pluck('id'))->get()->keyBy('laporan_kerja_id');
                foreach ($potongan as $l) {
                    try {
                        $w = $wo->get($l->id);
                        if ($w && filled($w->tutup_otomatis)) {
                            $lewat['otomatis']++;
                            continue;
                        }
                        $menit = $l->durasiBersihDetik() / 60;
                        if ($menit < self::MENIT_MIN || $menit > self::MENIT_MAKS) {
                            $lewat['durasi']++;
                            continue;
                        }
                        $baris[] = self::baris($l, $w, $menit, $barang, $ambang);
                    } catch (\Throwable $e) {
                        $lewat['durasi']++;
                        Log::info('Laporan ' . $l->id . ' dilewati di performa teknisi: ' . $e->getMessage());
                    }
                }
            });

        return [$baris, $lewat];
    }

    private static function baris(LaporanKerja $l, ?WorkOrder $wo, float $menit, array $barang, float $ambang): array
    {
        $meter = ['fo' => 0.0, 'utp' => 0.0];
        $kasus = $f = [];
        foreach (self::isiBarang($l->barang) as [$id, $n]) {
            if (! isset($barang[$id])) {
                continue;
            }
            if ($k = BarangPerforma::kabel($barang[$id])) {
                $meter[$k] += $n;
            } elseif ($k = BarangPerforma::kasus($barang[$id])) {
                $kasus[$k] = ($kasus[$k] ?? 0) + $n;
            }
        }
        $bongkar = 0.0; // kabel lama yang dibongkar: pekerjaan tambahan di laporan yang sama
        foreach (self::isiBarang($l->barang_kembali) as [$id, $n]) {
            if (isset($barang[$id]) && BarangPerforma::kabel($barang[$id])) {
                $bongkar += $n;
            }
        }
        foreach ($kasus as $k => $n) {
            $f['b_' . $k] = log(1 + min($n, 30));
        }
        foreach ($meter as $k => $n) {
            if ($n >= $ambang) {
                $f['k_' . $k] = 1.0;
                $f['kl_' . $k] = log($n / 100);
            }
        }
        if ($bongkar >= $ambang) {
            $f['bongkar'] = log($bongkar);
        }

        $jenis = self::jenis($l);
        $mitra = $l->jenis_kegiatan === 'mitra' || $l->ditagihkan();
        $f['j_' . $jenis] = 1.0;
        if ($mitra) {
            $f['mitra'] = 1.0;
            $f['m_' . ($l->customer_id ?: 'luar' . $l->mitra_luar_id)] = 1.0;
        }
        $teks = Str::lower((string) $l->keterangan_kegiatan);
        $kata = [];
        foreach (self::KATA as $i => $pola) {
            if (preg_match('/' . $pola . '/', $teks)) {
                $f['w_' . $i] = 1.0;
                $kata[] = $i;
            }
        }
        $f['panjang_teks'] = log(1 + count(preg_split('/\s+/', trim($teks))));
        $jam = $l->waktuMulai()->hour;
        $malam = $jam >= 17 || $jam < 6;
        if ($malam) {
            $f['malam'] = 1.0;
        }
        $f['t_' . $l->waktuMulai()->year] = 1.0;

        // porsi = menit hadir masing-masing; tim = orang-menit dibagi lama pekerjaan
        $hadir = $helper = [];
        foreach (KehadiranLaporan::peserta($l) as $p) {
            $u = (int) $p['user_id'];
            $detik = $p['selesai']->getTimestamp() - $p['mulai']->getTimestamp()
                - \App\Services\JedaLaporan::detik($l, $u, $p['mulai'], $p['selesai']);
            if ($u > 0 && $detik > 0) {
                $hadir[$u] = $detik / 60;
                if ($p['peran'] === 'helper') {
                    $helper[] = $u;
                }
            }
        }
        $jumlah = array_sum($hadir);
        $f['tim'] = log(max(1.0, $jumlah / $menit));

        $bobot = self::BOBOT_KETIK;
        $pelanggan = [];
        $desa = '';
        if ($wo) {
            $jauh = $wo->log->max('jarak_m');
            $bobot = $jauh !== null && $jauh > self::JAUH_METER ? self::BOBOT_JAUH : self::BOBOT_WO;
            $f['wo_' . ($wo->jenis->kode ?? '-')] = 1.0;
            $pelanggan = $wo->pelanggan->pluck('billing_customer_id')->filter()->map(fn ($i) => (int) $i)->values()->all();
            if (count($pelanggan) > 1) {
                $f['banyak_pelanggan'] = log(count($pelanggan));
            }
            $desa = Str::lower(trim((string) ($wo->desa ?: ($wo->pelanggan->first()?->snapshot['desa'] ?? ''))));
            if ($desa !== '') {
                $f['d_' . $desa] = 1.0;
            }
        }
        $total = $meter['fo'] + $meter['utp'];
        $tarik = max($meter) >= $ambang;

        return [
            'id' => (int) $l->id, 'tanggal' => Carbon::parse($l->tanggal_kegiatan)->toDateString(), 'jenis' => $jenis, 'mitra' => $mitra, 'menit' => $menit,
            'meter' => $total, 'tarik' => $tarik, 'proyek' => $jenis === 'project' || $total >= self::PROYEK_METER,
            'kasus' => array_merge($tarik ? ['kabel'] : [], array_keys($kasus), $kasus || $total > 0 ? [] : ['tanpa']),
            'porsi' => array_map(fn ($m) => $m / $jumlah, $hadir), 'helper' => $helper, 'tim' => count($hadir), 'malam' => $malam, 'kata' => $kata,
            'pelanggan' => $pelanggan, 'desa' => $desa, 'bobot' => $bobot, 'fitur' => $f, 'teks' => Str::limit(trim(preg_replace('/\s+/', ' ', (string) $l->keterangan_kegiatan)), 110),
        ];
    }

    /* ===== Ringkasan ===== */

    private static function orang(array $baris, array $bersama, int $minimal): array
    {
        $o = [];
        foreach ($baris as $b) {
            $tim = array_keys($b['porsi']);
            foreach ($tim as $u) {
                $o[$u] ??= ['laporan' => 0, 'sendiri' => 0, 'helper' => 0, 'rekan' => [], 'meter' => 0.0, 'tarik' => 0, 'menit' => []];
                $o[$u]['laporan']++;
                $o[$u]['sendiri'] += count($tim) === 1 ? 1 : 0;
                $o[$u]['helper'] += in_array($u, $b['helper'], true) ? 1 : 0;
                $o[$u]['menit'][] = $b['menit'];
                if ($b['tarik']) {
                    $o[$u]['tarik']++;
                    $o[$u]['meter'] += $b['meter'];
                }
                foreach ($tim as $r) {
                    if ($r !== $u) {
                        $o[$u]['rekan'][$r] = ($o[$u]['rekan'][$r] ?? 0) + 1;
                    }
                }
            }
        }
        $user = User::whereIn('id', array_keys($o))->get()->keyBy('id');
        $garansi = [];
        try {
            $garansi = WorkOrderCatatan::where('jenis', 'garansi')->where('status', '!=', 'dikecualikan')
                ->whereHas('workOrder', fn ($q) => $q->whereIn('laporan_kerja_id', array_column($baris, 'id')))
                ->selectRaw('user_id, COUNT(DISTINCT work_order_id) n')->groupBy('user_id')->pluck('n', 'user_id')->all();
        } catch (\Throwable $e) {
            Log::info('Garansi tidak terbaca di performa teknisi: ' . $e->getMessage());
        }
        foreach ($o as $u => &$x) {
            arsort($x['rekan']);
            $lekat = array_key_first($x['rekan']);
            $akun = $user->get($u);
            $x['nama'] = $akun->name ?? KehadiranLaporan::nama($u);
            $x['aktif'] = in_array((string) ($akun->status ?? ''), ['', 'aktif'], true);
            $x['peran'] = $x['helper'] * 2 > $x['laporan'] ? 'helper' : 'teknisi';
            $x['bersama'] = in_array($u, $bersama, true);
            $x['dinilai'] = ! $x['bersama'] && $x['laporan'] >= $minimal;
            // hampir selalu dengan orang yang sama, dan rekannya juga begitu: tidak bisa dipisahkan
            $x['pasangan'] = $lekat !== null && $x['rekan'][$lekat] >= 0.9 * $x['laporan'] && $x['rekan'][$lekat] >= 0.9 * $o[$lekat]['laporan'] ? $lekat : null;
            $x['median'] = self::median($x['menit']);
            $x['garansi'] = (int) ($garansi[$u] ?? 0);
            unset($x['menit']);
        }

        return $o;
    }

    private static function perJenis(array $baris): array
    {
        $h = [];
        foreach ($baris as $b) {
            $h[$b['jenis']][] = $b['menit'];
        }
        $h = array_map(fn ($m) => ['jumlah' => count($m), 'median' => self::median($m), 'q1' => self::persentil($m, 0.25), 'q3' => self::persentil($m, 0.75)], $h);
        uasort($h, fn ($a, $b) => $b['jumlah'] <=> $a['jumlah']);

        return $h;
    }

    /**
     * Lama tarik kabel diperkirakan dari selisih dengan pekerjaan sejenis tanpa tarik kabel
     * (yang tercatat hanya jam seluruh pekerjaan).
     */
    private static function perKabel(array $baris): array
    {
        $dasar = $isi = [];
        foreach ($baris as $b) {
            if (! $b['tarik']) {
                $dasar[$b['jenis']][] = $b['menit'];
            }
        }
        $dasar = array_map([self::class, 'median'], array_filter($dasar, fn ($m) => count($m) >= 5));
        foreach ($baris as $b) {
            foreach (self::KABEL as $k => [, $a, $z]) {
                if ($b['tarik'] && $b['meter'] >= $a && $b['meter'] < $z) {
                    $isi[$k][] = $b;
                }
            }
        }
        $hasil = [];
        foreach (self::KABEL as $k => [$label]) {
            $d = $isi[$k] ?? [];
            if ($d) {
                $selisih = array_values(array_map(fn ($b) => $b['menit'] - $dasar[$b['jenis']], array_filter($d, fn ($b) => isset($dasar[$b['jenis']]))));
                $hasil[$k] = ['label' => $label, 'jumlah' => count($d), 'meter' => self::median(array_column($d, 'meter')), 'median' => self::median(array_column($d, 'menit')),
                    'tarik' => count($selisih) >= 5 ? max(0.0, self::median($selisih)) : null];
            }
        }

        return $hasil;
    }

    public static function median(array $a): float
    {
        return self::persentil($a, 0.5);
    }

    private static function persentil(array $a, float $p): float
    {
        if (! $a) {
            return 0.0;
        }
        sort($a);
        $i = $p * (count($a) - 1);
        $b = (int) floor($i);

        return $a[$b] + ($i - $b) * (($a[$b + 1] ?? $a[$b]) - $a[$b]);
    }

    /** "1 jam 25 mnt" */
    public static function lama(?float $menit): string
    {
        if ($menit === null) {
            return '-';
        }
        $m = (int) round($menit);

        return $m < 60 ? "{$m} mnt" : intdiv($m, 60) . ' jam' . ($m % 60 ? ' ' . ($m % 60) . ' mnt' : '');
    }

    /** "18% lebih cepat" / "25% lebih lama" dari rasio waktu. */
    public static function selisih(float $rasio): string
    {
        $p = (int) round(abs($rasio - 1) * 100);

        return $p === 0 ? 'sama' : $p . '% lebih ' . ($rasio < 1 ? 'cepat' : 'lama');
    }
}

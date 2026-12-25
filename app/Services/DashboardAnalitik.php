<?php

namespace App\Services;

use App\Models\LaporanKerja;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\Reimburse;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Data dashboard admin (ringkasan + chart), Des 2026.
 *
 * - Hanya membaca database lokal: nama teknisi dari mirror `users`, TIDAK memanggil API Gudang
 *   (batas 60 request/menit per IP).
 * - Tiap bagian dijaga izin role (lihat bagianUntukRole) dan dibungkus try/catch: tabel modul yang belum
 *   dimigrasi / error satu bagian tidak menggagalkan dashboard.
 * - Hasil disimpan di cache selama CACHE_DETIK per kombinasi periode + bagian.
 */
class DashboardAnalitik
{
    public const CACHE_DETIK = 120;

    public const PERIODE = [
        'siklus' => 'Periode 27–26',
        'minggu' => 'Minggu ini',
        'bulan' => 'Bulan ini',
        '3bulan' => '3 bulan terakhir',
        'tahun' => 'Tahun ini',
        'rentang' => 'Rentang tanggal',
    ];

    /** Batas rentang tanggal bebas, supaya query tetap ringan. */
    public const MAKS_HARI_RENTANG = 400;

    public const JENIS_LAPORAN = [
        'pemasangan' => 'Pemasangan',
        'perbaikan' => 'Perbaikan',
        'pemutusan' => 'Pemutusan',
        'migrasi' => 'Migrasi',
        'mitra' => 'Mitra',
    ];

    public const URUTAN_KARTU = [
        'laporan_selesai', 'laporan_pending', 'jam_kerja', 'wo_selesai', 'wo_aktif', 'gangguan',
        'pembayaran_masuk', 'piutang', 'pembayaran_menunggu', 'reimburse_disetujui', 'reimburse_diajukan', 'tepat_waktu',
    ];

    /** Bagian dashboard => izin yang dibutuhkan (salah satu). Kosong = cukup izin dashboard. */
    public const BAGIAN = [
        'laporan' => [],
        'kinerja' => [],
        'work_order' => ['work_order'],
        'gangguan' => ['tiket'],
        'tagihan' => ['penagihan'],
        'pembayaran' => ['pembayaran'],
        'reimburse' => ['reimburse'],
        'absensi' => ['absen.setujui', 'absen.kelola'],
    ];

    /**
     * Periode dari input request (query string).
     * Tanpa input periode: bulan/tahun lama (?bulan=&tahun=) atau bawaan = siklus 27–26 seperti dashboard lama.
     *
     * @return array{kode:string,label:string,dari:Carbon,sampai:Carbon,efektif:Carbon,lalu_dari:Carbon,lalu_sampai:Carbon,satuan:string}
     */
    public static function periode(array $in, ?CarbonInterface $kini = null): array
    {
        $kini = Carbon::instance($kini ?? now());
        $kode = (string) ($in['periode'] ?? 'siklus');
        if (! array_key_exists($kode, self::PERIODE)) {
            $kode = 'siklus';
        }

        switch ($kode) {
            case 'minggu':
                $dari = $kini->copy()->startOfWeek(Carbon::MONDAY);
                $sampai = $dari->copy()->endOfWeek(Carbon::SUNDAY);
                $laluDari = $dari->copy()->subWeek();
                break;
            case 'bulan':
                $dari = $kini->copy()->startOfMonth();
                $sampai = $kini->copy()->endOfMonth();
                $laluDari = $dari->copy()->subMonthNoOverflow();
                break;
            case '3bulan':
                $dari = $kini->copy()->startOfMonth()->subMonthsNoOverflow(2);
                $sampai = $kini->copy()->endOfMonth();
                $laluDari = $dari->copy()->subMonthsNoOverflow(3);
                break;
            case 'tahun':
                $dari = $kini->copy()->startOfYear();
                $sampai = $kini->copy()->endOfYear();
                $laluDari = $dari->copy()->subYear();
                break;
            case 'rentang':
                try {
                    $dari = Carbon::parse((string) ($in['dari'] ?? ''))->startOfDay();
                    $sampai = Carbon::parse((string) ($in['sampai'] ?? ''))->endOfDay();
                } catch (\Throwable $e) {
                    $dari = $sampai = null;
                }
                if (! $dari || empty($in['dari']) || empty($in['sampai']) || $sampai->lt($dari)) {
                    return self::periode(['periode' => 'bulan'], $kini);
                }
                if ($dari->diffInDays($sampai) > self::MAKS_HARI_RENTANG) {
                    $dari = $sampai->copy()->subDays(self::MAKS_HARI_RENTANG)->startOfDay();
                }
                $laluDari = $dari->copy()->subDays($dari->diffInDays($sampai) + 1);
                break;
            default: // siklus 27 bulan lalu – 26 bulan terpilih (sama dengan dashboard lama)
                $bulan = (int) ($in['bulan'] ?? 0);
                $tahun = (int) ($in['tahun'] ?? 0);
                if ($bulan < 1 || $bulan > 12 || $tahun < 2000 || $tahun > 2100) {
                    // tanggal 27 ke atas sudah masuk siklus bulan berikutnya
                    $acuan = $kini->day >= 27 ? $kini->copy()->startOfMonth()->addMonthNoOverflow() : $kini->copy();
                    $bulan = $acuan->month;
                    $tahun = $acuan->year;
                }
                $sampai = Carbon::create($tahun, $bulan, 26)->endOfDay();
                $dari = Carbon::create($tahun, $bulan, 27)->subMonthNoOverflow()->startOfDay();
                $laluDari = $dari->copy()->subMonthNoOverflow();
        }

        // pembanding = periode sebelumnya sepanjang yang sudah berjalan (bulan ini s/d hari ini vs bulan lalu s/d tanggal yang sama)
        $efektif = $sampai->copy()->min($kini->copy()->endOfDay());
        if ($efektif->lt($dari)) {
            $efektif = $dari->copy()->endOfDay();
        }
        $laluSampai = $laluDari->copy()->addSeconds($dari->diffInSeconds($efektif));

        $hari = $dari->diffInDays($sampai) + 1;
        $satuan = $hari <= 35 ? 'hari' : ($hari <= 120 ? 'minggu' : 'bulan');

        $label = self::PERIODE[$kode];
        if ($kode === 'siklus') {
            $label = 'Periode ' . $dari->translatedFormat('j M') . ' – ' . $sampai->translatedFormat('j M Y');
        }

        return [
            'kode' => $kode,
            'label' => $label,
            'dari' => $dari,
            'sampai' => $sampai,
            'efektif' => $efektif,
            'lalu_dari' => $laluDari,
            'lalu_sampai' => $laluSampai,
            'satuan' => $satuan,
        ];
    }

    /** Bagian yang boleh dilihat role yang sedang login. */
    public static function bagianUntukRole(): array
    {
        $boleh = [];
        foreach (self::BAGIAN as $bagian => $izin) {
            if ($izin === [] || HakAkses::punyaSalahSatu($izin)) {
                $boleh[] = $bagian;
            }
        }
        if (in_array('absensi', $boleh, true) && ! self::absensiSiap()) {
            $boleh = array_values(array_diff($boleh, ['absensi']));
        }

        return $boleh;
    }

    /**
     * Semua data dashboard untuk periode & bagian tertentu (dicache singkat).
     *
     * @param  string  $report  filter jenis laporan lama: semua | pemasangan | ... | mitra | mitra:<jenis>
     */
    public static function data(array $periode, array $bagian, string $report = 'semua', bool $segarkan = false): array
    {
        $bagian = array_values(array_intersect(array_keys(self::BAGIAN), $bagian)); // urutan tetap
        $kunci = 'dashboard:v1:' . md5(json_encode([
            $periode['dari']->toDateTimeString(), $periode['sampai']->toDateTimeString(),
            $periode['efektif']->toDateString(), $bagian, $report, (string) session('user_role'), // tautan ikut izin role
        ]));
        if ($segarkan) {
            Cache::forget($kunci);
        }

        return Cache::remember($kunci, self::CACHE_DETIK, function () use ($periode, $bagian, $report) {
            $hasil = [
                'periode' => [
                    'kode' => $periode['kode'],
                    'label' => $periode['label'],
                    'dari' => $periode['dari']->toDateString(),
                    'sampai' => $periode['sampai']->toDateString(),
                    'lalu_dari' => $periode['lalu_dari']->toDateString(),
                    'lalu_sampai' => $periode['lalu_sampai']->toDateString(),
                    'satuan' => $periode['satuan'],
                ],
                'dibuat' => now()->format('H:i'),
                'ringkasan' => [],
                'chart' => [],
            ];
            $ember = self::ember($periode);
            foreach ($bagian as $b) {
                try {
                    [$ringkasan, $chart] = match ($b) {
                        'laporan' => self::bagianLaporan($periode, $ember, $report),
                        'kinerja' => self::bagianKinerja($periode, $report),
                        'work_order' => self::bagianWorkOrder($periode),
                        'gangguan' => self::bagianGangguan($periode, $ember),
                        'tagihan' => self::bagianTagihan($periode, $ember),
                        'pembayaran' => self::bagianPembayaran($periode, $ember),
                        'reimburse' => self::bagianReimburse($periode, $ember),
                        'absensi' => self::bagianAbsensi($periode, $ember),
                        default => [[], null],
                    };
                } catch (\Throwable $e) {
                    Log::info('Dashboard: bagian ' . $b . ' gagal: ' . $e->getMessage());
                    [$ringkasan, $chart] = [[], null];
                }
                foreach ($ringkasan as $r) {
                    $hasil['ringkasan'][] = $r;
                }
                if ($chart !== null) {
                    $hasil['chart'][$b] = $chart;
                }
            }

            // kartu terpenting dulu
            $urut = array_flip(self::URUTAN_KARTU);
            usort($hasil['ringkasan'], fn ($a, $b) => ($urut[$a['kode']] ?? 99) <=> ($urut[$b['kode']] ?? 99));

            return $hasil;
        });
    }

    // ---------------------------------------------------------------- bagian

    private static function bagianLaporan(array $p, array $ember, string $report): array
    {
        $kolom = ['id', 'tanggal_kegiatan', 'jenis_kegiatan'];
        $ambil = fn ($dari, $sampai) => self::filterReport(LaporanKerja::query(), $report)
            ->where('status', 'selesai')
            ->whereBetween('tanggal_kegiatan', [$dari->toDateString(), $sampai->toDateString()])
            ->get($kolom);

        $sekarang = $ambil($p['dari'], $p['sampai']);
        $jumlahKini = $sekarang->filter(fn ($l) => substr((string) $l->tanggal_kegiatan, 0, 10) <= $p['efektif']->toDateString())->count();
        $jumlahLalu = $ambil($p['lalu_dari'], $p['lalu_sampai'])->count();
        $pending = LaporanKerja::where('status', 'pending')->count();

        // seri per jenis kegiatan
        $seri = [];
        foreach (self::JENIS_LAPORAN as $jenis => $label) {
            $data = array_fill_keys(array_keys($ember['label']), 0);
            foreach ($sekarang->where('jenis_kegiatan', $jenis) as $l) {
                $k = self::kunciEmber(Carbon::parse($l->tanggal_kegiatan), $p['satuan']);
                if (isset($data[$k])) {
                    $data[$k]++;
                }
            }
            if (array_sum($data) > 0) {
                $seri[] = ['nama' => $label, 'jenis' => $jenis, 'data' => array_values($data)];
            }
        }
        $lain = $sekarang->whereNotIn('jenis_kegiatan', array_keys(self::JENIS_LAPORAN));
        if ($lain->isNotEmpty()) {
            $data = array_fill_keys(array_keys($ember['label']), 0);
            foreach ($lain as $l) {
                $k = self::kunciEmber(Carbon::parse($l->tanggal_kegiatan), $p['satuan']);
                if (isset($data[$k])) {
                    $data[$k]++;
                }
            }
            $seri[] = ['nama' => 'Lainnya', 'jenis' => '', 'data' => array_values($data)];
        }

        $tautan = [];
        foreach ($ember['rentang'] as [$d, $s]) {
            $tautan[] = route('laporan-admin.index', ['dari' => $d, 'sampai' => $s]);
        }

        $ringkasan = [
            self::kartu('laporan_selesai', 'Laporan selesai', $jumlahKini, $jumlahLalu, 'angka', 'bx-notepad', 'primary',
                punyaIzin('laporan.lihat') ? route('laporan-admin.index', ['dari' => $p['dari']->toDateString(), 'sampai' => $p['sampai']->toDateString()]) : null),
            self::kartu('laporan_pending', 'Menunggu approval', $pending, null, 'angka', 'bx-time-five', 'warning',
                punyaIzin('laporan.approve') ? route('laporan-admin.create') : null, 'saat ini'),
        ];

        return [$ringkasan, [
            'judul' => 'Tren laporan kerja selesai',
            'keterangan' => 'Jumlah laporan per ' . $p['satuan'] . ', menurut jenis kegiatan. Klik batang untuk membuka daftarnya.',
            'label' => array_values($ember['label']),
            'seri' => $seri,
            'tautan' => punyaIzin('laporan.lihat') ? $tautan : [],
            'total' => $sekarang->count(),
        ]];
    }

    private static function bagianKinerja(array $p, string $report): array
    {
        $muat = KehadiranLaporan::tersedia() ? ['teknisi', 'kehadiran'] : ['teknisi'];
        $hitung = function ($dari, $sampai) use ($muat, $report) {
            $laporan = self::filterReport(LaporanKerja::with($muat), $report)
                ->where('status', 'selesai')
                ->whereBetween('tanggal_kegiatan', [$dari->toDateString(), $sampai->toDateString()])
                ->get();

            return self::jamPerOrang($laporan);
        };

        $kini = $hitung($p['dari'], $p['efektif']);
        $lalu = $hitung($p['lalu_dari'], $p['lalu_sampai']);

        $totalKini = array_sum(array_column($kini, 'detik'));
        $totalLalu = array_sum(array_column($lalu, 'detik'));

        uasort($kini, fn ($a, $b) => $b['detik'] <=> $a['detik']);
        $teratas = array_slice($kini, 0, 10, true);
        $nama = self::namaUser(array_keys($teratas));

        $baris = [];
        foreach ($teratas as $id => $d) {
            $jamLalu = isset($lalu[$id]) ? round($lalu[$id]['detik'] / 3600, 1) : 0;
            $baris[] = [
                'id' => (int) $id,
                'nama' => $nama[$id] ?? ('User #' . $id),
                'jam' => round($d['detik'] / 3600, 1),
                'jam_lalu' => $jamLalu,
                'laporan' => $d['laporan'],
                'tautan' => punyaIzin('laporan.lihat') ? route('laporan-admin.index', ['teknisi' => $id, 'dari' => $p['dari']->toDateString(), 'sampai' => $p['sampai']->toDateString()]) : null,
            ];
        }

        return [[
            self::kartu('jam_kerja', 'Total jam kerja tim', round($totalKini / 3600, 1), round($totalLalu / 3600, 1), 'jam', 'bx-time', 'info', null),
        ], [
            'judul' => 'Kinerja teknisi teratas',
            'keterangan' => 'Jam kerja dari laporan selesai (jam per orang bila tim susulan). Klik nama untuk melihat laporannya.',
            'baris' => $baris,
        ]];
    }

    private static function bagianWorkOrder(array $p): array
    {
        if (! Schema::hasTable('work_order')) {
            return [[], null];
        }
        $dibuat = WorkOrder::whereBetween('created_at', [$p['dari'], $p['sampai']])
            ->selectRaw('status, count(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status');
        $selesaiKini = WorkOrder::where('status', 'selesai')->whereBetween('selesai_at', [$p['dari'], $p['efektif']])->count();
        $selesaiLalu = WorkOrder::where('status', 'selesai')->whereBetween('selesai_at', [$p['lalu_dari'], $p['lalu_sampai']])->count();
        $aktif = WorkOrder::whereIn('status', WorkOrder::AKTIF)->count();

        $warna = ['baru' => 'danger', 'ditugaskan' => 'info', 'dikerjakan' => 'primary', 'tertunda' => 'warning', 'selesai' => 'success', 'dibatalkan' => 'secondary'];
        $irisan = [];
        foreach (WorkOrder::STATUS as $status => $label) {
            $irisan[] = [
                'nama' => $label,
                'nilai' => (int) ($dibuat[$status] ?? 0),
                'warna' => $warna[$status] ?? 'secondary',
                'tautan' => route('work-order.index', ['status' => $status]),
            ];
        }

        return [[
            self::kartu('wo_selesai', 'Work order selesai', $selesaiKini, $selesaiLalu, 'angka', 'bx-task', 'success', route('work-order.index', ['status' => 'selesai'])),
            self::kartu('wo_aktif', 'Work order aktif', $aktif, null, 'angka', 'bx-loader-circle', 'danger', route('work-order.index', ['status' => 'aktif']), 'saat ini'),
        ], [
            'judul' => 'Status work order',
            'keterangan' => 'Work order yang dibuat dalam periode ini, menurut status sekarang.',
            'irisan' => $irisan,
        ]];
    }

    private static function bagianGangguan(array $p, array $ember): array
    {
        if (! Schema::hasTable('gangguan_jaringan')) {
            return [[], null];
        }
        $rows = \App\Models\GangguanJaringan::whereBetween('down_at', [$p['dari'], $p['sampai']])->get(['id', 'down_at', 'status', 'tindakan']);
        $lalu = \App\Models\GangguanJaringan::whereBetween('down_at', [$p['lalu_dari'], $p['lalu_sampai']])->count();
        $kini = $rows->filter(fn ($g) => $g->down_at && $g->down_at->lte($p['efektif']))->count();

        $kelompok = [
            'belum' => ['Belum ditindak', 'danger', fn ($g) => $g->status === 'down' && ! $g->tindakan],
            'tiket' => ['Dibuat tiket', 'info', fn ($g) => $g->tindakan === 'tiket'],
            'work_order' => ['Dibuat work order', 'primary', fn ($g) => $g->tindakan === 'work_order'],
            'bukan' => ['Bukan gangguan', 'secondary', fn ($g) => $g->tindakan === 'bukan_gangguan'],
            'pulih' => ['Pulih sendiri', 'success', fn ($g) => $g->status !== 'down' && ! $g->tindakan],
        ];
        $seri = [];
        foreach ($kelompok as $kode => [$label, $warna, $cocok]) {
            $data = array_fill_keys(array_keys($ember['label']), 0);
            foreach ($rows->filter($cocok) as $g) {
                $k = self::kunciEmber($g->down_at, $p['satuan']);
                if (isset($data[$k])) {
                    $data[$k]++;
                }
            }
            $seri[] = ['nama' => $label, 'warna' => $warna, 'data' => array_values($data)];
        }

        return [[
            self::kartu('gangguan', 'Gangguan terdeteksi', $kini, $lalu, 'angka', 'bx-wifi-off', 'danger', route('gangguan.index', ['tab' => 'perlu']), null, true),
        ], [
            'judul' => 'Gangguan jaringan',
            'keterangan' => 'Gangguan yang terdeteksi per ' . $p['satuan'] . ' dan tindak lanjutnya. Klik untuk membuka daftar gangguan.',
            'label' => array_values($ember['label']),
            'seri' => $seri,
            'tautan_umum' => route('gangguan.index', ['tab' => 'perlu']),
        ]];
    }

    private static function bagianTagihan(array $p, array $ember): array
    {
        $penagihan = Penagihan::with(['laporan_kerja:id,penagihan_id', 'laporan_kerja.tagihan:id,laporan_id,total_biaya', 'pembayaran:id,penagihan_id,status,jumlah_dibayar', 'penjualan'])
            ->whereBetween('tanggal_tagihan', [$p['dari']->toDateString(), $p['sampai']->toDateString()])
            ->get();

        $dibayar = array_fill_keys(array_keys($ember['label']), 0.0);
        $belum = $dibayar;
        foreach ($penagihan as $t) {
            $k = self::kunciEmber(Carbon::parse($t->tanggal_tagihan), $p['satuan']);
            if (! isset($dibayar[$k])) {
                continue;
            }
            $total = $t->totalNominal();
            $bayar = min($total, $t->totalDikonfirmasi());
            $dibayar[$k] += $bayar;
            $belum[$k] += max(0, $total - $bayar);
        }

        // sisa piutang semua tagihan yang belum lunas (tidak tergantung periode)
        $piutang = 0.0;
        Penagihan::with(['laporan_kerja:id,penagihan_id', 'laporan_kerja.tagihan:id,laporan_id,total_biaya', 'pembayaran:id,penagihan_id,status,jumlah_dibayar', 'penjualan'])
            ->where('status', '<>', 'lunas')
            ->chunk(200, function ($baris) use (&$piutang) {
                foreach ($baris as $t) {
                    $piutang += max(0, $t->totalNominal() - $t->totalDibayar());
                }
            });

        return [[
            self::kartu('piutang', 'Sisa tagihan belum dibayar', round($piutang), null, 'rupiah', 'bx-receipt', 'danger', route('penagihan-admin.index'), 'semua tagihan', true),
        ], [
            'judul' => 'Tagihan dibayar vs belum',
            'keterangan' => 'Nominal tagihan yang diterbitkan per ' . $p['satuan'] . ': bagian yang sudah dibayar (dikonfirmasi) dan sisanya.',
            'label' => array_values($ember['label']),
            'seri' => [
                ['nama' => 'Sudah dibayar', 'warna' => 'success', 'data' => array_map('round', array_values($dibayar))],
                ['nama' => 'Belum dibayar', 'warna' => 'danger', 'data' => array_map('round', array_values($belum))],
            ],
            'tautan_umum' => route('penagihan-admin.index'),
        ]];
    }

    private static function bagianPembayaran(array $p, array $ember): array
    {
        $sah = fn () => Pembayaran::query()->uangMasuk()->whereNotIn('status', Pembayaran::STATUS_BELUM_SAH);
        $rows = $sah()->whereBetween('tanggal_bayar', [$p['dari']->toDateString(), $p['sampai']->toDateString()])->get(['id', 'tanggal_bayar', 'jumlah_dibayar', 'kelebihan', 'metode']);
        $kini = $rows->filter(fn ($r) => substr((string) $r->tanggal_bayar, 0, 10) <= $p['efektif']->toDateString())->sum(fn ($r) => $r->diterima());
        $lalu = $sah()->whereBetween('tanggal_bayar', [$p['lalu_dari']->toDateString(), $p['lalu_sampai']->toDateString()])->sum(\Illuminate\Support\Facades\DB::raw('jumlah_dibayar + kelebihan'));
        $menunggu = Pembayaran::where('status', 'pending')->count();

        $data = array_fill_keys(array_keys($ember['label']), 0.0);
        foreach ($rows as $r) {
            $k = self::kunciEmber(Carbon::parse($r->tanggal_bayar), $p['satuan']);
            if (isset($data[$k])) {
                $data[$k] += $r->diterima();
            }
        }

        return [[
            self::kartu('pembayaran_masuk', 'Pembayaran masuk', round((float) $kini), round((float) $lalu), 'rupiah', 'bx-wallet', 'success', route('pembayaran-admin.index')),
            self::kartu('pembayaran_menunggu', 'Pembayaran menunggu konfirmasi', $menunggu, null, 'angka', 'bx-hourglass', 'warning', route('pembayaran-admin.index'), 'saat ini', true),
        ], [
            'judul' => 'Pembayaran masuk',
            'keterangan' => 'Pembayaran sah (sudah dikonfirmasi) per ' . $p['satuan'] . '.',
            'label' => array_values($ember['label']),
            'seri' => [['nama' => 'Pembayaran masuk', 'warna' => 'success', 'data' => array_map('round', array_values($data))]],
            'tautan_umum' => route('pembayaran-admin.index'),
        ]];
    }

    private static function bagianReimburse(array $p, array $ember): array
    {
        if (! Schema::hasTable('reimburse')) {
            return [[], null];
        }
        $rows = Reimburse::whereBetween('tanggal_beli', [$p['dari']->toDateString(), $p['sampai']->toDateString()])
            ->get(['id', 'tanggal_beli', 'status', 'nominal', 'nominal_disetujui']);
        $nilai = fn ($r) => (float) ($r->nominal_disetujui ?? $r->nominal);
        $setujuKini = $rows->whereIn('status', ['disetujui', 'dicairkan'])
            ->filter(fn ($r) => $r->tanggal_beli && $r->tanggal_beli->lte($p['efektif']))->sum($nilai);
        $setujuLalu = Reimburse::whereIn('status', ['disetujui', 'dicairkan'])
            ->whereBetween('tanggal_beli', [$p['lalu_dari']->toDateString(), $p['lalu_sampai']->toDateString()])
            ->get(['nominal', 'nominal_disetujui'])->sum($nilai);
        $diajukan = Reimburse::where('status', 'diajukan')->count();

        $warna = ['diajukan' => 'warning', 'disetujui' => 'info', 'dicairkan' => 'success', 'ditolak' => 'danger'];
        $seri = [];
        $tautan = [];
        foreach (Reimburse::STATUS as $status => $label) {
            $data = array_fill_keys(array_keys($ember['label']), 0.0);
            foreach ($rows->where('status', $status) as $r) {
                $k = self::kunciEmber($r->tanggal_beli, $p['satuan']);
                if (isset($data[$k])) {
                    $data[$k] += $nilai($r);
                }
            }
            $seri[] = ['nama' => $label, 'warna' => $warna[$status] ?? 'secondary', 'status' => $status, 'data' => array_map('round', array_values($data))];
            $tautan[$status] = route('reimburse-admin.index', ['status' => $status]);
        }

        return [[
            self::kartu('reimburse_disetujui', 'Reimburse disetujui', round($setujuKini), round($setujuLalu), 'rupiah', 'bx-gas-pump', 'info', route('reimburse-admin.index', ['status' => 'disetujui']), null, true),
            self::kartu('reimburse_diajukan', 'Reimburse menunggu', $diajukan, null, 'angka', 'bx-hourglass', 'warning', route('reimburse-admin.index', ['status' => 'diajukan']), 'saat ini', true),
        ], [
            'judul' => 'Reimburse BBM',
            'keterangan' => 'Nominal reimburse menurut tanggal beli dan status. Klik untuk membuka daftar per status.',
            'label' => array_values($ember['label']),
            'seri' => $seri,
            'tautan_status' => $tautan,
        ]];
    }

    private static function bagianAbsensi(array $p, array $ember): array
    {
        if (! self::absensiSiap()) {
            return [[], null];
        }
        $rows = \App\Models\Absensi::whereBetween('tanggal', [$p['dari']->toDateString(), $p['efektif']->toDateString()])
            ->where('divisi', '!=', 'magang')
            ->get(['id', 'tanggal', 'status']);
        $warna = ['awal' => 'success', 'tepat' => 'primary', 'telat' => 'warning', 'tidak_hadir' => 'danger'];
        $seri = [];
        foreach (\App\Models\Absensi::STATUS as $status => $label) {
            $data = array_fill_keys(array_keys($ember['label']), 0);
            foreach ($rows->where('status', $status) as $a) {
                $k = self::kunciEmber($a->tanggal, $p['satuan']);
                if (isset($data[$k])) {
                    $data[$k]++;
                }
            }
            $seri[] = ['nama' => $label, 'warna' => $warna[$status] ?? 'secondary', 'data' => array_values($data)];
        }
        $hadir = $rows->whereIn('status', ['awal', 'tepat', 'telat'])->count();
        $tepat = $rows->whereIn('status', ['awal', 'tepat'])->count();

        return [[
            self::kartu('tepat_waktu', 'Absen tepat waktu', $hadir ? round($tepat / $hadir * 100) : null, null, 'persen', 'bx-fingerprint', 'primary', route('absensi.index'), $hadir ? $hadir . ' absen masuk' : 'belum ada absen'),
        ], [
            'judul' => 'Kehadiran (absensi)',
            'keterangan' => 'Jumlah absen masuk per ' . $p['satuan'] . ' menurut ketepatan waktu (tanpa divisi magang).',
            'label' => array_values($ember['label']),
            'seri' => $seri,
            'tautan_umum' => route('absensi.index'),
        ]];
    }

    // ---------------------------------------------------------------- pembantu

    /** Jam kerja per orang dari laporan (jam per orang bila ada data kehadiran tim). [user_id => [detik, laporan]] */
    public static function jamPerOrang($laporan): array
    {
        $hasil = [];
        foreach ($laporan as $l) {
            $mulai = Carbon::parse($l->jam_mulai);
            $selesai = Carbon::parse($l->jam_selesai);
            if ($selesai->lessThan($mulai)) {
                $selesai->addDay();
            }
            $durasi = $mulai->diffInSeconds($selesai);
            try {
                $khusus = KehadiranLaporan::tersedia() && KehadiranLaporan::adaJamKhusus($l);
            } catch (\Throwable $e) {
                $khusus = false;
            }
            $orang = array_unique(array_filter(array_merge([$l->user_id], $l->teknisi->pluck('teknisi_id')->all())));
            foreach ($orang as $id) {
                $d = $durasi;
                if ($khusus) {
                    [$m, $s] = KehadiranLaporan::jamUntuk($l, $id);
                    $d = max(0, $s->getTimestamp() - $m->getTimestamp());
                }
                $hasil[$id] ??= ['detik' => 0, 'laporan' => 0];
                $hasil[$id]['detik'] += $d;
                $hasil[$id]['laporan']++;
            }
        }

        return $hasil;
    }

    /** Nama dari mirror user lokal (tanpa API Gudang). */
    private static function namaUser(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        try {
            return User::whereIn('id', $ids)->pluck('name', 'id')->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function filterReport($query, string $report)
    {
        if (str_starts_with($report, 'mitra:') && LaporanKerja::adaKolomJenisMitra()) {
            $jenis = substr($report, 6);
            $query->where('jenis_kegiatan', 'mitra');
            $jenis === 'kosong' ? $query->whereNull('jenis_pekerjaan_mitra') : $query->where('jenis_pekerjaan_mitra', $jenis);
        } elseif ($report !== 'semua' && $report !== '' && ! str_starts_with($report, 'mitra:')) {
            $query->where('jenis_kegiatan', $report);
        }

        return $query;
    }

    /** Label & rentang tanggal tiap titik chart. */
    public static function ember(array $p): array
    {
        $label = [];
        $rentang = [];
        $titik = $p['dari']->copy()->startOfDay();
        $akhir = $p['sampai'];
        while ($titik->lte($akhir)) {
            $k = self::kunciEmber($titik, $p['satuan']);
            if ($p['satuan'] === 'hari') {
                $ujung = $titik->copy();
                $label[$k] = $titik->translatedFormat('j M');
            } elseif ($p['satuan'] === 'minggu') {
                $ujung = $titik->copy()->endOfWeek(Carbon::SUNDAY)->min($akhir);
                $label[$k] = $titik->translatedFormat('j M');
            } else {
                $ujung = $titik->copy()->endOfMonth()->min($akhir);
                $label[$k] = $titik->translatedFormat('M Y');
            }
            $rentang[$k] = [$titik->toDateString(), $ujung->toDateString()];
            $titik = $ujung->copy()->addDay()->startOfDay();
        }

        return ['label' => $label, 'rentang' => $rentang];
    }

    private static function kunciEmber(CarbonInterface $t, string $satuan): string
    {
        return match ($satuan) {
            'hari' => $t->format('Y-m-d'),
            'minggu' => $t->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'),
            default => $t->format('Y-m'),
        };
    }

    /**
     * Satu kartu ringkasan.
     *
     * @param  bool  $turunBaik  true = angka turun itu bagus (mis. gangguan), warna perubahan dibalik
     */
    private static function kartu(string $kode, string $label, $nilai, $lalu, string $format, string $ikon, string $warna, ?string $tautan, ?string $catatan = null, bool $turunBaik = false): array
    {
        $persen = null;
        if ($lalu !== null) {
            $persen = $lalu > 0 ? round(($nilai - $lalu) / $lalu * 100, 1) : ($nilai > 0 ? 100.0 : 0.0);
        }

        return compact('kode', 'label', 'nilai', 'lalu', 'format', 'ikon', 'warna', 'tautan', 'catatan', 'persen') + ['turun_baik' => $turunBaik];
    }

    private static function absensiSiap(): bool
    {
        try {
            return class_exists(Absensi::class) && Absensi::siap() && Absensi::aktif(); // hanya bila modul absensi dinyalakan
        } catch (\Throwable $e) {
            return false;
        }
    }
}

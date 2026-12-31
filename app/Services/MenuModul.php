<?php

namespace App\Services;

use App\Models\AbsenCatatan;
use App\Models\AbsenIzin;
use App\Models\Absensi as BarisAbsensi;
use App\Models\BookingMitra;
use App\Models\LaporanKerja;
use App\Models\MagangPengelola;
use App\Models\WorkOrderCatatan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Menu panel admin per modul (Operasional, Keuangan, SDM, Jaringan, Sistem). Lihat docs/DOKUMENTASI.md §5b.
 *
 * Satu sumber data untuk sidebar modul, tombol modul di navbar, Beranda Modul, dan pencarian menu.
 * - Saklar `menu_modul` (Pengaturan Umum → Tampilan), bawaan mati = sidebar lama di app_sneat_admin.
 * - Role dengan menu paling banyak BATAS_SATU_SIDEBAR tetap memakai sidebar lama walau saklar menyala.
 * - Syarat tampil tiap menu di sini HARUS sama dengan sidebar lama. Menambah menu: isi di kedua tempat.
 * - Hanya membaca. Kegagalan apa pun = kembali ke sidebar lama, halaman tidak ikut error.
 */
class MenuModul
{
    public const SAKLAR = 'menu_modul';

    /** Role dengan menu sebanyak ini atau kurang tidak memakai modul (Beranda & Akun Saya tidak dihitung). */
    public const BATAS_SATU_SIDEBAR = 8;

    public const BERANDA = 'beranda';

    /** Angka modul yang tidak sedang dibuka disimpan sebentar supaya tidak dihitung di setiap halaman. */
    private const CACHE_DETIK = 60;

    public const MODUL = [
        'beranda' => ['nama' => 'Beranda', 'ikon' => 'bx-home-circle', 'warna' => 'primary', 'ket' => 'Ringkasan, pesan, dan akun saya'],
        'operasional' => ['nama' => 'Operasional', 'ikon' => 'bx-wrench', 'warna' => 'primary', 'ket' => 'Laporan kerja, work order, tiket, dan pelanggan'],
        'keuangan' => ['nama' => 'Keuangan', 'ikon' => 'bx-wallet', 'warna' => 'success', 'ket' => 'Penagihan, pembayaran, reimburse, dan tarif'],
        'sdm' => ['nama' => 'SDM', 'ikon' => 'bx-group', 'warna' => 'warning', 'ket' => 'Absensi, jadwal, KPI, gaji, dan magang'],
        'jaringan' => ['nama' => 'Jaringan', 'ikon' => 'bx-radar', 'warna' => 'info', 'ket' => 'Monitoring router, ISP, dan pelanggan PPPoE'],
        'sistem' => ['nama' => 'Sistem', 'ikon' => 'bx-cog', 'warna' => 'secondary', 'ket' => 'Hak akses, integrasi, audit log, dan server'],
    ];

    /** Kartu AntreanKerja per modul: kunci kartu => menu tempat angkanya ditampilkan. */
    private const ANTREAN = [
        'operasional' => ['laporan_pending' => 'laporan_approval', 'tiket_terbuka' => 'tiket', 'gangguan' => 'gangguan', 'wo_baru' => 'work_order', 'wo_tertunda' => 'work_order'],
        'keuangan' => ['pembayaran' => 'pembayaran', 'persetujuan_pembayaran' => 'pembayaran', 'aduan' => 'aduan', 'reimburse' => 'reimburse'],
        'sdm' => ['persetujuan_gaji' => 'gaji', 'persetujuan_periode' => 'periode_kerja'],
    ];

    /** Kartu yang menunggu orang lain (teknisi): hanya tampil di Beranda, tidak dihitung sebagai pekerjaan yang menunggu. */
    private const PANTAU = ['wo_berjalan', 'draf_wo', 'laporan_revisi'];

    public static function saklarNyala(): bool
    {
        try {
            return (string) PengaturanTagihan::get(self::SAKLAR) === '1';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Apakah role ini memakai tampilan modul: saklar menyala, portal admin, dan menunya lebih dari batas. */
    public static function aktif(?string $kode = null): bool
    {
        $kode ??= session('user_role');
        if (! self::saklarNyala() || HakAkses::portal($kode) !== 'admin') {
            return false;
        }
        try {
            return self::jumlahMenu($kode) > self::BATAS_SATU_SIDEBAR;
        } catch (\Throwable $e) {
            Log::warning('Menu modul dilewati, memakai sidebar lama: ' . $e->getMessage());

            return false;
        }
    }

    /** Banyaknya menu yang boleh dilihat role ini, tanpa Beranda dan Akun Saya. */
    public static function jumlahMenu(?string $kode = null): int
    {
        return collect(self::menu($kode))->except(self::BERANDA)->sum(fn ($m) => count($m));
    }

    /** Modul tempat route berada. Route di luar semua modul (notifikasi, panduan, profil) = Beranda. */
    public static function modulRute(?string $rute): string
    {
        foreach (self::definisi() as $modul => $daftar) {
            foreach ($daftar as $m) {
                if ($rute !== null && Str::is($m['pola'], $rute)) {
                    return $modul;
                }
            }
        }

        return self::BERANDA;
    }

    /**
     * Data untuk layout admin, atau null = pakai sidebar lama.
     *
     * @return array{modul: string, info: array, daftar: array, lain: int, grup: array, cari: array}|null
     */
    public static function untukLayout(): ?array
    {
        if (! self::aktif()) {
            return null;
        }
        try {
            $rute = Route::currentRouteName();
            $menu = self::menu();
            $modul = self::modulRute($rute);
            if (empty($menu[$modul])) {
                $modul = self::BERANDA; // halaman dari modul yang menunya tidak dimiliki role ini
            }

            $daftar = [];
            foreach ($menu as $kode => $isi) {
                if ($isi) {
                    $daftar[$kode] = self::MODUL[$kode] + [
                        'url' => self::urlModul($kode, $isi),
                        'jumlah' => array_sum(self::angka($kode, $kode === $modul)),
                    ];
                }
            }

            $angkaMenu = self::angkaPerMenu($modul);
            $aktif = self::menuAktif($menu[$modul], $rute);
            $grup = $cari = [];
            foreach ($menu as $kode => $isi) {
                foreach ($isi as $kunci => $m) {
                    $m['url'] = route($m['rute']);
                    $cari[] = ['judul' => $m['judul'], 'url' => $m['url'], 'ikon' => $m['ikon'], 'modul' => self::MODUL[$kode]['nama'],
                        'kata' => Str::lower($m['judul'] . ' ' . $m['grup'] . ' ' . self::MODUL[$kode]['nama'] . ' ' . $m['kata'])];
                    if ($kode === $modul) {
                        $grup[$m['grup']][] = $m + ['kunci' => $kunci, 'aktif' => $aktif === $kunci, 'jumlah' => $angkaMenu[$kunci] ?? 0];
                    }
                }
            }

            return ['modul' => $modul, 'info' => $daftar[$modul], 'daftar' => $daftar, 'grup' => $grup, 'cari' => $cari,
                'lain' => array_sum(array_column(array_diff_key($daftar, [$modul => 1]), 'jumlah'))];
        } catch (\Throwable $e) {
            Log::warning('Menu modul gagal disusun, memakai sidebar lama: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Isi Beranda Modul: kartu modul, daftar "Perlu ditangani", dan yang sedang dipantau. Semua dihitung langsung.
     *
     * @return array{modul: array, perlu: array, pantau: array}
     */
    public static function beranda(): array
    {
        $kartu = $perlu = [];
        foreach (self::menu() as $kode => $isi) {
            if ($kode === self::BERANDA || ! $isi) {
                continue;
            }
            $antrean = self::antrean($kode);
            self::simpanAngka($kode, $antrean);
            $kartu[$kode] = self::MODUL[$kode] + ['url' => self::urlModul($kode, $isi), 'jumlah' => array_sum(array_column($antrean, 'jumlah')),
                'menu' => array_values(array_column($isi, 'judul'))];
            foreach ($antrean as $a) {
                if ($a['jumlah'] > 0) {
                    $perlu[] = $a + ['modul' => self::MODUL[$kode]['nama'], 'modul_warna' => self::MODUL[$kode]['warna']];
                }
            }
        }

        return ['modul' => $kartu, 'perlu' => $perlu,
            'pantau' => array_values(array_filter(AntreanKerja::kartu(self::PANTAU), fn ($k) => $k['jumlah'] > 0))];
    }

    // ================================================================ menu

    /** Menu yang boleh dilihat role ini: modul => [kunci => menu]. Dihitung sekali per request. */
    private static function menu(?string $kode = null): array
    {
        $kode ??= session('user_role');

        return self::sekali('menu:' . $kode, function () use ($kode) {
            $hasil = [];
            foreach (self::definisi() as $modul => $daftar) {
                $hasil[$modul] = [];
                foreach ($daftar as $kunci => $m) {
                    // Route::has: menu dari modul yang belum terpasang di server tidak membuat layout error
                    if (Route::has($m['rute']) && self::boleh($m['tampil'], $kode, $kunci)) {
                        unset($m['tampil']);
                        $hasil[$modul][$kunci] = $m;
                    }
                }
            }

            return $hasil;
        });
    }

    private static function boleh($syarat, ?string $kode, string $kunci): bool
    {
        try {
            return is_array($syarat) ? HakAkses::punyaSalahSatu($syarat, $kode) : (bool) $syarat($kode);
        } catch (\Throwable $e) {
            Log::info("Menu {$kunci} disembunyikan: " . $e->getMessage());

            return false;
        }
    }

    /** Kunci menu yang sedang dibuka: pola paling khusus menang (kpi.catatan* sebelum kpi.*). */
    private static function menuAktif(array $menu, ?string $rute): ?string
    {
        $terpilih = null;
        $panjang = 0;
        foreach ($menu as $kunci => $m) {
            foreach ($m['pola'] as $pola) {
                if ($rute !== null && strlen($pola) > $panjang && Str::is($pola, $rute)) {
                    [$terpilih, $panjang] = [$kunci, strlen($pola)];
                }
            }
        }

        return $terpilih;
    }

    private static function urlModul(string $modul, array $menu): string
    {
        return $modul === self::BERANDA ? route('beranda-kerja') : route(reset($menu)['rute']);
    }

    /**
     * Semua menu. tampil = daftar izin (cukup salah satu) atau closure(kode role); pola = nama route yang menandai menu aktif;
     * kata = kata lain untuk pencarian (termasuk nama menu lama).
     */
    private static function definisi(): array
    {
        $m = fn (string $grup, string $judul, string $ikon, string $rute, array $pola, $tampil, string $kata = '') => compact('grup', 'judul', 'ikon', 'rute', 'pola', 'tampil', 'kata');
        $punya = fn (string $izin) => fn ($kode) => HakAkses::punya($izin, $kode);
        $superadmin = fn ($kode) => $kode === HakAkses::SUPERADMIN;
        // sidebar lama menyembunyikan dua menu ini bila tabelnya belum bisa dibaca
        $terhitung = fn (string $izin, string $modul, string $kunci) => fn ($kode) => HakAkses::punya($izin, $kode) && self::terbaca($modul, $kunci, $kode);

        return [
            'beranda' => [
                'beranda' => $m('', 'Beranda Modul', 'bx-home-circle', 'beranda-kerja', ['beranda-kerja'], fn () => true, 'beranda kerja perlu ditangani antrean'),
                'dashboard' => $m('', 'Dashboard', 'bx-line-chart', 'admin.index', ['admin.index'], ['dashboard'], 'grafik ringkasan'),
                'pesan' => $m('', 'Pesan', 'bx-chat', 'pesan.index', ['pesan.*'], fn () => PesanPribadi::bolehPakai(), 'chat'),
                'kpi_saya' => $m('Akun Saya', 'KPI Saya', 'bx-trophy', 'kpi-saya-admin.index', ['kpi-saya-admin.*'], fn () => Kpi\SkemaKpi::dinilai(session('user_id'))),
                'absen_saya' => $m('Akun Saya', 'Absen Saya', 'bx-fingerprint', 'absen-saya-admin.index', ['absen-saya-admin.*'],
                    fn () => Absensi::aktif() && Absensi::wajib((int) session('user_id'))),
                'jadwal_saya' => $m('Akun Saya', 'Jadwal Saya', 'bx-calendar', 'jadwal-saya-admin.index', ['jadwal-saya-admin.*'],
                    fn () => JadwalKerja::punyaJadwal((int) session('user_id')), 'cuti izin sakit'),
                'profil' => $m('Akun Saya', 'Profil Akun', 'bx-user', 'admin.create', ['admin.*'], fn () => true, 'password foto rekening'),
                'panduan' => $m('Akun Saya', 'Panduan', 'bx-book-open', 'panduan.index', ['panduan.*'], fn () => true, 'bantuan'),
            ],
            'operasional' => [
                'laporan_approval' => $m('Laporan kerja', 'Menunggu Approval', 'bx-check-square', 'laporan-admin.create', ['laporan-admin.create', 'laporan-admin.edit'], ['laporan.approve'], 'laporan kerja persetujuan'),
                'laporan_riwayat' => $m('Laporan kerja', 'Riwayat Laporan', 'bx-notepad', 'laporan-admin.index', ['laporan-admin.*', 'tagihan-laporan.*'], ['laporan.lihat'], 'laporan kerja'),
                'work_order' => $m('Lapangan', 'Work Order', 'bx-task', 'work-order.index', ['work-order.*'], ['work_order'], 'wo tugas'),
                'booking' => $m('Lapangan', 'Booking Mitra', 'bx-calendar-plus', 'booking-admin.index', ['booking-admin.*'], ['work_order']),
                'tiket' => $m('Pelanggan', 'Tiket Pelanggan', 'bx-support', 'tiket.index', ['tiket.*'], ['tiket'], 'keluhan'),
                'gangguan' => $m('Pelanggan', 'Gangguan Pelanggan', 'bx-wifi-off', 'gangguan.index', ['gangguan.*'], $terhitung('tiket', 'operasional', 'gangguan'), 'gangguan jaringan'),
                'pelanggan' => $m('Pelanggan', 'Data Pelanggan', 'bx-user-pin', 'pelanggan-billing.index', ['pelanggan-billing.*'], ['pelanggan.lihat'], 'pelanggan billing'),
                'jenis_pekerjaan' => $m('Data pendukung', 'Jenis Pekerjaan', 'bx-category', 'jenis-pekerjaan.index', ['jenis-pekerjaan.*'], ['jenis_pekerjaan'], 'master data'),
                'kendaraan' => $m('Data pendukung', 'Kendaraan', 'bx-car', 'kendaraan.index', ['kendaraan.*'], ['kendaraan'], 'master data'),
            ],
            'keuangan' => [
                'penagihan' => $m('Tagihan mitra', 'Penagihan', 'bx-receipt', 'penagihan-admin.index', ['penagihan-admin.*', 'penagihan-show.*'], ['penagihan'], 'invoice'),
                'pembayaran' => $m('Tagihan mitra', 'Pembayaran', 'bx-wallet', 'pembayaran-admin.index', ['pembayaran-admin.*', 'penagihan-show.*'], ['pembayaran'], 'billing'),
                'saldo_mitra' => $m('Tagihan mitra', 'Saldo Mitra', 'bx-coin-stack', 'saldo-mitra.index', ['saldo-mitra.*'],
                    fn ($kode) => SaldoMitraLayanan::aktif() && HakAkses::punyaSalahSatu(['pembayaran', 'penagihan'], $kode), 'kelebihan bayar pencairan transfer kembali'),
                'aduan' => $m('Tagihan mitra', 'Aduan Mitra', 'bx-message-error', 'aduan.index', ['aduan.*'], $terhitung('penagihan', 'keuangan', 'aduan')),
                'mitra_luar' => $m('Tagihan mitra', 'Mitra Tidak Terdaftar', 'bx-user-x', 'mitra-luar.index', ['mitra-luar.*'],
                    fn ($kode) => HakAkses::punya('penagihan', $kode) && LaporanKerja::adaKolomMitraLuar()),
                'reimburse_teknisi' => $m('Reimburse', 'Klaim per Teknisi', 'bx-user-check', 'reimburse-admin.teknisi', ['reimburse-admin.teknisi*'], ['reimburse'], 'bbm'),
                'reimburse' => $m('Reimburse', 'Pengajuan Reimburse', 'bx-gas-pump', 'reimburse-admin.index', ['reimburse-admin.*'], ['reimburse'], 'bbm'),
                'pencairan' => $m('Reimburse', 'Pencairan Reimburse', 'bx-export', 'pencairan-reimburse.index', ['pencairan-reimburse.*'], ['reimburse'], 'bbm'),
                'rekening' => $m('Tarif & pengaturan', 'Rekening Bank', 'bx-credit-card-front', 'rekening-bank.index', ['rekening-bank.*'], ['rekening_bank']),
                'biaya' => $m('Tarif & pengaturan', 'Biaya Customer', 'bx-purchase-tag', 'biaya-admin.index', ['biaya-admin.*'], ['biaya'], 'tarif master data'),
                'pengaturan_tagihan' => $m('Tarif & pengaturan', 'Pengaturan Tagihan', 'bx-slider-alt', 'pengaturan-tagihan.index', ['pengaturan-tagihan.*'], ['pengaturan_tagihan'], 'tarif lembur invoice master data'),
            ],
            'sdm' => [
                'absensi' => $m('Kehadiran', 'Absensi', 'bx-fingerprint', 'absensi.index', ['absensi.*'],
                    fn ($kode) => HakAkses::punyaSalahSatu(['absen.setujui', 'absen.kelola'], $kode) && Absensi::siap()),
                'jadwal' => $m('Kehadiran', 'Jadwal Kerja', 'bx-calendar-week', 'jadwal-kerja.index', ['jadwal-kerja.*'], ['shift'], 'cuti roster'),
                'shift' => $m('Kehadiran', 'Shift Kerja', 'bx-time', 'shift-kerja.index', ['shift-kerja.*'], ['shift'], 'jam kerja'),
                'periode_kerja' => $m('Kehadiran', 'Periode Kerja', 'bx-calendar-edit', 'periode-kerja.index', ['periode-kerja.*'], ['shift'], 'tanggal rekap dashboard'),
                'hari_libur' => $m('Kehadiran', 'Hari Libur', 'bx-calendar-x', 'hari-libur.index', ['hari-libur.*'], ['hari_libur'], 'cuti bersama'),
                'kpi' => $m('KPI', 'Nilai KPI Bulanan', 'bx-bar-chart-alt-2', 'kpi.index', ['kpi.*'], ['gaji']),
                'kpi_catatan' => $m('KPI', 'Catatan Disiplin', 'bx-error-circle', 'kpi.catatan', ['kpi.catatan*'], ['gaji'], 'kpi garansi'),
                'kpi_skema' => $m('KPI', 'Skema KPI', 'bx-list-check', 'kpi-skema.index', ['kpi-skema.*'], ['gaji']),
                'kpi_pengaturan' => $m('KPI', 'Pengaturan KPI', 'bx-slider', 'kpi.pengaturan', ['kpi.pengaturan*'], ['gaji']),
                'performa' => $m('KPI', 'Performa Teknisi', 'bx-tachometer', 'performa.index', ['performa.*', 'rekap-tim'], ['performa.lihat'], 'analisis kecepatan kabel durasi pengerjaan'),
                'gaji' => $m('Gaji', 'Gaji Staff', 'bx-money', 'gaji-default.index', ['gaji-default.*', 'gaji-staff.*'], ['gaji']),
                'item_gaji' => $m('Gaji', 'Item Gaji', 'bx-list-ul', 'item-gaji.index', ['item-gaji.*'], ['gaji']),
                'magang' => $m('Divisi Magang', 'Ringkasan Magang', 'bx-group', 'divisi-magang.index', ['divisi-magang.index'], fn ($kode) => self::magang($kode)['lihat']),
                'magang_jadwal' => $m('Divisi Magang', 'Jadwal & Cuti Magang', 'bx-calendar-edit', 'magang-jadwal.index', ['magang-jadwal.*'], fn ($kode) => self::magang($kode)['kelola']),
                'magang_kpi' => $m('Divisi Magang', 'KPI Magang', 'bx-bar-chart-alt-2', 'magang-kpi.index', ['magang-kpi.*'], fn ($kode) => self::magang($kode)['kelola']),
                'magang_catatan' => $m('Divisi Magang', 'Catatan Disiplin Magang', 'bx-error-circle', 'magang-kpi.catatan', ['magang-kpi.catatan*'], fn ($kode) => self::magang($kode)['kelola']),
                'magang_absensi' => $m('Divisi Magang', 'Absensi Magang', 'bx-fingerprint', 'magang-absensi.index', ['magang-absensi.*'], fn ($kode) => self::magang($kode)['kelola'] && Absensi::siap()),
                'magang_user' => $m('Divisi Magang', 'User Magang', 'bx-user-check', 'magang-user.index', ['magang-user.*'], fn ($kode) => self::magang($kode)['user']),
                'magang_evaluasi' => $m('Divisi Magang', 'Persetujuan & Evaluasi', 'bx-check-shield', 'divisi-magang.evaluasi', ['divisi-magang.*'], fn ($kode) => self::magang($kode)['setujui'], 'magang garansi'),
                'magang_pantau' => $m('Divisi Magang', 'Pantau Absensi Magang', 'bx-show', 'pantau-absensi-magang.index', ['pantau-absensi-magang.*'],
                    fn ($kode) => HakAkses::punya('absen.pantau_magang', $kode) && Absensi::siap() && DivisiMagang::siap() && ! DivisiMagang::adalahAnggota(session('user_id'))),
            ],
            'jaringan' => [
                // sidebar halaman NMS ada di nms/layout.blade.php
                'nms' => $m('', 'Monitoring Jaringan (NMS)', 'bx-radar', 'nms.index', ['nms.*'],
                    fn ($kode) => config('nms.aktif') && HakAkses::punyaSalahSatu(['nms.lihat', 'nms.kelola'], $kode), 'router isp peta pppoe odp mitra dedicated'),
                'nms_pelanggan' => $m('', 'Monitoring Jaringan (NMS)', 'bx-radar', 'nms.pppoe', ['nms.*'],
                    fn ($kode) => config('nms.aktif') && ! HakAkses::punyaSalahSatu(['nms.lihat', 'nms.kelola'], $kode)
                        && HakAkses::punyaSalahSatu(['nms.pelanggan.lihat', 'nms.pelanggan.kelola'], $kode), 'pppoe peta pelanggan odp'),
            ],
            'sistem' => [
                'pengaturan_umum' => $m('Pengaturan', 'Pengaturan Umum', 'bx-cog', 'pengaturan-umum.index', ['pengaturan-umum.*'], ['pengaturan_tagihan'], 'saklar tampilan menu modul halaman awal work order tiket persetujuan'),
                'peran' => $m('Akses & integrasi', 'Role & Akses', 'bx-shield-quarter', 'peran.index', ['peran.*'], $superadmin, 'izin hak akses'),
                'finance' => $m('Akses & integrasi', 'Integrasi Finance', 'bx-plug', 'integrasi-finance.index', ['integrasi-finance.*'], $superadmin, 'api token'),
                'audit' => $m('Pemantauan', 'Audit Log', 'bx-history', 'audit-log.index', ['audit-log.*'], $punya('audit.lihat'), 'riwayat aktivitas'),
                'server' => $m('Pemantauan', 'Status Server', 'bx-server', 'status-server.index', ['status-server.*'], $punya('sistem.status'), 'cron php'),
            ],
        ];
    }

    /** Hak di divisi magang, sama dengan sidebar lama. @return array{lihat: bool, kelola: bool, setujui: bool, user: bool} */
    private static function magang(?string $kode): array
    {
        return self::sekali('magang:' . $kode, function () use ($kode) {
            $tidak = ['lihat' => false, 'kelola' => false, 'setujui' => false, 'user' => false];
            try {
                if (! DivisiMagang::siap()) {
                    return $tidak;
                }
                $penuh = $kode === HakAkses::SUPERADMIN || in_array('*', HakAkses::peran($kode)['izin'] ?? [], true);
                $anggota = DivisiMagang::adalahAnggota(session('user_id'));
                // role berizin penuh hanya melihat menu persetujuan, kecuali ia memang admin magang
                $lihat = HakAkses::punya('magang.divisi', $kode) && (! $penuh || $anggota);

                return ['lihat' => $lihat, 'kelola' => $lihat && DivisiMagang::bolehKelola(),
                    'setujui' => HakAkses::punya('magang.setujui', $kode) && ! $anggota, 'user' => DivisiMagang::bolehKelolaUser()];
            } catch (\Throwable $e) {
                return $tidak;
            }
        });
    }

    // ================================================================ angka yang menunggu

    /**
     * Antrean satu modul, dihitung langsung. Hitungan yang gagal tidak ikut di hasil.
     *
     * @return array<int, array{kunci: string, menu: string, judul: string, jumlah: int, url: ?string, ikon: string, warna: string, ket: ?string}>
     */
    private static function antrean(string $modul): array
    {
        $menu = self::ANTREAN[$modul] ?? [];
        $hasil = [];
        foreach ($menu ? AntreanKerja::kartu(array_keys($menu)) : [] as $k) {
            $hasil[] = ['menu' => $menu[$k['kunci']]] + $k;
        }
        foreach (self::tambahan()[$modul] ?? [] as $t) {
            try {
                if (! HakAkses::punyaSalahSatu($t['izin'])) {
                    continue;
                }
                $jumlah = (int) ($t['hitung'])();
            } catch (\Throwable $e) {
                Log::info("Antrean {$t['kunci']} dilewati: " . $e->getMessage());
                continue;
            }
            unset($t['hitung'], $t['izin']);
            $hasil[] = $t + ['menu' => $t['kunci'], 'jumlah' => $jumlah, 'ket' => null, 'warna' => 'warning'];
        }

        return $hasil;
    }

    /** Angka yang dulu hanya ada sebagai badge sidebar (bukan kartu Beranda Kerja). */
    private static function tambahan(): array
    {
        $bukanMagang = fn ($q) => $q->where('divisi', '!=', 'magang');

        return [
            'operasional' => [
                ['kunci' => 'booking', 'izin' => ['work_order'], 'judul' => 'Booking mitra menunggu', 'ikon' => 'bx-calendar-plus', 'warna' => 'danger', 'url' => route('booking-admin.index'),
                    'hitung' => fn () => BookingMitra::tersedia() ? BookingMitra::where('status', 'menunggu')->count() : 0],
            ],
            'sdm' => [
                ['kunci' => 'absensi', 'izin' => ['absen.setujui'], 'judul' => 'Absensi, wajah, atau izin menunggu keputusan', 'ikon' => 'bx-fingerprint', 'url' => route('absensi.index'),
                    'hitung' => function () use ($bukanMagang) {
                        if (! Absensi::siap()) {
                            return 0;
                        }
                        $n = $bukanMagang(BarisAbsensi::where(fn ($q) => $q->where('masuk_sah', 'menunggu')->orWhere('pulang_sah', 'menunggu')))->count();
                        $n += AbsenWajah::siap() ? $bukanMagang(\App\Models\AbsenWajah::where('status', 'menunggu'))->count() : 0;

                        return $n + (CatatanAbsen::siap() ? $bukanMagang(AbsenIzin::where('status', 'menunggu'))->count() + $bukanMagang(AbsenCatatan::where('status', 'diajukan'))->count() : 0);
                    }],
                ['kunci' => 'kpi_catatan', 'izin' => ['gaji'], 'judul' => 'Catatan disiplin diajukan teknisi', 'ikon' => 'bx-error-circle', 'url' => route('kpi.catatan'),
                    'hitung' => fn () => DisiplinWorkOrder::siap()
                        ? WorkOrderCatatan::where('status', 'diajukan')->whereNotIn('user_id', DivisiMagang::siap() ? DivisiMagang::anggota() : [])->count() : 0],
                ['kunci' => 'magang_evaluasi', 'izin' => ['magang.setujui'], 'judul' => 'Admin magang menunggu persetujuan', 'ikon' => 'bx-check-shield', 'url' => route('divisi-magang.evaluasi'),
                    'hitung' => fn () => self::magang(session('user_role'))['setujui'] ? MagangPengelola::where('status', 'menunggu')->count() : 0],
            ],
            'jaringan' => [
                // Dasbor::lencana sudah di-cache 20 detik
                ['kunci' => 'nms', 'izin' => ['nms.lihat', 'nms.kelola'], 'judul' => 'Router down / tak terjangkau', 'ikon' => 'bx-radar', 'warna' => 'danger', 'url' => route('nms.index'),
                    'hitung' => fn () => config('nms.aktif') ? (\App\Nms\Dasbor::lencana()['router_masalah'] ?? 0) : 0],
            ],
        ];
    }

    /** kunci antrean => jumlah. Modul yang sedang dibuka dihitung langsung, modul lain memakai angka tersimpan. */
    private static function angka(string $modul, bool $langsung = false): array
    {
        if ($modul === self::BERANDA || $modul === 'sistem') {
            return [];
        }
        $memo = request()->attributes->get('menu_modul:angka:' . $modul);
        if ($memo !== null && ($memo['langsung'] || ! $langsung)) {
            return $memo['angka'];
        }
        if (! $langsung) {
            try {
                $simpanan = Cache::get(self::kunciCache($modul));
            } catch (\Throwable $e) {
                $simpanan = null;
            }
            if (is_array($simpanan)) {
                request()->attributes->set('menu_modul:angka:' . $modul, ['langsung' => false, 'angka' => $simpanan]);

                return $simpanan;
            }
        }

        return self::simpanAngka($modul, self::antrean($modul));
    }

    private static function simpanAngka(string $modul, array $antrean): array
    {
        $angka = array_column($antrean, 'jumlah', 'kunci');
        request()->attributes->set('menu_modul:angka:' . $modul, ['langsung' => true, 'angka' => $angka]);
        try {
            Cache::put(self::kunciCache($modul), $angka, self::CACHE_DETIK);
        } catch (\Throwable $e) {
            // cache tidak bisa ditulis: angka tetap dihitung langsung
        }

        return $angka;
    }

    private static function kunciCache(string $modul): string
    {
        return 'menu_modul:' . session('user_id') . ':' . session('user_role') . ':' . $modul;
    }

    /** Jumlah per menu di satu modul (beberapa antrean bisa menempel ke menu yang sama). */
    private static function angkaPerMenu(string $modul): array
    {
        $hasil = [];
        foreach (self::angka($modul, true) as $kunci => $jumlah) {
            $menu = self::ANTREAN[$modul][$kunci] ?? $kunci;
            $hasil[$menu] = ($hasil[$menu] ?? 0) + $jumlah;
        }

        return $hasil;
    }

    private static function terbaca(string $modul, string $kunci, ?string $kode): bool
    {
        // role lain dari yang sedang login (mis. diperiksa dari kode): angkanya tidak dihitung, cukup izinnya
        return $kode !== session('user_role') || array_key_exists($kunci, self::angka($modul));
    }

    /** Simpan hasil di request yang sedang berjalan. */
    private static function sekali(string $kunci, callable $isi)
    {
        $kunci = 'menu_modul:' . $kunci . ':' . session('user_id');
        $atribut = request()->attributes;
        if (! $atribut->has($kunci)) {
            $atribut->set($kunci, $isi());
        }

        return $atribut->get($kunci);
    }
}

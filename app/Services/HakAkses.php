<?php

namespace App\Services;

use App\Models\Peran;
use App\Models\PeranUser;
use Illuminate\Support\Facades\Log;

/**
 * Role & hak akses web teknisi.
 *
 * - Role efektif user = role yang diatur superadmin di web ini (tabel peran_user),
 *   jika tidak ada = role dari API gudang. Role di gudang tidak pernah diubah.
 * - Tiap role punya portal (admin / teknisi / mitra) dan daftar izin menu admin.
 * - superadmin selalu punya semua izin dan satu-satunya yang bisa mengatur role semua user.
 *   Pengecualian terbatas: izin magang.user hanya boleh memindah anggota magang antara magang <-> magang_admin.
 * - Jika tabel belum dimigrasi, dipakai BAWAAN (sama dengan aturan lama di kode).
 */
class HakAkses
{
    public const SUPERADMIN = 'superadmin';

    public const PORTAL = [
        'admin' => 'Panel admin',
        'teknisi' => 'Teknisi (buat laporan kerja)',
        'mitra' => 'Mitra (lihat laporan & tagihan)',
    ];

    /** Daftar izin panel admin, dikelompokkan untuk checklist. */
    public const IZIN = [
        'Laporan kerja' => [
            'laporan.lihat' => 'Lihat daftar & detail laporan kerja',
            'laporan.approve' => 'Approval laporan (Accept / Reject, pilih shift)',
            'laporan.opsi_tagihan' => 'Opsi tagihan saat approval (diskon, koreksi kendaraan, transport), lihat & hitung tagihan live',
            'tagihan.ubah' => 'Ubah tagihan laporan setelah di-approve (selama belum masuk penagihan)',
        ],
        'Keuangan' => [
            'dashboard' => 'Beranda admin (ringkasan & grafik keuangan)',
            'penagihan' => 'Penagihan',
            'pembayaran' => 'Pembayaran',
            'rekening_bank' => 'Rekening bank perusahaan (tujuan transfer pembayaran mitra)',
            'biaya' => 'Biaya customer',
            'reimburse' => 'Reimburse teknisi (setujui / tolak struk BBM kendaraan kantor & mandiri)',
        ],
        'Lapangan (FSM)' => [
            'work_order' => 'Work order: lihat semua, buat, tugaskan teknisi, ubah jadwal, batalkan',
            'tiket' => 'Tiket keluhan pelanggan: catat, buatkan / tautkan WO, tutup',
            'pelanggan.lihat' => 'Cari & lihat pelanggan Billing (data dibaca dari API Billing)',
            'jenis_pekerjaan' => 'Master jenis pekerjaan (tingkat kesulitan, durasi standar, bobot KPI)',
            'audit.lihat' => 'Audit log (catatan aktivitas penting, hanya baca)',
        ],
        'Data pendukung' => [
            'kendaraan' => 'Kendaraan',
            'hari_libur' => 'Hari libur & cuti bersama',
            'shift' => 'Shift kerja',
        ],
        'Sensitif' => [
            'performa.lihat' => 'Performa teknisi: analisis kecepatan pengerjaan per orang (tidak terlihat oleh teknisi, tidak masuk KPI / gaji)',
            'gaji' => 'Gaji (item gaji, gaji staff)',
            'pengaturan_tagihan' => 'Pengaturan tagihan (rumus, lembur, markup) & pengaturan umum (tampilan admin, work order, persetujuan)',
            'sistem.status' => 'Status server (PHP, paket, penyimpanan, cron, API: hanya baca)',
        ],
        'Monitoring jaringan (NMS)' => [
            // dua sisi: router (jaringan inti) dan pelanggan PPPoE (OLT/PON/ODC/ODP)
            'nms.lihat' => 'Router — lihat: ringkasan, status router & ISP, peta jaringan, grafik MRTG, riwayat down/up, mitra dedicated (hanya baca)',
            'nms.kelola' => 'Router — kelola: perangkat, ISP, link & posisi peta jaringan, notifikasi, kredensial, periksa sekarang',
            'nms.pelanggan.lihat' => 'Pelanggan PPPoE — lihat: daftar & detail PPPoE (bandwidth, kuota, ping), peta pelanggan OLT/PON/ODC/ODP (hanya baca)',
            'nms.pelanggan.kelola' => 'Pelanggan PPPoE — kelola: titik OLT / PON / ODC / ODP, pasang pelanggan ke ODP, posisi peta pelanggan',
        ],
        'Absensi' => [
            'absen.kelola' => 'Kelola absensi: area kerja, pengaturan & saklar absensi',
            'absen.setujui' => 'Rekap absensi staf, setujui / tolak absen, pendaftaran wajah, izin telat & catatan disiplin absen',
            'absen.urgensi' => 'Tandai absen staf sebagai urgensi (diminta datang lebih awal)',
            'absen.pantau_magang' => 'Pantau absensi divisi magang (hanya baca)',
        ],
        'Divisi magang' => [
            'magang.divisi' => 'Kelola divisi magang: jadwal, cuti, KPI & catatan disiplin anak magang (untuk admin magang; aktif setelah disetujui admin Skytama)',
            'magang.setujui' => 'Setujui / cabut admin magang & terima evaluasi garansi divisi magang (admin Skytama)',
            'magang.user' => 'Kelola user magang: ubah role anggota magang antara Magang (teknisi) dan Admin magang (admin magang perlu disetujui dulu)',
        ],
    ];

    /** Role bawaan = aturan lama di kode. Dipakai untuk seed & fallback. */
    public const BAWAAN = [
        'superadmin' => ['nama' => 'Superadmin', 'portal' => 'admin', 'izin' => ['*']],
        'admin' => ['nama' => 'Admin', 'portal' => 'admin', 'izin' => [
            'laporan.lihat', 'laporan.approve', 'laporan.opsi_tagihan', 'tagihan.ubah',
            'dashboard', 'penagihan', 'pembayaran', 'biaya', 'reimburse', 'kendaraan', 'hari_libur', 'shift',
            'absen.kelola', 'absen.setujui', 'absen.urgensi', 'absen.pantau_magang',
        ]],
        'owner' => ['nama' => 'Owner / Direktur', 'portal' => 'admin', 'izin' => ['*']],
        'gm' => ['nama' => 'Finance / General Manager', 'portal' => 'admin', 'izin' => [
            'dashboard', 'laporan.lihat', 'penagihan', 'pembayaran', 'biaya', 'reimburse', 'pelanggan.lihat', 'audit.lihat',
        ]],
        'kepala_teknisi' => ['nama' => 'Kepala Teknisi', 'portal' => 'admin', 'izin' => [
            'laporan.lihat', 'laporan.approve', 'work_order', 'tiket', 'pelanggan.lihat', 'jenis_pekerjaan', 'kendaraan', 'shift',
        ]],
        'petugas_qc' => ['nama' => 'Petugas QC', 'portal' => 'admin', 'izin' => ['laporan.lihat', 'pelanggan.lihat']],
        'operator' => ['nama' => 'Operator', 'portal' => 'admin', 'izin' => ['laporan.lihat', 'laporan.approve', 'tiket', 'pelanggan.lihat']],
        'staff' => ['nama' => 'Staff (teknisi)', 'portal' => 'teknisi', 'izin' => []],
        'magang' => ['nama' => 'Magang', 'portal' => 'teknisi', 'izin' => []],
        'magang_admin' => ['nama' => 'Admin magang', 'portal' => 'admin', 'izin' => ['magang.divisi', 'magang.user']],
        'mitra' => ['nama' => 'Mitra', 'portal' => 'mitra', 'izin' => []],
    ];

    private static ?array $cachePeran = null;

    /**
     * Izin yang boleh dipasang ke role berportal teknisi (selain itu izin hanya berarti untuk portal admin).
     * Monitoring jaringan: teknisi lapangan bisa diberi akses NMS lewat menu Role & Akses.
     */
    public const IZIN_PORTAL_TEKNISI = ['nms.lihat', 'nms.kelola', 'nms.pelanggan.lihat', 'nms.pelanggan.kelola'];

    /** Izin yang berlaku untuk portal tertentu (admin = semua). */
    public static function izinUntukPortal(?string $portal): array
    {
        return match ($portal) {
            'admin' => self::semuaKodeIzin(),
            'teknisi' => self::IZIN_PORTAL_TEKNISI,
            default => [],
        };
    }

    public static function semuaKodeIzin(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::IZIN)));
    }

    /** Semua role: kode => [kode, nama, portal, izin[]]. */
    public static function daftarPeran(): array
    {
        if (self::$cachePeran === null) {
            $hasil = [];
            try {
                foreach (Peran::orderBy('id')->get() as $p) {
                    $hasil[$p->kode] = ['kode' => $p->kode, 'nama' => $p->nama, 'portal' => $p->portal, 'izin' => $p->izin ?? []];
                }
            } catch (\Throwable $e) {
                Log::warning('Tabel peran belum siap, memakai role bawaan: ' . $e->getMessage());
            }
            if (empty($hasil)) {
                foreach (self::BAWAAN as $kode => $p) {
                    $hasil[$kode] = ['kode' => $kode] + $p;
                }
            }
            self::$cachePeran = $hasil;
        }

        return self::$cachePeran;
    }

    public static function peran(?string $kode): ?array
    {
        return $kode ? (self::daftarPeran()[$kode] ?? null) : null;
    }

    public static function resetCache(): void
    {
        self::$cachePeran = null;
    }

    /** Role efektif user di web ini. */
    public static function peranUntuk($userId, ?string $roleGudang): ?string
    {
        try {
            $atur = PeranUser::where('user_id', $userId)->value('peran_kode');
            if ($atur && self::peran($atur)) {
                return $atur;
            }
        } catch (\Throwable $e) {
            // tabel belum ada: pakai role gudang
        }

        return $roleGudang;
    }

    public static function portal(?string $kode): ?string
    {
        return self::peran($kode)['portal'] ?? null;
    }

    public static function punya(string $izin, ?string $kode = null): bool
    {
        $kode = $kode ?? session('user_role');
        if ($kode === self::SUPERADMIN) {
            return true;
        }
        $p = self::peran($kode);
        if (! $p) {
            return false;
        }
        if ($p['portal'] !== 'admin') {
            // portal teknisi hanya boleh izin tertentu (NMS); '*' tidak berlaku di luar portal admin
            return in_array($izin, self::izinUntukPortal($p['portal']), true) && in_array($izin, $p['izin'], true);
        }

        return in_array('*', $p['izin'], true) || in_array($izin, $p['izin'], true);
    }

    /** Punya salah satu dari beberapa izin. */
    public static function punyaSalahSatu(array $izin, ?string $kode = null): bool
    {
        foreach ($izin as $i) {
            if (self::punya($i, $kode)) {
                return true;
            }
        }

        return false;
    }

    /** Halaman pertama setelah login, atau null jika role belum punya akses apa pun. */
    public static function halamanAwal(?string $kode): ?string
    {
        switch (self::portal($kode)) {
            case 'mitra':
                return route('mitra.index');
            case 'teknisi':
                return route('teknisi.index');
            case 'admin':
                // admin magang (hanya izin divisi magang): langsung ke halaman Divisi Magang
                if ($kode !== self::SUPERADMIN && self::punya('magang.divisi', $kode) && ! array_diff(self::peran($kode)['izin'] ?? [], ['magang.divisi', 'magang.setujui', 'magang.user'])) {
                    return route('divisi-magang.index');
                }
                // tampilan menu per modul: halaman awal selalu Beranda Modul (alamat sama dengan Beranda Kerja)
                if (MenuModul::aktif($kode)) {
                    return route('beranda-kerja');
                }
                // C6 (K-4): Beranda Kerja jadi halaman awal bila saklar aktif dan role punya akses admin apa pun
                if (AntreanKerja::jadiHalamanAwal() && ($kode === self::SUPERADMIN || ! empty(self::peran($kode)['izin']))) {
                    return route('beranda-kerja');
                }
                $urutan = [
                    'dashboard' => 'admin.index',
                    'laporan.approve' => 'laporan-admin.create',
                    'laporan.lihat' => 'laporan-admin.index',
                    'penagihan' => 'penagihan-admin.index',
                    'pembayaran' => 'pembayaran-admin.index',
                    'reimburse' => 'reimburse-admin.index',
                    'work_order' => 'work-order.index',
                    'tiket' => 'tiket.index',
                    'pelanggan.lihat' => 'pelanggan-billing.index',
                    'biaya' => 'biaya-admin.index',
                    'kendaraan' => 'kendaraan.index',
                    'hari_libur' => 'hari-libur.index',
                    'shift' => 'shift-kerja.index',
                    'gaji' => 'gaji-default.index',
                    'pengaturan_tagihan' => 'pengaturan-tagihan.index',
                    'jenis_pekerjaan' => 'jenis-pekerjaan.index',
                    'audit.lihat' => 'audit-log.index',
                    'performa.lihat' => 'performa.index',
                    'absen.setujui' => 'absensi.index',
                    'absen.kelola' => 'absensi.index',
                    'absen.pantau_magang' => 'pantau-absensi-magang.index',
                    'magang.setujui' => 'divisi-magang.evaluasi',
                    'magang.divisi' => 'divisi-magang.index',
                    'magang.user' => 'magang-user.index',
                ];
                foreach ($urutan as $izin => $rute) {
                    if (self::punya($izin, $kode)) {
                        return route($rute);
                    }
                }
                return $kode === self::SUPERADMIN ? route('admin.index') : null;
        }

        return null;
    }

    /**
     * Samakan session('user_role') dengan role efektif terbaru, supaya perubahan role oleh
     * superadmin langsung berlaku tanpa user harus login ulang.
     */
    public static function segarkanSesi(): void
    {
        $userId = session('user_id');
        if (! $userId) {
            return;
        }
        $gudang = session('user_role_gudang', session('user_role'));
        $efektif = self::peranUntuk($userId, $gudang);
        if ($efektif && $efektif !== session('user_role')) {
            session(['user_role' => $efektif, 'user_role_gudang' => $gudang]);
        }
    }
}

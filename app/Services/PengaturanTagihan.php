<?php

namespace App\Services;

use App\Models\Pengaturan;
use Illuminate\Support\Facades\Log;

/**
 * Pengaturan perhitungan tagihan mitra yang bisa diubah admin.
 * Semua kunci punya nilai default di sini, sehingga tabel kosong / belum dimigrasi
 * tetap menghasilkan perhitungan yang sama seperti aturan lama.
 */
class PengaturanTagihan
{
    public const DEFAULTS = [
        // saklar mesin hitung baru; selama nonaktif, tagihan dihitung dengan rumus lama
        'tagihan_baru_aktif' => '0',
        'tagihan_baru_mulai' => null, // Y-m-d, opsional

        // tarif per jam = total komponen gaji / pembagi
        'pembagi_jam' => '208', // 26 hari x 8 jam (sama dengan rumus lama)

        // jam kerja normal (di luar ini = lembur)
        'jam_normal_mulai' => '06:00',
        'jam_normal_selesai' => '17:00',
        'durasi_shift_jam' => '9', // dipakai jika admin mengisi jam masuk shift

        // markup tenaga kerja (persen), bisa ditimpa per mitra di halaman Biaya
        'markup_persen' => '0',

        // mitra tidak terdaftar: markup default (kosong = ikut markup_persen) & transport cadangan
        // (dipakai bila komponen gaji tidak punya transport harian; rumus lama memakainya sebagai Biaya Transport)
        'mitra_luar_markup_persen' => null,
        'mitra_luar_transport' => '0',
        // kop invoice yang dikirim ke mitra tidak terdaftar
        'invoice_nama_usaha' => 'Skytama',
        'invoice_kontak' => null,
        'invoice_logo' => null, // path di disk public; kosong = logo bawaan (public/img/logo.svg)

        // tingkat lembur hari kerja & hari libur: [{mulai_jam, pengali}]
        'lembur_tingkat' => '[{"mulai_jam":1,"pengali":1.5},{"mulai_jam":2,"pengali":2}]',
        'libur_tingkat' => '[{"mulai_jam":1,"pengali":2}]',

        // perjalanan (sebelumnya ditulis di kode)
        'toleransi_jarak_persen' => '5',
        'biaya_waktu_per_menit' => '274',
        // jarak mitra (sekali jalan) di luar batas ini: uang transport memakai Biaya mitra, bukan gaji transport (BatasTransport); 0 = tanpa batas, bisa ditimpa per mitra di Biaya
        'transport_min_km' => '0',
        'transport_max_km' => '0',
        // kantor cabang ikut menentukan jarak tagihan mitra (KantorLaporan). '0' = sistem lama, semua dari jarak tempuh mitra di Biaya
        'kantor_cabang_aktif' => '0',
        'menit_per_km_motor' => '1.56',
        'menit_per_km_mobil' => '1.76',
        'bbm_per_km_motor' => '232', // dipakai jika laporan tidak memilih kendaraan
        'bbm_per_km_mobil' => '667',

        // C4 (keputusan owner K-1): draf laporan kerja otomatis saat WO selesai. '0' = kembali ke tombol manual.
        'laporan_draf_otomatis_wo' => '1',

        // Laporan baru wajib dari work order; teknisi mengajukan WO sendiri bila dihubungi langsung (PengajuanWo). '0' = aturan lama.
        'laporan_wajib_wo' => '0',
        // isian form laporan disimpan di HP teknisi agar tidak hilang (IsianLaporan)
        'simpan_isian_laporan' => '0',
        // barang dicatat selama WO dikerjakan, lalu masuk ke draf laporan (BarangWorkOrder)
        'catat_barang_wo' => '0',
        // tombol "Masih dalam proses" dan pilihan Break saat menunda WO (ProgresWorkOrder)
        'wo_proses_break' => '0',

        // C6 (keputusan owner K-4): Beranda Kerja jadi halaman awal admin setelah login. '0' = halaman awal lama.
        'beranda_kerja_awal' => '1',

        // Menu admin per modul + Beranda Modul (MenuModul). '0' = satu sidebar panjang seperti dulu.
        'menu_modul' => '0',
        // tema tampilan per pengguna (App\Services\Tema): 0 = semua memakai tampilan bawaan
        'tema_pengguna' => '0',
        // tampilan baru untuk semua portal (public/css/tampilan-baru.css): 0 = tampilan lama
        'tampilan_baru' => '0',

        // Keputusan owner 19 Des 2026: WO & tiket baru wajib pelanggan Billing (isi manual disembunyikan & ditolak).
        // Hanya berlaku bila Billing terkonfigurasi. '0' = isi manual tersedia lagi seperti dulu. Lihat WajibPelangganBilling.
        'fsm_wajib_pelanggan_billing' => '1',

        // Edit pembayaran & batal pada tagihan lunas lewat persetujuan superadmin (PersetujuanPembayaran). '0' = aturan lama.
        'pembayaran_perlu_persetujuan' => '0',

        // Saldo mitra: kelebihan bayar, pencairan, transfer kembali (SaldoMitraLayanan). '0' = pembayaran di atas sisa tagihan ditolak.
        'saldo_mitra' => '0',

        // Perubahan gaji oleh selain superadmin / owner menunggu persetujuan mereka (PersetujuanGaji). '0' = langsung berlaku.
        'gaji_perlu_persetujuan' => '0',
    ];

    private static ?array $cache = null;

    public static function semua(): array
    {
        if (self::$cache === null) {
            $tersimpan = [];
            try {
                $tersimpan = Pengaturan::pluck('nilai', 'kunci')->all();
            } catch (\Throwable $e) {
                Log::warning('Tabel pengaturan belum siap, memakai nilai default: ' . $e->getMessage());
            }
            self::$cache = array_merge(self::DEFAULTS, array_intersect_key($tersimpan, self::DEFAULTS));
        }

        return self::$cache;
    }

    public static function get(string $kunci, $default = null)
    {
        $nilai = self::semua()[$kunci] ?? null;

        return ($nilai === null || $nilai === '') ? ($default ?? self::DEFAULTS[$kunci] ?? null) : $nilai;
    }

    public static function angka(string $kunci): float
    {
        $nilai = (float) str_replace(',', '.', (string) self::get($kunci));
        $default = (float) (self::DEFAULTS[$kunci] ?? 0);

        // nilai tidak masuk akal (mis. pembagi 0) -> pakai default agar tidak error pembagian nol
        return ($kunci === 'pembagi_jam' && $nilai <= 0) ? $default : $nilai;
    }

    /** @return array<int, array{mulai_jam:int, pengali:float}> diurutkan naik */
    public static function tingkat(string $kunci): array
    {
        $data = json_decode((string) self::get($kunci), true);
        if (! is_array($data) || empty($data)) {
            $data = json_decode(self::DEFAULTS[$kunci], true);
        }

        $hasil = [];
        foreach ($data as $baris) {
            $mulai = (int) ($baris['mulai_jam'] ?? 0);
            $pengali = (float) ($baris['pengali'] ?? 0);
            if ($mulai >= 1 && $pengali > 0) {
                $hasil[] = ['mulai_jam' => $mulai, 'pengali' => $pengali];
            }
        }
        usort($hasil, fn ($a, $b) => $a['mulai_jam'] <=> $b['mulai_jam']);

        return $hasil ?: json_decode(self::DEFAULTS[$kunci], true);
    }

    /** Pengali untuk jam ke-$jamKe berdasarkan daftar tingkat. */
    public static function pengaliJamKe(array $tingkat, int $jamKe): float
    {
        $pengali = $tingkat[0]['pengali'] ?? 1;
        foreach ($tingkat as $t) {
            if ($jamKe >= $t['mulai_jam']) {
                $pengali = $t['pengali'];
            }
        }

        return (float) $pengali;
    }

    /** Apakah mesin hitung baru dipakai untuk Accept hari ini. */
    public static function mesinBaruAktif(): bool
    {
        if (self::get('tagihan_baru_aktif') !== '1') {
            return false;
        }
        $mulai = self::get('tagihan_baru_mulai');

        return ! $mulai || now()->toDateString() >= $mulai;
    }

    /** Logo perusahaan untuk invoice: unggahan admin, atau logo bawaan web (sama dengan logo E-Gudang/E-Report). */
    public static function logoUrl(): string
    {
        $path = self::get('invoice_logo');
        if ($path && \Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            return asset('storage/' . $path) . '?v=' . \Illuminate\Support\Facades\Storage::disk('public')->lastModified($path);
        }

        return asset('img/logo.svg');
    }

    public static function simpan(array $data, $userId = null): void
    {
        foreach ($data as $kunci => $nilai) {
            if (! array_key_exists($kunci, self::DEFAULTS)) {
                continue;
            }
            Pengaturan::updateOrCreate(['kunci' => $kunci], ['nilai' => $nilai, 'diubah_oleh' => $userId]);
        }
        self::$cache = null;
    }

    public static function resetCache(): void
    {
        self::$cache = null;
    }
}

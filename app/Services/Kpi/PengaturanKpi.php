<?php

namespace App\Services\Kpi;

use App\Models\Pengaturan;
use Illuminate\Support\Facades\Log;

/**
 * Pengaturan KPI teknisi (disimpan di tabel pengaturan dengan awalan kpi_).
 * Semua kunci punya default, sehingga tabel kosong tetap bisa dihitung. rupiah_per_poin 0 = KPI tidak memengaruhi gaji.
 */
class PengaturanKpi
{
    public const DEFAULTS = [
        'kpi_rupiah_per_poin' => '0',
        'kpi_mulai_periode' => null, // YYYY-MM; periode sebelumnya tidak dihitung


        // bonus mengambil / gabung di luar jam kerja
        'kpi_bonus_luar_jam' => '2', // per pengambilan; WO urgen dihitung ganda
        'kpi_bonus_maks' => '10',

        // target kecepatan ambil (menit di dalam jam kerja)
        'kpi_target_urgen' => '15',
        'kpi_target_massal' => '30',
        'kpi_target_diutamakan' => '60',
        'kpi_target_lain' => '120',

        // pengurangan (poin)
        'kpi_kurang_telat' => '1',
        'kpi_kurang_telat_urgen' => '3',
        'kpi_kurang_buka_ulang' => '3',
        'kpi_kurang_revisi' => '1',
        'kpi_hari_buka_ulang' => '7',

        // porsi kerja tim: sesama teknisi dibagi rata, helper / magang mendapat persen ini
        'kpi_persen_helper' => '50',

        // aduan mitra yang terbukti (teknisi & operator)
        'kpi_kurang_aduan' => '5',

        // jam kantor operator (hari ISO: 1 = Senin … 7 = Minggu); hari libur nasional otomatis dilewati
        'kpi_kantor_mulai' => '08:00',
        'kpi_kantor_selesai' => '16:00',
        'kpi_kantor_hari' => '1,2,3,4,5,6',

        // KPI operator (bobot komponen ada di Skema KPI)
        'kpi_op_target_gangguan' => '30', // menit jam kantor sejak pelanggan terdeteksi down
        'kpi_op_target_tiket' => '60', // menit jam kantor sejak tiket dicatat sampai dibuatkan / ditautkan WO atau ditutup
        'kpi_op_kurang_telat' => '1',
        'kpi_op_kurang_terlewat' => '2', // gangguan / tiket yang tidak ditindak sama sekali, dibagi ke operator piket
        'kpi_op_kurang_tutup_ulang' => '2', // tiket ditutup tanpa WO lalu dibuka kembali
        'kpi_op_bonus_luar_kantor' => '1',

        // pemantau jaringan
        'kpi_pantau_router_menit' => '15', // router tidak terlihat sekian menit = tidak terpantau
        'kpi_pantau_massal' => '5', // kabari admin bila sekian pelanggan baru down di satu router
        'kpi_pantau_kecuali_suspend' => '1', // layanan suspend / terisolir di Billing tidak dicatat gangguan
        'kpi_pantau_kecuali_profile' => null, // profile PPP dikecualikan, dipisah koma
        'kpi_pantau_kecuali_paket' => null, // nama paket dikecualikan, dipisah koma

        // notifikasi Telegram gangguan ke operator piket yang sedang shift (Tahap 5b)
        'kpi_notif_gangguan' => '1',
        'kpi_notif_ingat_persen' => '70', // pengingat saat waktu kerja sudah sekian % target; 0 = mati

        // pengingat jadwal kerja esok hari ke Telegram staf berjadwal (Tahap 5c); kosong = mati
        'kpi_jadwal_ingat_jam' => '18:00',

        // jadwal ulang WO oleh teknisi (pelanggan tidak di rumah)
        'kpi_maks_jadwal_ulang' => '2', // per WO; di atas itu hanya admin (ubah jadwal WO)

        // pengingat WO belum diambil ke semua pemegang izin Work Order (hanya di jam ini); 0 menit = mati
        'kpi_wo_ingat_menit' => '30',
        'kpi_wo_ingat_ulang' => '30', // ulangi tiap sekian menit selama belum diambil; 0 = sekali saja
        'kpi_wo_ingat_mulai' => '08:00',
        'kpi_wo_ingat_selesai' => '21:00',

        // garansi perbaikan: keluhan berulang ≤ N hari setelah WO selesai mengurangi KPI teknisi WO lama (0 = mati)
        'kpi_garansi_hari' => '14',
        'kpi_kurang_garansi' => '3',

        // disiplin status WO (pengingat saat batas, catatan KPI saat batas + toleransi); 0 = mati
        'kpi_batas_mulai_menit' => '120', // diambil → "Mulai" (menit jam kerja, dari jadwal bila lebih lambat)
        'kpi_batas_kerja_persen' => '200', // "Mulai" → Selesai / Tunda: persen durasi standar jenis pekerjaan
        'kpi_batas_laporan_jam' => '24', // WO selesai → laporan dikirim (jam dinding)
        'kpi_batas_toleransi_persen' => '50',
        'kpi_sekaligus_menit' => '5', // mulai → selesai lebih cepat dari ini = status dibuat sekaligus
        'kpi_gps_radius_m' => '500', // jarak maks dari titik pelanggan / WO saat Mulai & Selesai; 0 = lokasi hanya dicatat
        'kpi_kurang_telat_mulai' => '1',
        'kpi_kurang_lama_kerja' => '1',
        'kpi_kurang_sekaligus' => '2',
        'kpi_kurang_lokasi' => '1',
        'kpi_kurang_laporan' => '1',

        // KPI kehadiran (absensi tahap A5): dinilai hanya bila skema memuat komponen kehadiran / ketepatan
        'kpi_absen_toleransi_menit' => '10', // telat absen di bawah ini tidak dihitung telat KPI
        'kpi_absen_kurang_telat' => '1', // per kejadian telat
        'kpi_absen_kurang_telat_menit' => '0.1', // per menit lewat toleransi
        'kpi_absen_kurang_telat_ringan' => '0.5', // izin telat disetujui dengan potongan ringan
        'kpi_absen_kurang_alpa' => '5', // per hari tidak hadir
        'kpi_absen_kurang_lupa_pulang' => '0.5',
        'kpi_absen_kurang_pulang_cepat' => '0.5', // 0 = mati
        'kpi_absen_bonus_awal' => '0.5', // per hari datang lebih awal (di dalam batas bonus periode)
        'kpi_absen_awal_min' => '10', // rentang menit lebih awal yang dapat bonus
        'kpi_absen_awal_maks' => '30',
        'kpi_absen_bonus_awal_maks' => '5',
        'kpi_absen_bonus_urgensi' => '3', // per kejadian urgensi, di luar batas bonus periode
        // tutup otomatis WO & tiket terbengkalai (TutupOtomatis); saklar bawaan mati = perilaku lama
        'kpi_tutup_otomatis_aktif' => '0',
        'kpi_tutup_kerja_jam' => '12', // WO sedang dikerjakan (status tertunda tidak dihitung)
        'kpi_tutup_tunda_jam' => '24', // WO tertunda, sejak ditunda (atau sejak jadwal baru bila lebih lambat)
        'kpi_tutup_baru_jam' => '36', // WO belum diambil
        'kpi_tutup_tiket_jam' => '36', // tiket terbuka tanpa WO
        'kpi_tutup_ingat_jam' => '6,3,1', // peringatan sekian jam sebelum ditutup
        'kpi_kurang_tutup_kerja' => '2', // teknisi
        'kpi_kurang_tutup_tunda' => '2', // teknisi
        'kpi_op_kurang_wo_terlantar' => '2', // admin pembuat WO
        'kpi_op_kurang_tiket_terlantar' => '1', // admin pencatat tiket
    ];

    /** Kunci yang bukan angka biasa. */
    public const ATURAN_KHUSUS = [
        'kpi_mulai_periode' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        'kpi_kantor_mulai' => ['required', 'date_format:H:i'],
        'kpi_kantor_selesai' => ['required', 'date_format:H:i'],
        'kpi_kantor_hari' => ['required', 'regex:/^[1-7](,[1-7])*$/'],
        'kpi_persen_helper' => ['required', 'numeric', 'min:0', 'max:100'],
        'kpi_pantau_kecuali_suspend' => ['required', 'in:0,1'],
        'kpi_pantau_kecuali_profile' => ['nullable', 'string', 'max:1000'],
        'kpi_pantau_kecuali_paket' => ['nullable', 'string', 'max:1000'],
        'kpi_maks_jadwal_ulang' => ['required', 'integer', 'min:0', 'max:20'],
        'kpi_notif_gangguan' => ['required', 'in:0,1'],
        'kpi_notif_ingat_persen' => ['required', 'integer', 'min:0', 'max:100'],
        'kpi_jadwal_ingat_jam' => ['nullable', 'date_format:H:i'],
        'kpi_wo_ingat_menit' => ['required', 'integer', 'min:0', 'max:1440'],
        'kpi_wo_ingat_ulang' => ['required', 'integer', 'min:0', 'max:1440'],
        'kpi_wo_ingat_mulai' => ['required', 'date_format:H:i'],
        'kpi_wo_ingat_selesai' => ['required', 'date_format:H:i'],
        'kpi_garansi_hari' => ['required', 'integer', 'min:0', 'max:180'],
        'kpi_batas_mulai_menit' => ['required', 'integer', 'min:0', 'max:2880'],
        'kpi_batas_kerja_persen' => ['required', 'integer', 'min:0', 'max:1000'],
        'kpi_batas_laporan_jam' => ['required', 'integer', 'min:0', 'max:240'],
        'kpi_batas_toleransi_persen' => ['required', 'integer', 'min:0', 'max:500'],
        'kpi_sekaligus_menit' => ['required', 'integer', 'min:0', 'max:240'],
        'kpi_gps_radius_m' => ['required', 'integer', 'min:0', 'max:50000'],
        'kpi_tutup_otomatis_aktif' => ['sometimes', 'required', 'in:0,1'],
        'kpi_tutup_kerja_jam' => ['sometimes', 'required', 'integer', 'min:0', 'max:720'],
        'kpi_tutup_tunda_jam' => ['sometimes', 'required', 'integer', 'min:0', 'max:720'],
        'kpi_tutup_baru_jam' => ['sometimes', 'required', 'integer', 'min:0', 'max:720'],
        'kpi_tutup_tiket_jam' => ['sometimes', 'required', 'integer', 'min:0', 'max:720'],
        'kpi_tutup_ingat_jam' => ['sometimes', 'nullable', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
        'kpi_kurang_tutup_kerja' => ['sometimes', 'required', 'numeric', 'min:0', 'max:100'],
        'kpi_kurang_tutup_tunda' => ['sometimes', 'required', 'numeric', 'min:0', 'max:100'],
        'kpi_op_kurang_wo_terlantar' => ['sometimes', 'required', 'numeric', 'min:0', 'max:100'],
        'kpi_op_kurang_tiket_terlantar' => ['sometimes', 'required', 'numeric', 'min:0', 'max:100'],
    ];

    public const LABEL = [
        'kpi_garansi_hari' => 'Masa garansi perbaikan (hari)',
        'kpi_kurang_garansi' => 'Pengurangan keluhan berulang (per WO, dibagi porsi)',
        'kpi_batas_mulai_menit' => 'Batas diambil → Mulai (menit jam kerja)',
        'kpi_batas_kerja_persen' => 'Batas Mulai → Selesai/Tunda (% durasi standar jenis)',
        'kpi_batas_laporan_jam' => 'Batas WO selesai → laporan dikirim (jam)',
        'kpi_batas_toleransi_persen' => 'Toleransi setelah pengingat sebelum tercatat (%)',
        'kpi_sekaligus_menit' => 'Mulai → Selesai kurang dari (menit) = status sekaligus',
        'kpi_gps_radius_m' => 'Radius lokasi Mulai/Selesai (meter)',
        'kpi_kurang_telat_mulai' => 'Pengurangan terlambat mulai',
        'kpi_kurang_lama_kerja' => 'Pengurangan status tidak diperbarui',
        'kpi_kurang_sekaligus' => 'Pengurangan status dibuat sekaligus',
        'kpi_kurang_lokasi' => 'Pengurangan di luar lokasi / tanpa GPS',
        'kpi_kurang_laporan' => 'Pengurangan laporan terlambat',
        'kpi_rupiah_per_poin' => 'Rupiah per poin KPI',
        'kpi_mulai_periode' => 'Mulai berlaku periode',
        'kpi_bonus_luar_jam' => 'Bonus per ambil di luar jam kerja',
        'kpi_bonus_maks' => 'Bonus maksimal per periode',
        'kpi_target_urgen' => 'Target ambil WO urgen (menit)',
        'kpi_target_massal' => 'Target ambil WO massal (menit)',
        'kpi_target_diutamakan' => 'Target ambil WO diutamakan (menit)',
        'kpi_target_lain' => 'Target ambil WO lain (menit)',
        'kpi_kurang_telat' => 'Pengurangan telat ambil',
        'kpi_kurang_telat_urgen' => 'Pengurangan telat ambil WO urgen',
        'kpi_kurang_buka_ulang' => 'Pengurangan tiket dibuka kembali',
        'kpi_kurang_revisi' => 'Pengurangan laporan direvisi',
        'kpi_hari_buka_ulang' => 'Batas hari tiket dibuka kembali',
        'kpi_persen_helper' => 'Porsi helper / magang (%)',
        'kpi_kurang_aduan' => 'Pengurangan aduan mitra terbukti',
        'kpi_kantor_mulai' => 'Jam kantor mulai',
        'kpi_kantor_selesai' => 'Jam kantor selesai',
        'kpi_kantor_hari' => 'Hari kantor',
        'kpi_op_target_gangguan' => 'Target tindak pelanggan down (menit jam kantor)',
        'kpi_op_target_tiket' => 'Target tangani tiket (menit jam kantor)',
        'kpi_op_kurang_telat' => 'Pengurangan telat bertindak',
        'kpi_op_kurang_terlewat' => 'Pengurangan gangguan / tiket terlewat',
        'kpi_op_kurang_tutup_ulang' => 'Pengurangan tiket ditutup lalu dibuka kembali',
        'kpi_op_bonus_luar_kantor' => 'Bonus per tindakan di luar jam kantor',
        'kpi_pantau_router_menit' => 'Router dianggap tidak terpantau setelah (menit) — tidak dipakai lagi, ditentukan monitoring Billing',
        'kpi_pantau_massal' => 'Kabari admin bila pelanggan baru down di satu router ≥',
        'kpi_pantau_kecuali_suspend' => 'Lewati pelanggan suspend / terisolir di Billing (monitoring Billing sudah tidak memantaunya)',
        'kpi_pantau_kecuali_profile' => 'Profile PPP yang dikecualikan',
        'kpi_pantau_kecuali_paket' => 'Paket yang dikecualikan',
        'kpi_maks_jadwal_ulang' => 'Maksimal jadwal ulang WO oleh teknisi (per WO)',
        'kpi_notif_gangguan' => 'Kirim gangguan baru ke operator lewat Telegram',
        'kpi_notif_ingat_persen' => 'Pengingat bila belum ditindak setelah (% target)',
        'kpi_jadwal_ingat_jam' => 'Kirim pengingat jadwal esok hari pada jam',
        'kpi_wo_ingat_menit' => 'Ingatkan bila WO belum diambil setelah (menit)',
        'kpi_wo_ingat_ulang' => 'Ulangi pengingat tiap (menit)',
        'kpi_wo_ingat_mulai' => 'Pengingat aktif mulai jam',
        'kpi_wo_ingat_selesai' => 'Pengingat aktif sampai jam',
        'kpi_absen_toleransi_menit' => 'Toleransi telat absen untuk KPI (menit)',
        'kpi_absen_kurang_telat' => 'Pengurangan per kejadian telat absen',
        'kpi_absen_kurang_telat_menit' => 'Pengurangan per menit telat (lewat toleransi)',
        'kpi_absen_kurang_telat_ringan' => 'Pengurangan izin telat potongan ringan',
        'kpi_absen_kurang_alpa' => 'Pengurangan per hari tidak hadir',
        'kpi_absen_kurang_lupa_pulang' => 'Pengurangan lupa absen pulang',
        'kpi_absen_kurang_pulang_cepat' => 'Pengurangan pulang cepat',
        'kpi_absen_bonus_awal' => 'Bonus per hari datang lebih awal',
        'kpi_absen_awal_min' => 'Bonus awal: datang minimal (menit sebelum shift)',
        'kpi_absen_awal_maks' => 'Bonus awal: datang maksimal (menit sebelum shift)',
        'kpi_absen_bonus_awal_maks' => 'Bonus datang awal maksimal per periode',
        'kpi_absen_bonus_urgensi' => 'Bonus per urgensi (di luar batas bonus)',
        'kpi_tutup_otomatis_aktif' => 'Tutup otomatis WO & tiket terbengkalai',
        'kpi_tutup_kerja_jam' => 'WO sedang dikerjakan ditutup setelah (jam, 0 = mati)',
        'kpi_tutup_tunda_jam' => 'WO tertunda ditutup setelah (jam sejak ditunda, 0 = mati)',
        'kpi_tutup_baru_jam' => 'WO belum diambil dibatalkan setelah (jam, 0 = mati)',
        'kpi_tutup_tiket_jam' => 'Tiket terbuka tanpa WO ditutup setelah (jam, 0 = mati)',
        'kpi_tutup_ingat_jam' => 'Peringatan sebelum ditutup (jam, pisahkan koma)',
        'kpi_kurang_tutup_kerja' => 'Pengurangan teknisi: WO dikerjakan ditutup otomatis',
        'kpi_kurang_tutup_tunda' => 'Pengurangan teknisi: WO tertunda ditutup otomatis',
        'kpi_op_kurang_wo_terlantar' => 'Pengurangan admin pembuat: WO belum diambil dibatalkan otomatis',
        'kpi_op_kurang_tiket_terlantar' => 'Pengurangan admin pencatat: tiket ditutup otomatis',
    ];

    /** Daftar dipisah koma / baris baru → huruf kecil, tanpa duplikat. */
    public static function daftar(string $kunci): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($x) => mb_strtolower(trim($x)), preg_split('/[,\n]+/', (string) self::get($kunci))))));
    }

    private static ?array $cache = null;

    public static function semua(): array
    {
        if (self::$cache === null) {
            $tersimpan = [];
            try {
                $tersimpan = Pengaturan::where('kunci', 'like', 'kpi\_%')->pluck('nilai', 'kunci')->all();
            } catch (\Throwable $e) {
                Log::warning('Pengaturan KPI belum siap, memakai default: ' . $e->getMessage());
            }
            self::$cache = array_merge(self::DEFAULTS, array_intersect_key($tersimpan, self::DEFAULTS));
        }

        return self::$cache;
    }

    public static function get(string $kunci)
    {
        return self::semua()[$kunci] ?? null;
    }

    public static function angka(string $kunci): float
    {
        return (float) (self::get($kunci) ?? 0);
    }

    public static function simpan(array $data, $userId = null): void
    {
        foreach ($data as $kunci => $nilai) {
            if (array_key_exists($kunci, self::DEFAULTS)) {
                Pengaturan::updateOrCreate(['kunci' => $kunci], ['nilai' => $nilai, 'diubah_oleh' => $userId]);
            }
        }
        self::$cache = null;
    }

    public static function resetCache(): void
    {
        self::$cache = null;
    }
}

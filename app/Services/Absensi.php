<?php

namespace App\Services;

use App\Models\AbsenArea;
use App\Models\Absensi as AbsensiModel;
use App\Models\Pengaturan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Absensi karyawan tahap A1 (docs/RANCANGAN-ABSENSI.md): absen masuk / pulang dengan selfie + GPS,
 * terhubung ke jadwal shift (JadwalKerja). Jadwal rencana tidak ditimpa: jam shift disalin ke baris absensi.
 *
 * - Waktu yang dipakai selalu waktu server.
 * - Di luar area kerja, lokasi tidak tersedia / lemah, atau foto bukan dari kamera langsung = "menunggu persetujuan"
 *   (admin Skytama, atau admin magang untuk anak magang).
 * - Saklar absen_aktif mati secara default; selama mati, halaman absen staf tidak tersedia.
 */
class Absensi
{
    public const DEFAULTS = [
        'absen_aktif' => '0',
        'absen_mulai' => null, // tanggal saklar pertama kali dinyalakan (Y-m-d)
        'absen_toleransi_menit' => '10',
        'absen_awal_min' => '10', // datang sekian menit sebelum shift = "lebih awal"
        'absen_buka_menit' => '120', // absen masuk dibuka sekian menit sebelum shift
        'absen_batas_pulang_jam' => '6', // absen pulang masih diterima sampai sekian jam setelah shift selesai
        'absen_akurasi_maks_m' => '100', // akurasi GPS lebih buruk dari ini = menunggu persetujuan
        'absen_tanpa_jadwal' => '0', // 1 = pengguna tanpa jadwal ikut absen dengan jam kantor bawaan
        // tahap A2: pencocokan wajah
        'absen_wajah_aktif' => '0',
        'absen_wajah_ambang' => '0.5', // jarak ciri wajah terbesar yang dianggap cocok (makin kecil makin ketat)
        'absen_wajah_berlaku_hari' => '90', // wajib daftar ulang wajah setelah sekian hari
        'absen_wajah_ingat_hari' => '14', // pengingat daftar ulang muncul sekian hari sebelum kedaluwarsa
        'absen_foto_simpan_hari' => '60', // selfie absen dihapus setelah sekian hari (catatan absen tetap)
        // tahap A3: izin telat
        'absen_maks_izin_telat' => '3', // batas izin telat yang diajukan staf per bulan (izin lewat telepon oleh admin tidak dibatasi)
        // tahap A4: pengingat (absen:jalankan tiap menit) & sapaan web
        'absen_ingat_menit' => '15', // peringatan segera absen sekian menit sebelum shift (0 = mati)
        'absen_tegur_aktif' => '1', // teguran saat lewat toleransi tanpa absen
        'absen_sapaan_pagi_menit' => '60', // sapaan pagi muncul sekian menit sebelum shift
        'absen_sapaan_pagi' => '1',
        'absen_sapaan_tepat' => '1',
        'absen_sapaan_awal' => '1',
        'absen_sapaan_sakit' => '1',
        'absen_sapaan_izin' => '1',
        'absen_sapaan_kembali' => '1',
        'absen_sapaan_izin_telat' => '1',
        'absen_arahkan' => '1', // buka web saat absen masuk dibuka & belum absen: arahkan ke Absen Saya (bisa dilewati)
    ];

    public const LABEL = [
        'absen_aktif' => 'Absensi aktif',
        'absen_toleransi_menit' => 'Toleransi telat (menit)',
        'absen_awal_min' => 'Disebut "lebih awal" bila datang minimal (menit sebelum shift)',
        'absen_buka_menit' => 'Absen masuk dibuka (menit sebelum shift)',
        'absen_batas_pulang_jam' => 'Batas absen pulang (jam setelah shift selesai)',
        'absen_akurasi_maks_m' => 'Akurasi GPS terburuk yang diterima (meter)',
        'absen_tanpa_jadwal' => 'Pengguna tanpa jadwal ikut absen (jam kantor bawaan)',
        'absen_wajah_aktif' => 'Pencocokan wajah + cek gerak (kedip / toleh) aktif',
        'absen_wajah_ambang' => 'Ambang kecocokan wajah (0,30–0,80; makin kecil makin ketat)',
        'absen_wajah_berlaku_hari' => 'Daftar ulang wajah tiap (hari)',
        'absen_wajah_ingat_hari' => 'Pengingat daftar ulang (hari sebelum kedaluwarsa)',
        'absen_foto_simpan_hari' => 'Simpan selfie absen selama (hari)',
        'absen_maks_izin_telat' => 'Batas izin telat yang diajukan staf per bulan',
        'absen_ingat_menit' => 'Peringatan segera absen (menit sebelum shift, 0 = mati)',
        'absen_tegur_aktif' => 'Teguran saat lewat toleransi dan belum absen',
        'absen_sapaan_pagi_menit' => 'Sapaan pagi muncul (menit sebelum shift)',
        'absen_arahkan' => 'Arahkan staf ke Absen Saya saat membuka web bila belum absen masuk',
    ];

    /** Kelonggaran jarak karena akurasi GPS, paling banyak sekian meter. */
    public const BONUS_AKURASI_MAKS = 50;

    private static ?array $cache = null;

    private static ?bool $siap = null;

    public static function siap(): bool
    {
        try {
            return self::$siap ??= Schema::hasTable('absensi') && Schema::hasTable('absen_area');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function reset(): void
    {
        self::$cache = null;
        self::$siap = null;
        AbsenWajah::reset();
        IzinAbsen::reset();
        CatatanAbsen::reset();
        PushWeb::reset();
        SapaanAbsen::reset();
    }

    // ================================================================ pengaturan

    public static function semua(): array
    {
        if (self::$cache === null) {
            $tersimpan = [];
            try {
                $tersimpan = Pengaturan::where('kunci', 'like', 'absen\_%')->pluck('nilai', 'kunci')->all();
            } catch (\Throwable $e) {
                Log::warning('Pengaturan absensi belum siap: ' . $e->getMessage());
            }
            self::$cache = array_merge(self::DEFAULTS, array_intersect_key($tersimpan, self::DEFAULTS));
        }

        return self::$cache;
    }

    public static function get(string $kunci)
    {
        return self::semua()[$kunci] ?? null;
    }

    public static function angka(string $kunci): int
    {
        return (int) (self::get($kunci) ?? 0);
    }

    public static function simpan(array $data, $oleh = null): void
    {
        if (($data['absen_aktif'] ?? null) === '1' && ! self::get('absen_mulai')) {
            $data['absen_mulai'] = today()->toDateString();
        }
        foreach ($data as $kunci => $nilai) {
            if (array_key_exists($kunci, self::DEFAULTS)) {
                Pengaturan::updateOrCreate(['kunci' => $kunci], ['nilai' => $nilai, 'diubah_oleh' => $oleh]);
            }
        }
        self::$cache = null;
    }

    /** Saklar utama: tabel siap dan admin sudah menyalakan absensi. */
    public static function aktif(): bool
    {
        return self::siap() && self::get('absen_aktif') === '1';
    }

    // ================================================================ siapa & kapan

    public static function divisi(int $uid): string
    {
        return DivisiMagang::siap() && DivisiMagang::adalahAnggota($uid) ? 'magang' : 'skytama';
    }

    /** Pengguna ini wajib / boleh absen (punya jadwal kerja, atau saklar tanpa-jadwal menyala). */
    public static function wajib(int $uid): bool
    {
        return JadwalKerja::punyaJadwal($uid) || self::get('absen_tanpa_jadwal') === '1';
    }

    /** Pengguna aktif yang wajib absen di satu lingkup (skytama / magang). */
    public static function wajibDalam(string $lingkup): Collection
    {
        $ids = User::aktif()->where('role', '!=', 'mitra')->pluck('id')->map(fn ($x) => (int) $x)->all();
        $ids = DivisiMagang::siap() ? DivisiMagang::saring($ids, $lingkup) : ($lingkup === 'magang' ? [] : $ids);
        $ids = array_values(array_filter($ids, fn ($id) => self::wajib($id)));

        return User::whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'role']);
    }

    /**
     * Jadwal satu pengguna pada satu tanggal.
     *
     * @return array{kerja: bool, status: string, mulai: ?Carbon, selesai: ?Carbon, label: string}|null null = tidak wajib absen
     */
    public static function jadwalHari(int $uid, Carbon $d): ?array
    {
        $d0 = $d->copy()->startOfDay();
        if (JadwalKerja::punyaJadwal($uid)) {
            $r = JadwalKerja::rincianHari($uid, $d0);
            if (! $r) {
                return null;
            }
            if ($r['status'] !== 'kerja' || ! $r['mulai'] || ! $r['selesai']) {
                $status = $r['status'] === 'kerja' ? 'libur' : $r['status'];

                return ['kerja' => false, 'status' => $status, 'mulai' => null, 'selesai' => null,
                    'label' => ($r['sumber'] ?? null) === 'hari_libur' ? 'Libur nasional' : ucfirst($status)];
            }
            $nama = $r['shift'] ? $r['shift']->nama . ' ' : '';

            return ['kerja' => true, 'status' => 'kerja', 'mulai' => $r['mulai']->copy(), 'selesai' => $r['selesai']->copy(),
                'label' => $nama . $r['mulai']->format('H:i') . '–' . $r['selesai']->format('H:i')];
        }
        if (self::get('absen_tanpa_jadwal') !== '1') {
            return null;
        }
        foreach (JadwalKerja::rentang($uid, $d0, $d0->copy()->endOfDay()) as [$a, $b]) {
            if ($a->gt($d0)) {
                return ['kerja' => true, 'status' => 'kerja', 'mulai' => $a->copy(), 'selesai' => $b->copy(),
                    'label' => 'Jam kantor ' . $a->format('H:i') . '–' . $b->format('H:i')];
            }
        }

        return ['kerja' => false, 'status' => 'libur', 'mulai' => null, 'selesai' => null, 'label' => 'Libur'];
    }

    /**
     * Apa yang bisa dilakukan pengguna sekarang.
     *
     * @return array{aksi: string, tanggal: ?Carbon, jadwal: ?array, absen: ?AbsensiModel, berikut: ?array}
     *   aksi: masuk | pulang | selesai | tunggu (belum dibuka / tidak ada shift)
     *   ulang: masuk | pulang | null — absen yang masih menunggu persetujuan (mis. wajah tidak cocok karena kendala
     *   kamera) boleh diulang staf; percobaan baru menggantikan yang lama. Absen yang ditolak admin langsung bisa diulang.
     */
    public static function keadaan(int $uid, ?Carbon $t = null): array
    {
        $t ??= now();
        $batasPulang = self::angka('absen_batas_pulang_jam');
        $terbuka = AbsensiModel::where('user_id', $uid)->whereNotNull('masuk_at')
            ->where(fn ($q) => $q->whereNull('pulang_at')->orWhere('pulang_sah', 'ditolak'))
            ->where('masuk_sah', '!=', 'ditolak')->where('tanggal', '>=', $t->copy()->subDays(2)->toDateString())
            ->orderByDesc('tanggal')->first();
        if ($terbuka && $terbuka->jadwal_selesai && $t->lte($terbuka->jadwal_selesai->copy()->addHours($batasPulang))) {
            $ulang = $terbuka->masuk_sah === 'menunggu' && ! $terbuka->pulang_at && $t->lt($terbuka->jadwal_selesai) ? 'masuk' : null;

            return ['aksi' => 'pulang', 'tanggal' => $terbuka->tanggal->copy(), 'jadwal' => self::jadwalDariBaris($terbuka),
                'absen' => $terbuka, 'berikut' => null, 'ulang' => $ulang];
        }

        $buka = self::angka('absen_buka_menit');
        $berikut = null;
        $selesai = null;
        foreach ([$t->copy()->subDay(), $t->copy(), $t->copy()->addDay()] as $d) {
            $j = self::jadwalHari($uid, $d);
            if (! $j || ! $j['kerja']) {
                continue;
            }
            $baris = AbsensiModel::where('user_id', $uid)->whereDate('tanggal', $d->toDateString())->first();
            if ($baris && $baris->masuk_at && $baris->masuk_sah !== 'ditolak') {
                if ($t->lt($j['selesai']->copy()->addHours($batasPulang))) {
                    $selesai = ['aksi' => 'selesai', 'tanggal' => $d->copy()->startOfDay(), 'jadwal' => $j, 'absen' => $baris, 'berikut' => null,
                        'ulang' => $baris->pulang_sah === 'menunggu' ? 'pulang' : null];
                }
                continue;
            }
            if ($t->gte($j['mulai']->copy()->subMinutes($buka)) && $t->lt($j['selesai'])) {
                return ['aksi' => 'masuk', 'tanggal' => $d->copy()->startOfDay(), 'jadwal' => $j, 'absen' => $baris, 'berikut' => null, 'ulang' => null];
            }
            if ($t->lt($j['mulai']) && ! $berikut) {
                $berikut = $j + ['buka' => $j['mulai']->copy()->subMinutes($buka)];
            }
        }

        return $selesai ? array_merge($selesai, ['berikut' => $berikut])
            : ['aksi' => 'tunggu', 'tanggal' => null, 'jadwal' => null, 'absen' => null, 'berikut' => $berikut, 'ulang' => null];
    }

    private static function jadwalDariBaris(AbsensiModel $a): array
    {
        return ['kerja' => true, 'status' => 'kerja', 'mulai' => $a->jadwal_mulai, 'selesai' => $a->jadwal_selesai, 'label' => (string) $a->jadwal_label];
    }

    /**
     * Status jam masuk terhadap shift.
     * Izin (tahap A3): 'telat' = tidak dianggap tidak hadir walau lewat setengah shift; 'setengah_hari' = batas masuk
     * pertengahan shift (telat dihitung dari situ) dan tidak dianggap tidak hadir.
     *
     * @return array{0: string, 1: int, 2: int} [status, menit_telat, menit_awal]
     */
    public static function statusMasuk(Carbon $t, Carbon $mulai, Carbon $selesai, ?string $izin = null): array
    {
        $setengah = intdiv($selesai->getTimestamp() - $mulai->getTimestamp(), 120);
        if ($izin === 'setengah_hari') {
            $mulai = $mulai->copy()->addMinutes($setengah);
        }
        $detik = $t->getTimestamp() - $mulai->getTimestamp();
        $telat = $detik > 0 ? intdiv($detik, 60) : 0;
        $awal = $detik < 0 && $izin !== 'setengah_hari' ? intdiv(-$detik, 60) : 0;
        if ($telat > $setengah && ! $izin) {
            $status = 'tidak_hadir';
        } elseif ($telat > self::angka('absen_toleransi_menit')) {
            $status = 'telat';
        } elseif ($awal >= max(1, self::angka('absen_awal_min'))) {
            $status = 'awal';
        } else {
            $status = 'tepat';
        }

        return [$status, $telat, $awal];
    }

    /**
     * Area kerja terdekat untuk satu divisi.
     *
     * @return array{area: ?AbsenArea, jarak: ?int, dalam: bool}
     */
    public static function cekArea(?float $lat, ?float $lng, ?int $akurasi, string $divisi): array
    {
        if ($lat === null || $lng === null) {
            return ['area' => null, 'jarak' => null, 'dalam' => false];
        }
        $terdekat = null;
        $jarak = null;
        $dalam = false;
        $longgar = min(max(0, (int) $akurasi), self::BONUS_AKURASI_MAKS);
        foreach (self::areaUntuk($divisi) as $a) {
            $m = DisiplinWorkOrder::jarak($lat, $lng, $a->lat, $a->lng);
            $masuk = $m - $longgar <= $a->radius_m;
            // utamakan area yang memuat titik, lalu yang paling dekat
            if ($terdekat === null || ($masuk && ! $dalam) || ($masuk === $dalam && $m < $jarak)) {
                $terdekat = $a;
                $jarak = $m;
                $dalam = $masuk;
            }
        }

        return ['area' => $terdekat, 'jarak' => $jarak, 'dalam' => $dalam];
    }

    /** Area aktif yang berlaku untuk satu divisi (area tanpa divisi berlaku untuk semua). */
    public static function areaUntuk(string $divisi): Collection
    {
        return AbsenArea::where('aktif', true)->where(fn ($q) => $q->whereNull('divisi')->orWhere('divisi', $divisi))->orderBy('nama')->get();
    }

    // ================================================================ mencatat

    /**
     * Catat absen masuk / pulang pengguna yang sedang login.
     *
     * @param array{lat?: ?float, lng?: ?float, akurasi?: ?int, cara: string, catatan?: ?string} $d
     *
     * @throws InvalidArgumentException pesan untuk staf
     */
    public static function catat(int $uid, string $jenis, UploadedFile $foto, array $d, ?Carbon $t = null): AbsensiModel
    {
        $t ??= now();
        $k = self::keadaan($uid, $t);
        if ($k['aksi'] !== $jenis && ($k['ulang'] ?? null) !== $jenis) {
            throw new InvalidArgumentException(match ($k['aksi']) {
                'pulang' => 'Anda sudah absen masuk. Sekarang waktunya absen pulang.',
                'masuk' => 'Anda belum absen masuk.',
                'selesai' => 'Absen shift ini sudah lengkap.',
                default => 'Belum ada shift yang bisa diabsen sekarang.',
            });
        }
        $divisi = self::divisi($uid);
        $lat = isset($d['lat']) && $d['lat'] !== '' ? (float) $d['lat'] : null;
        $lng = isset($d['lng']) && $d['lng'] !== '' ? (float) $d['lng'] : null;
        $akurasi = isset($d['akurasi']) && $d['akurasi'] !== '' ? (int) round((float) $d['akurasi']) : null;
        $area = self::cekArea($lat, $lng, $akurasi, $divisi);

        $alasan = [];
        if ($lat === null || $lng === null) {
            $alasan[] = 'lokasi tidak tersedia';
        } elseif (self::areaUntuk($divisi)->isEmpty()) {
            $alasan[] = 'belum ada area kerja';
        } elseif (! $area['dalam']) {
            $alasan[] = 'di luar area (' . self::meter($area['jarak']) . ' dari ' . $area['area']->nama . ')';
        }
        if ($akurasi !== null && $akurasi > self::angka('absen_akurasi_maks_m')) {
            $alasan[] = 'akurasi GPS lemah (±' . $akurasi . ' m)';
        }
        if (($d['cara'] ?? 'kamera') !== 'kamera') {
            $alasan[] = 'foto tidak diambil langsung dari kamera';
        }
        // tahap A2: pencocokan wajah + cek kedip (mati = perilaku A1)
        $wajah = [];
        if (AbsenWajah::aktif()) {
            try {
                $kedip = filter_var($d['kedip'] ?? false, FILTER_VALIDATE_BOOL);
                [$hasilWajah, $jarakWajah] = AbsenWajah::cocokkan($uid, AbsenWajah::bacaCiri($d['wajah'] ?? null));
                $alasan = array_merge($alasan, AbsenWajah::alasan($hasilWajah, $jarakWajah, $kedip));
                $wajah = [$jenis . '_wajah' => $hasilWajah, $jenis . '_wajah_jarak' => $jarakWajah, $jenis . '_kedip' => $kedip];
            } catch (\Throwable $e) {
                Log::warning('Pencocokan wajah gagal: ' . $e->getMessage());
                $alasan[] = 'pencocokan wajah gagal';
            }
        }

        try {
            $f = KompresFoto::kompres($foto, 720);
        } catch (InvalidArgumentException $e) {
            throw $e;
        }
        $path = 'absensi/' . $t->format('Y-m') . '/' . $uid . '-' . $k['tanggal']->format('Ymd') . '-' . $jenis . '-' . bin2hex(random_bytes(6)) . '.' . $f['ext'];
        Storage::disk('local')->put($path, $f['biner']);

        $isi = [
            $jenis . '_at' => $t->copy(),
            $jenis . '_lat' => $lat,
            $jenis . '_lng' => $lng,
            $jenis . '_akurasi' => $akurasi,
            $jenis . '_area_id' => $area['area']?->id,
            $jenis . '_jarak_m' => $area['jarak'],
            $jenis . '_foto' => $path,
            $jenis . '_cara' => ($d['cara'] ?? 'kamera') === 'kamera' ? 'kamera' : 'unggah',
            $jenis . '_sah' => $alasan ? 'menunggu' : 'sah',
            $jenis . '_alasan' => $alasan ? mb_substr(implode('; ', $alasan), 0, 255) : null,
            $jenis . '_catatan' => isset($d['catatan']) ? mb_substr(trim((string) $d['catatan']), 0, 255) ?: null : null,
            $jenis . '_putus_oleh' => null,
            $jenis . '_putus_at' => null,
            $jenis . '_catatan_putus' => null,
        ] + $wajah;
        $j = $k['jadwal'];
        $fotoLama = null;
        try {
            $baris = DB::transaction(function () use ($uid, $jenis, $k, $j, $t, $divisi, $isi, &$fotoLama) {
                $baris = AbsensiModel::where('user_id', $uid)->whereDate('tanggal', $k['tanggal']->toDateString())->lockForUpdate()->first();
                if ($jenis === 'masuk') {
                    // ditolak, atau menunggu persetujuan lalu diulang staf: percobaan baru menggantikan yang lama
                    if ($baris && $baris->masuk_at && ! in_array($baris->masuk_sah, ['ditolak', 'menunggu'], true)) {
                        throw new InvalidArgumentException('Anda sudah absen masuk.');
                    }
                    $fotoLama = $baris?->masuk_foto;
                    $izin = IzinAbsen::berlaku($uid, $k['tanggal']);
                    [$status, $telat, $awal] = self::statusMasuk($t, $j['mulai'], $j['selesai'], $izin?->jenis);
                    if (IzinAbsen::siap()) {
                        $isi['izin_id'] = $izin?->id;
                    }
                    $isi += ['user_id' => $uid, 'tanggal' => $k['tanggal']->toDateString(), 'divisi' => $divisi,
                        'jadwal_mulai' => $j['mulai'], 'jadwal_selesai' => $j['selesai'], 'jadwal_label' => mb_substr($j['label'], 0, 100),
                        'status' => $status, 'menit_telat' => $telat, 'menit_awal' => $awal];
                } else {
                    if (! $baris || ($baris->pulang_at && ! in_array($baris->pulang_sah, ['ditolak', 'menunggu'], true))) {
                        throw new InvalidArgumentException('Anda sudah absen pulang.');
                    }
                    $fotoLama = $baris->pulang_foto;
                    $sisa = $baris->jadwal_selesai ? $baris->jadwal_selesai->getTimestamp() - $t->getTimestamp() : 0;
                    $isi['menit_pulang_cepat'] = $sisa > 0 ? intdiv($sisa, 60) : 0;
                }
                if ($baris) {
                    $baris->fill($isi)->save();

                    return $baris;
                }

                return AbsensiModel::create($isi);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        if ($fotoLama && $fotoLama !== $path) {
            rescue(fn () => Storage::disk('local')->delete($fotoLama), null, false); // selfie percobaan sebelumnya
        }
        if ($alasan) {
            self::kabariMenunggu($baris, $jenis);
        }
        CatatanAbsen::sinkronAman($uid, $k['tanggal']);

        return $baris;
    }

    public static function meter(?int $m): string
    {
        if ($m === null) {
            return '-';
        }

        return $m >= 1000 ? number_format($m / 1000, 1, ',', '.') . ' km' : $m . ' m';
    }

    // ================================================================ persetujuan

    /** Setujui / tolak absen masuk atau pulang yang menunggu. Ditolak = dianggap tidak absen. */
    public static function putuskan(AbsensiModel $a, string $jenis, string $keputusan, ?string $catatan, int $oleh): void
    {
        if (! in_array($jenis, ['masuk', 'pulang'], true) || ! in_array($keputusan, ['disetujui', 'ditolak'], true)) {
            throw new InvalidArgumentException('Keputusan tidak dikenal.');
        }
        if (! $a->{$jenis . '_at'}) {
            throw new InvalidArgumentException('Belum ada absen ' . $jenis . '.');
        }
        $lama = $a->{$jenis . '_sah'};
        $a->forceFill([
            $jenis . '_sah' => $keputusan,
            $jenis . '_putus_oleh' => $oleh,
            $jenis . '_putus_at' => now(),
            $jenis . '_catatan_putus' => $catatan ? mb_substr($catatan, 0, 255) : null,
        ])->save();
        $nama = User::where('id', $a->user_id)->value('name') ?? ('#' . $a->user_id);
        Audit::catat('absensi.putuskan', $a, null, 'Absen ' . $jenis . ' ' . $nama . ' ' . $a->tanggal->format('d-m-Y') . ': ' . AbsensiModel::SAH[$keputusan],
            [$jenis . '_sah' => $lama], [$jenis . '_sah' => $keputusan]);
        $u = User::find($a->user_id, ['id', 'role']);
        $url = route(HakAkses::portal(HakAkses::peranUntuk($a->user_id, $u?->role)) === 'admin' ? 'absen-saya-admin.index' : 'absen-saya.index');
        PushWeb::catat([$a->user_id], 'absensi', 'Absen ' . $jenis . ' ' . $a->tanggal->format('d-m-Y') . ' ' . strtolower(AbsensiModel::SAH[$keputusan]),
            $catatan ?: null, $url);
        CatatanAbsen::sinkronAman((int) $a->user_id, $a->tanggal);
    }

    /** Hitung ulang status masuk (mis. setelah izin telat / setengah hari diputuskan). */
    public static function hitungUlang(AbsensiModel $a): void
    {
        if (! $a->masuk_at || ! $a->jadwal_mulai || ! $a->jadwal_selesai) {
            return;
        }
        $izin = IzinAbsen::berlaku((int) $a->user_id, $a->tanggal);
        [$status, $telat, $awal] = self::statusMasuk($a->masuk_at, $a->jadwal_mulai, $a->jadwal_selesai, $izin?->jenis);
        $a->forceFill(['status' => $status, 'menit_telat' => $telat, 'menit_awal' => $awal] + (IzinAbsen::siap() ? ['izin_id' => $izin?->id] : []))->save();
    }

    /** Admin penyetuju absensi staf Skytama (izin absen.setujui), tanpa anggota magang. */
    public static function penyetuju(): Collection
    {
        return User::aktif()->get(['id', 'name', 'role'])->filter(function ($u) {
            $kode = HakAkses::peranUntuk($u->id, $u->role);

            return ! in_array($kode, DivisiMagang::PERAN, true) && HakAkses::punya('absen.setujui', $kode);
        })->values();
    }

    private static function kabariMenunggu(AbsensiModel $a, string $jenis): void
    {
        try {
            $nama = User::where('id', $a->user_id)->value('name') ?? ('#' . $a->user_id);
            $judul = 'Absen ' . $jenis . ' ' . $nama . ' menunggu persetujuan';
            $isi = $a->{$jenis . '_alasan'};
            if ($a->divisi === 'magang') {
                $p = DivisiMagang::pengelolaAktif();
                $ids = ($p->isNotEmpty() ? $p : DivisiMagang::evaluator())->pluck('id');
                PushWeb::catat($ids, 'absensi', $judul, $isi, route('magang-absensi.index', ['tanggal' => $a->tanggal->toDateString()]));
            } else {
                PushWeb::catat(self::penyetuju()->pluck('id'), 'absensi', $judul, $isi, route('absensi.index', ['tanggal' => $a->tanggal->toDateString()]));
            }
        } catch (\Throwable $e) {
            Log::info('Notifikasi absensi gagal: ' . $e->getMessage());
        }
    }

    // ================================================================ rekap

    /**
     * Keadaan absensi satu orang pada satu tanggal.
     * keadaan: sebelum_aktif | tidak_wajib | libur | belum_mulai | belum_absen | tidak_hadir | hadir | menunggu
     * plus tanda: lupa_pulang, pulang_cepat.
     */
    public static function rekapOrang(int $uid, Carbon $d, ?AbsensiModel $a = null, ?Carbon $t = null, $izin = false): array
    {
        $t ??= now();
        $mulaiAktif = self::get('absen_mulai');
        $j = $a && $a->jadwal_mulai ? self::jadwalDariBaris($a) : self::jadwalHari($uid, $d);
        $hasil = ['jadwal' => $j, 'absen' => $a, 'keadaan' => null, 'lupa_pulang' => false, 'pulang_cepat' => false, 'izin' => null];
        if (! $j) {
            return ['keadaan' => 'tidak_wajib'] + $hasil;
        }
        if (! $j['kerja']) {
            return ['keadaan' => 'libur'] + $hasil;
        }
        if ($a && $a->masuk_at && $a->masuk_sah !== 'ditolak') {
            $hasil['keadaan'] = $a->masuk_sah === 'menunggu' ? 'menunggu' : ($a->status === 'tidak_hadir' ? 'tidak_hadir' : 'hadir');
            $batas = $j['selesai']->copy()->addHours(self::angka('absen_batas_pulang_jam'));
            $hasil['lupa_pulang'] = ! $a->pulang_at && $t->gt($batas);
            $hasil['pulang_cepat'] = $a->pulang_at && $a->menit_pulang_cepat > 0 && $a->pulang_sah !== 'ditolak';

            return $hasil;
        }
        if ($mulaiAktif && $d->toDateString() < $mulaiAktif) {
            return ['keadaan' => 'sebelum_aktif'] + $hasil;
        }
        if ($t->lt($j['mulai'])) {
            return ['keadaan' => 'belum_mulai'] + $hasil;
        }
        $setengah = $j['mulai']->copy()->addSeconds(intdiv($j['selesai']->getTimestamp() - $j['mulai']->getTimestamp(), 2));
        if ($izin === false) {
            $izin = IzinAbsen::berlaku($uid, $d);
        }
        $hasil['izin'] = $izin;
        if ($izin && $t->lt($j['selesai'])) {
            return ['keadaan' => 'izin'] + $hasil; // izin telat / setengah hari: belum dianggap tidak hadir sampai shift selesai
        }

        return ['keadaan' => $t->lte($setengah) ? 'belum_absen' : 'tidak_hadir'] + $hasil;
    }

    /** Rekap satu tanggal untuk banyak orang. @return array<int, array> kunci user_id */
    public static function rekapHari(Collection $pengguna, Carbon $d, ?Carbon $t = null): array
    {
        $baris = AbsensiModel::whereDate('tanggal', $d->toDateString())->whereIn('user_id', $pengguna->pluck('id'))->get()->keyBy('user_id');
        $izin = IzinAbsen::peta($pengguna->pluck('id')->all(), $d, $d);
        $hasil = [];
        foreach ($pengguna as $u) {
            $hasil[$u->id] = self::rekapOrang((int) $u->id, $d, $baris[$u->id] ?? null, $t, $izin[$u->id][$d->toDateString()] ?? null);
        }

        return $hasil;
    }

    /**
     * Ringkasan satu bulan per orang.
     *
     * @return array<int, array{hadir: int, awal: int, tepat: int, telat: int, menit_telat: int, tidak_hadir: int, menunggu: int, lupa_pulang: int, pulang_cepat: int, wajib: int}>
     */
    public static function rekapBulan(Collection $pengguna, Carbon $bulan, ?Carbon $t = null): array
    {
        $t ??= now();
        $awal = $bulan->copy()->startOfMonth();
        $akhir = $bulan->copy()->endOfMonth()->startOfDay();
        if ($akhir->gt($t)) {
            $akhir = $t->copy()->startOfDay();
        }
        $semua = AbsensiModel::whereBetween('tanggal', [$awal->toDateString(), $bulan->copy()->endOfMonth()->toDateString()])
            ->whereIn('user_id', $pengguna->pluck('id'))->get()->groupBy('user_id')
            ->map(fn ($x) => $x->keyBy(fn ($a) => $a->tanggal->toDateString()));
        $toleransi = self::angka('absen_toleransi_menit');
        $izin = IzinAbsen::peta($pengguna->pluck('id')->all(), $awal, $bulan->copy()->endOfMonth());
        $hasil = [];
        foreach ($pengguna as $u) {
            $r = array_fill_keys(['hadir', 'awal', 'tepat', 'telat', 'menit_telat', 'tidak_hadir', 'menunggu', 'lupa_pulang', 'pulang_cepat', 'wajib'], 0);
            for ($d = $awal->copy(); $d->lte($akhir); $d->addDay()) {
                $x = self::rekapOrang((int) $u->id, $d, $semua[$u->id][$d->toDateString()] ?? null, $t, $izin[$u->id][$d->toDateString()] ?? null);
                if (in_array($x['keadaan'], ['tidak_wajib', 'libur', 'sebelum_aktif', 'belum_mulai', 'izin'], true)) {
                    continue;
                }
                $r['wajib']++;
                if ($x['keadaan'] === 'tidak_hadir') {
                    $r['tidak_hadir']++;
                } elseif ($x['keadaan'] === 'menunggu') {
                    $r['menunggu']++;
                } elseif ($x['keadaan'] === 'hadir') {
                    $r['hadir']++;
                    $s = $x['absen']->status;
                    if (isset($r[$s])) {
                        $r[$s]++;
                    }
                    if ($s === 'telat') {
                        $r['menit_telat'] += max(0, $x['absen']->menit_telat - $toleransi);
                    }
                }
                $r['lupa_pulang'] += $x['lupa_pulang'] ? 1 : 0;
                $r['pulang_cepat'] += $x['pulang_cepat'] ? 1 : 0;
            }
            $hasil[$u->id] = $r;
        }

        return $hasil;
    }
}

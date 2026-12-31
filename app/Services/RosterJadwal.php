<?php

namespace App\Services;

use App\Models\JadwalKerjaTanggal;
use App\Models\PengajuanIzin;
use App\Models\ShiftKerja;
use App\Models\User;
use App\Services\Kpi\HitungKpi;
use App\Services\Kpi\PengaturanKpi;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Pengisian jadwal kerja per tanggal yang mudah (Tahap 5c): kalender (atur satu tanggal untuk banyak orang),
 * batch rentang tanggal, impor / ekspor CSV untuk Excel, dan pengajuan cuti / izin / sakit.
 *
 * Nilai satu sel: 'shift:ID' (kerja shift), 'libur' | 'cuti' | 'izin' | 'sakit', atau 'pola' (kembali ke jadwal tetap).
 * Nilai yang sama dengan jadwal tetap tidak disimpan (baris per tanggal dihapus), supaya tabel tetap ringkas.
 * Baris dari absensi / pengajuan yang disetujui terkunci: tidak ditimpa pengisian admin.
 */
class RosterJadwal
{
    public const STATUS_BUKAN_KERJA = ['libur', 'cuti', 'izin', 'sakit'];

    public const HURUF = ['L' => 'libur', 'C' => 'cuti', 'I' => 'izin', 'S' => 'sakit', '-' => 'pola'];

    /** @var array<int, array<string, string>> perubahan untuk notifikasi: uid => [tanggal => nilai] */
    private static array $berubah = [];

    /**
     * Atur satu pengguna pada satu tanggal. Mengembalikan 'ubah' | 'sama' | 'kunci'.
     */
    public static function atur(int $uid, Carbon $tgl, string $nilai, ?string $catatan = null): string
    {
        $tgl = $tgl->copy()->startOfDay();
        $nilai = self::normal($nilai);
        $ada = JadwalKerjaTanggal::where('user_id', $uid)->whereDate('tanggal', $tgl->toDateString())->first();
        if ($ada && in_array($ada->sumber, ['absensi', 'pengajuan'], true)) {
            return 'kunci';
        }
        $pola = JadwalKerja::punyaJadwal($uid) ? JadwalKerja::nilaiPola($uid, $tgl) : 'libur';
        // "kosong" = belum ada isian tanggal itu dan tidak ada jadwal tetap di hari itu: isian baru, bukan perubahan → tanpa notifikasi
        $kosong = ! $ada && ! JadwalKerja::adaPola($uid, $tgl->dayOfWeekIso);
        $sebelum = $ada ? ($ada->status === 'kerja' ? ($ada->shift_kerja_id ? 'shift:' . $ada->shift_kerja_id : 'jam') : $ada->status) : $pola;
        JadwalKantor::sebelumDiubah($uid, $tgl, $nilai, $sebelum);

        if ($nilai === 'pola' || $nilai === $pola) {
            if (! $ada) {
                return 'sama';
            }
            $ada->delete();
        } else {
            $isi = str_starts_with($nilai, 'shift:')
                ? ['status' => 'kerja', 'shift_kerja_id' => (int) substr($nilai, 6)]
                : ['status' => $nilai, 'shift_kerja_id' => null];
            $isi += ['mulai_at' => null, 'selesai_at' => null, 'sumber' => 'admin', 'catatan' => $catatan ? mb_substr($catatan, 0, 255) : ($ada->catatan ?? null),
                'diubah_oleh' => session('user_id')];
            if ($ada && $ada->status === $isi['status'] && (int) $ada->shift_kerja_id === (int) $isi['shift_kerja_id'] && ! $ada->mulai_at) {
                return 'sama';
            }
            $ada ? $ada->update($isi) : JadwalKerjaTanggal::create($isi + ['user_id' => $uid, 'tanggal' => $tgl->toDateString()]);
        }
        JadwalKerja::reset();
        $baru = $nilai === 'pola' ? $pola : $nilai;
        if ($baru !== $sebelum && ! $kosong) {
            self::$berubah[$uid][$tgl->toDateString()] = $baru;
        }

        return 'ubah';
    }

    /**
     * Isi rentang tanggal untuk beberapa pengguna (hari ISO yang dipilih saja).
     *
     * @return array{ubah: int, kunci: int}
     */
    public static function batch(array $uids, Carbon $dari, Carbon $sampai, array $hari, string $nilai, ?string $catatan = null): array
    {
        if ($sampai->lt($dari)) {
            throw new InvalidArgumentException('Tanggal selesai harus setelah tanggal mulai.');
        }
        if ($dari->diffInDays($sampai) > 92) {
            throw new InvalidArgumentException('Rentang paling lama 3 bulan sekali isi.');
        }
        $hari = array_map('intval', $hari ?: [1, 2, 3, 4, 5, 6, 7]);
        $hasil = ['ubah' => 0, 'kunci' => 0];
        DB::transaction(function () use ($uids, $dari, $sampai, $hari, $nilai, $catatan, &$hasil) {
            foreach (CarbonPeriod::create($dari->copy()->startOfDay(), $sampai->copy()->startOfDay()) as $d) {
                if (! in_array($d->dayOfWeekIso, $hari, true)) {
                    continue;
                }
                foreach (array_unique(array_map('intval', $uids)) as $uid) {
                    $r = self::atur($uid, $d, $nilai, $catatan);
                    if ($r !== 'sama') {
                        $hasil[$r]++;
                    }
                }
            }
        });

        return $hasil;
    }

    /**
     * Mode isi cepat kalender: beberapa orang × tanggal-tanggal yang diklik admin.
     *
     * @return array{ubah: int, kunci: int}
     */
    public static function isiTanggal(array $uids, array $tanggal, string $nilai, ?string $catatan = null): array
    {
        $hasil = ['ubah' => 0, 'kunci' => 0];
        DB::transaction(function () use ($uids, $tanggal, $nilai, $catatan, &$hasil) {
            foreach (array_unique($tanggal) as $t) {
                foreach (array_unique(array_map('intval', $uids)) as $uid) {
                    $r = self::atur($uid, Carbon::parse($t), $nilai, $catatan);
                    if ($r !== 'sama') {
                        $hasil[$r]++;
                    }
                }
            }
        });

        return $hasil;
    }

    /**
     * Isi kalender satu bulan: tanggal => uid => ringkasan (untuk tampilan admin & Jadwal Saya).
     *
     * @return array<string, array<int, array{nilai: string, status: string, label: string, jam: string, sumber: string, terkunci: bool, catatan: ?string}>>
     */
    public static function kalender(Carbon $bulan, array $uids): array
    {
        $hasil = [];
        $awal = $bulan->copy()->startOfMonth();
        for ($d = $awal->copy(); $d->month === $awal->month; $d->addDay()) {
            foreach ($uids as $uid) {
                $r = JadwalKerja::rincianHari((int) $uid, $d);
                if (! $r) {
                    continue;
                }
                $hasil[$d->toDateString()][(int) $uid] = [
                    'nilai' => $r['nilai'], 'status' => $r['status'],
                    'label' => $r['status'] === 'kerja' ? ($r['shift'] ? $r['shift']->nama : 'Jam khusus') : (JadwalKerjaTanggal::STATUS[$r['status']] ?? $r['status']),
                    'jam' => $r['mulai'] ? $r['mulai']->format('H:i') . '–' . $r['selesai']->format('H:i') : '',
                    'sumber' => $r['sumber'], 'terkunci' => $r['terkunci'], 'catatan' => $r['catatan'],
                    'pola' => JadwalKerja::nilaiPola((int) $uid, $d),
                    'kantor' => $r['status'] === 'kerja' ? JadwalKantor::keterangan((int) $uid, $d) : null,
                ];
            }
        }

        return $hasil;
    }

    /** Ubah nilai bebas (dari formulir / sel CSV) menjadi nilai baku. */
    public static function normal(string $nilai): string
    {
        $v = trim($nilai);
        if (str_starts_with($v, 'shift:') && ctype_digit(substr($v, 6)) && self::shiftAda((int) substr($v, 6))) {
            return $v;
        }
        $kecil = mb_strtolower($v);
        if (in_array($kecil, array_merge(self::STATUS_BUKAN_KERJA, ['pola']), true)) {
            return $kecil;
        }
        if (isset(self::HURUF[strtoupper($v)])) {
            return self::HURUF[strtoupper($v)];
        }
        if (ctype_digit($v) && self::shiftAda((int) $v)) {
            return 'shift:' . (int) $v;
        }
        $s = collect(self::shiftSemua())->first(fn ($s) => mb_strtolower($s->nama) === $kecil);
        if ($s) {
            return 'shift:' . $s->id;
        }
        throw new InvalidArgumentException('Nilai "' . $nilai . '" tidak dikenal. Pakai nomor / nama shift, L (libur), C (cuti), I (izin), S (sakit), atau - (ikut jadwal tetap).');
    }

    /** Label singkat satu nilai. */
    public static function label(string $nilai): string
    {
        if (str_starts_with($nilai, 'shift:')) {
            $s = self::shiftSemua()[(int) substr($nilai, 6)] ?? null;

            return $s ? $s->nama : 'Shift #' . substr($nilai, 6);
        }

        return ['libur' => 'Libur', 'cuti' => 'Cuti', 'izin' => 'Izin', 'sakit' => 'Sakit', 'jam' => 'Jam khusus', 'pola' => 'Ikut jadwal tetap'][$nilai] ?? $nilai;
    }

    // ---------------------------------------------------------------- CSV (Excel)

    /** Templat / ekspor satu bulan: baris = orang, kolom = tanggal, isi = kode. Pemisah ';' agar langsung rapi di Excel berbahasa Indonesia. */
    public static function eksporCsv(Carbon $bulan, array $uids): string
    {
        $awal = $bulan->copy()->startOfMonth();
        $hariNama = [1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
        $baris = [];
        $baris[] = ['# Jadwal kerja ' . $awal->translatedFormat('F Y') . '. Isi kode: nomor shift (lihat bawah), L=libur, C=cuti, I=izin, S=sakit, -=ikut jadwal tetap, kosong=tidak diubah. Simpan sebagai CSV lalu unggah.'];
        foreach (self::shiftSemua() as $s) {
            $baris[] = ['# ' . $s->id . ' = ' . $s->nama . ' (' . substr($s->jam_mulai, 0, 5) . '-' . substr($s->jam_selesai, 0, 5) . ')' . ($s->aktif ? '' : ' nonaktif')];
        }
        $kepala = ['user_id', 'nama'];
        for ($d = $awal->copy(); $d->month === $awal->month; $d->addDay()) {
            $kepala[] = $d->format('d') . ' ' . $hariNama[$d->dayOfWeekIso];
        }
        $baris[] = $kepala;
        $nama = User::whereIn('id', $uids)->orderBy('name')->pluck('name', 'id');
        foreach ($nama as $uid => $n) {
            $isi = [$uid, $n];
            for ($d = $awal->copy(); $d->month === $awal->month; $d->addDay()) {
                $r = JadwalKerja::rincianHari((int) $uid, $d);
                $isi[] = ! $r ? '' : (str_starts_with($r['nilai'], 'shift:') ? substr($r['nilai'], 6)
                    : (array_search($r['nilai'], self::HURUF, true) ?: ''));
            }
            $baris[] = $isi;
        }
        $f = fopen('php://temp', 'r+');
        fwrite($f, "\xEF\xBB\xBF"); // BOM: Excel membaca UTF-8
        foreach ($baris as $b) {
            fputcsv($f, $b, ';');
        }
        rewind($f);

        return stream_get_contents($f);
    }

    /**
     * Impor CSV hasil Excel (pemisah ; , atau tab dikenali otomatis).
     *
     * @return array{ubah: int, kunci: int, galat: string[]}
     */
    public static function imporCsv(UploadedFile $file, Carbon $bulan, ?array $hanya = null): array
    {
        $teks = (string) file_get_contents($file->getRealPath());
        $teks = preg_replace('/^\xEF\xBB\xBF/', '', $teks);
        $barisTeks = preg_split('/\r\n|\n|\r/', $teks);
        $pisah = null;
        $kepala = null;
        $hasil = ['ubah' => 0, 'kunci' => 0, 'galat' => []];
        $awal = $bulan->copy()->startOfMonth();
        $semuaUser = User::aktif()->where('role', '!=', 'mitra')->when($hanya !== null, fn ($q) => $q->whereIn('id', $hanya))->get(['id', 'name']); // akun nonaktif / di luar lingkup tidak bisa diisi jadwal

        DB::transaction(function () use ($barisTeks, &$pisah, &$kepala, &$hasil, $awal, $semuaUser) {
            foreach ($barisTeks as $no => $t) {
                if (trim($t) === '' || str_starts_with(ltrim($t, "\"' "), '#') || str_starts_with(strtolower(trim($t)), 'sep=')) {
                    continue;
                }
                $pisah ??= collect([';', "\t", ','])->sortByDesc(fn ($p) => substr_count($t, $p))->first();
                $sel = str_getcsv($t, $pisah);
                if ($kepala === null) {
                    $kepala = $sel; // user_id ; nama ; 01 Sen ; 02 Sel ...

                    continue;
                }
                $uid = (int) trim($sel[0] ?? '');
                if (! $uid || ! $semuaUser->contains('id', $uid)) {
                    $n = mb_strtolower(trim($sel[1] ?? ''));
                    $uid = (int) optional($semuaUser->first(fn ($u) => mb_strtolower($u->name) === $n))->id;
                }
                if (! $uid) {
                    $hasil['galat'][] = 'Baris ' . ($no + 1) . ': pengguna "' . ($sel[1] ?? $sel[0] ?? '') . '" tidak ditemukan.';

                    continue;
                }
                for ($i = 2; $i < count($kepala); $i++) {
                    $v = trim((string) ($sel[$i] ?? ''));
                    if ($v === '') {
                        continue;
                    }
                    $hariKe = (int) trim($kepala[$i]);
                    if ($hariKe < 1 || $hariKe > $awal->daysInMonth) {
                        continue;
                    }
                    try {
                        $r = self::atur($uid, $awal->copy()->day($hariKe), $v);
                        if ($r !== 'sama') {
                            $hasil[$r]++;
                        }
                    } catch (InvalidArgumentException $e) {
                        if (count($hasil['galat']) < 20) {
                            $hasil['galat'][] = 'Baris ' . ($no + 1) . ', tanggal ' . $hariKe . ': ' . $e->getMessage();
                        }
                    }
                }
            }
        });
        if ($kepala === null) {
            throw new InvalidArgumentException('Berkas kosong atau bukan CSV jadwal. Unduh templat dulu.');
        }

        return $hasil;
    }

    // ---------------------------------------------------------------- pengajuan cuti / izin / sakit

    public static function setujui(PengajuanIzin $p, ?string $catatan = null, bool $kabari = false): int
    {
        if ($p->status !== 'menunggu') {
            throw new InvalidArgumentException('Pengajuan sudah diputuskan.');
        }
        $jumlah = 0;
        DB::transaction(function () use ($p, $catatan, &$jumlah) {
            foreach (CarbonPeriod::create($p->mulai, $p->selesai) as $d) {
                $ada = JadwalKerjaTanggal::where('user_id', $p->user_id)->whereDate('tanggal', $d->toDateString())->first();
                if ($ada && $ada->sumber === 'absensi') {
                    continue; // sudah ada jam hadir sebenarnya
                }
                $isi = ['status' => $p->jenis, 'shift_kerja_id' => null, 'mulai_at' => null, 'selesai_at' => null, 'sumber' => 'pengajuan',
                    'referensi' => 'PJ-' . $p->id, 'catatan' => mb_substr(PengajuanIzin::JENIS[$p->jenis] . ': ' . $p->alasan, 0, 255), 'diubah_oleh' => session('user_id')];
                $ada ? $ada->update($isi) : JadwalKerjaTanggal::create($isi + ['user_id' => $p->user_id, 'tanggal' => $d->toDateString()]);
                $jumlah++;
            }
            $p->update(['status' => 'disetujui', 'diputuskan_oleh' => session('user_id'), 'diputuskan_at' => now(), 'catatan_admin' => $catatan]);
        });
        JadwalKerja::reset();
        Audit::catat('jadwal_kerja.pengajuan_setuju', $p, null, PengajuanIzin::JENIS[$p->jenis] . ' ' . $p->user_nama . ' ' . $p->mulai->format('d-m') . ' s/d ' . $p->selesai->format('d-m-Y') . ' disetujui');
        if ($kabari) HitungKpi::kabari($p->user_id, '✅ ' . PengajuanIzin::JENIS[$p->jenis] . ' ' . $p->mulai->format('d-m-Y') . ' s/d ' . $p->selesai->format('d-m-Y') . ' DISETUJUI.'
            . ($catatan ? "\nCatatan: " . $catatan : ''));

        return $jumlah;
    }

    public static function tolak(PengajuanIzin $p, string $catatan, bool $kabari = false): void
    {
        if ($p->status !== 'menunggu') {
            throw new InvalidArgumentException('Pengajuan sudah diputuskan.');
        }
        if (trim($catatan) === '') {
            throw new InvalidArgumentException('Tulis alasan penolakan.');
        }
        $p->update(['status' => 'ditolak', 'diputuskan_oleh' => session('user_id'), 'diputuskan_at' => now(), 'catatan_admin' => mb_substr($catatan, 0, 500)]);
        Audit::catat('jadwal_kerja.pengajuan_tolak', $p, null, PengajuanIzin::JENIS[$p->jenis] . ' ' . $p->user_nama . ' ditolak: ' . $catatan);
        if ($kabari) HitungKpi::kabari($p->user_id, '❌ ' . PengajuanIzin::JENIS[$p->jenis] . ' ' . $p->mulai->format('d-m-Y') . ' s/d ' . $p->selesai->format('d-m-Y') . " DITOLAK.\nAlasan: " . $catatan);
    }

    // ---------------------------------------------------------------- notifikasi

    /**
     * Kabari tiap orang yang jadwalnya (≤ 14 hari ke depan) DIUBAH admin: satu pesan per orang.
     * Hanya bila admin memilih "kirim notifikasi"; isian baru pada tanggal yang sebelumnya kosong tidak dikabarkan.
     */
    public static function kabariPerubahan(bool $kirim = false): int
    {
        $daftar = self::$berubah;
        self::$berubah = [];
        if (! $kirim) {
            return 0;
        }
        $n = 0;
        foreach ($daftar as $uid => $tgl) {
            $dekat = collect($tgl)->filter(fn ($v, $d) => Carbon::parse($d)->between(today(), today()->addDays(14)))->sortKeys();
            if ($dekat->isEmpty()) {
                continue;
            }
            HitungKpi::kabari($uid, "📅 Jadwal kerja Anda diperbarui admin:\n"
                . $dekat->take(10)->map(fn ($v, $d) => '• ' . Carbon::parse($d)->translatedFormat('D d-m') . ': ' . self::labelLengkap($v))->implode("\n")
                . ($dekat->count() > 10 ? "\n…dan " . ($dekat->count() - 10) . ' tanggal lain' : '') . "\nLihat menu Jadwal Saya.");
            $n++;
        }

        return $n;
    }

    /** Pengingat H-1: kirim jadwal besok ke setiap orang yang besok bekerja. Sekali per hari setelah jam pengaturan. */
    public static function ingatkanBesok(): int
    {
        $jam = trim((string) PengaturanKpi::get('kpi_jadwal_ingat_jam'));
        if ($jam === '' || now()->lt(today()->setTimeFromTimeString($jam))) {
            return 0;
        }
        if (! \Illuminate\Support\Facades\Cache::add('jadwal:ingat:' . today()->toDateString(), 1, now()->addDays(2))) {
            return 0;
        }
        JadwalKerja::reset();
        $besok = today()->addDay();
        $n = 0;
        foreach (JadwalKerja::anggota() as $uid) {
            try {
                $r = JadwalKerja::rincianHari($uid, $besok);
                if (! $r || $r['status'] !== 'kerja' || ! $r['mulai']) {
                    continue;
                }
                HitungKpi::kabari($uid, '⏰ Pengingat jadwal: besok ' . $besok->translatedFormat('l, d-m-Y') . "\n"
                    . ($r['shift'] ? $r['shift']->nama . ' ' : 'Masuk ') . $r['mulai']->format('H:i') . '–' . $r['selesai']->format('H:i')
                    . ($r['catatan'] ? "\nCatatan: " . $r['catatan'] : ''));
                $n++;
            } catch (\Throwable $e) {
                Log::info('Pengingat jadwal gagal: ' . $e->getMessage());
            }
        }

        return $n;
    }

    private static function labelLengkap(string $nilai): string
    {
        if (str_starts_with($nilai, 'shift:') && ($s = self::shiftSemua()[(int) substr($nilai, 6)] ?? null)) {
            return $s->nama . ' ' . substr($s->jam_mulai, 0, 5) . '–' . substr($s->jam_selesai, 0, 5);
        }

        return self::label($nilai);
    }

    private static ?array $shift = null;

    /** @return array<int, ShiftKerja> */
    public static function shiftSemua(): array
    {
        return self::$shift ??= ShiftKerja::orderByDesc('aktif')->orderBy('urutan')->orderBy('jam_mulai')->get()->keyBy('id')->all();
    }

    public static function resetShift(): void
    {
        self::$shift = null;
    }

    private static function shiftAda(int $id): bool
    {
        return isset(self::shiftSemua()[$id]);
    }
}

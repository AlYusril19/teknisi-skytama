<?php

namespace App\Services;

use App\Models\HariLibur;
use App\Models\JadwalKerjaPola;
use App\Models\JadwalKerjaTanggal;
use App\Models\ShiftKerja;
use App\Services\Kpi\JamKantor;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Pondasi jadwal kerja per pengguna (docs/RANCANGAN-FSM.md, Tahap 5b). Satu sumber jam kerja untuk KPI & notifikasi.
 *
 * Urutan sumber pada satu tanggal:
 *  1. jadwal_kerja_tanggal: tukar shift / libur / cuti oleh admin, atau jam hadir sebenarnya dari web absensi (sumber = absensi);
 *  2. jadwal_kerja_pola: jadwal tetap mingguan (shift per hari), kecuali tanggal di menu Hari Libur;
 *  3. pengguna yang belum punya jadwal sama sekali: jam kantor global (Pengaturan KPI) seperti sebelumnya.
 * Shift yang melewati tengah malam dihitung sampai esok hari. Semua pembacaan aman bila tabel belum dimigrasi.
 */
class JadwalKerja
{
    private static ?array $punya = null;

    private static array $pola = [];

    private static array $tanggal = [];

    private static array $libur = [];

    private static ?array $shift = null;

    public static function reset(): void
    {
        self::$punya = null;
        self::$pola = [];
        self::$tanggal = [];
        self::$libur = [];
        self::$shift = null;
    }

    /** Pengguna ini sudah punya jadwal kerja sendiri (pola mingguan atau isian per tanggal)? */
    public static function punyaJadwal(?int $uid): bool
    {
        if (! $uid) {
            return false;
        }
        if (self::$punya === null) {
            try {
                self::$punya = array_fill_keys(JadwalKerjaPola::distinct()->pluck('user_id')
                    ->merge(JadwalKerjaTanggal::distinct()->pluck('user_id'))->map(fn ($x) => (int) $x)->all(), true);
            } catch (\Throwable $e) {
                self::$punya = [];
            }
        }

        return isset(self::$punya[$uid]);
    }

    /**
     * Rentang jam kerja pengguna di antara dua waktu (sudah digabung, tidak tumpang tindih).
     * uid null = jam kantor global.
     *
     * @return array<int, array{0: Carbon, 1: Carbon}>
     */
    public static function rentang(?int $uid, Carbon $dari, Carbon $sampai): array
    {
        if ($sampai->lte($dari)) {
            return [];
        }
        $mulai = $dari->copy()->startOfDay()->subDay(); // shift malam kemarin bisa masih berjalan
        if ($mulai->diffInDays($sampai) > 62) {
            $mulai = $sampai->copy()->subDays(62)->startOfDay();
        }
        $hasil = [];
        for ($d = $mulai->copy(); $d->lte($sampai); $d->addDay()) {
            $j = self::jendelaHari($uid, $d);
            if (! $j) {
                continue;
            }
            $a = $j[0]->greaterThan($dari) ? $j[0]->copy() : $dari->copy();
            $b = $j[1]->lessThan($sampai) ? $j[1]->copy() : $sampai->copy();
            if ($b->gt($a)) {
                $hasil[] = [$a, $b];
            }
        }

        return self::gabung($hasil);
    }

    /** Menit di dalam jam kerja pengguna (pengguna tanpa jadwal: jam kantor global). */
    public static function menit(?int $uid, Carbon $dari, Carbon $sampai): int
    {
        return self::jumlahMenit(self::rentang($uid, $dari, $sampai));
    }

    /** Menit ketika minimal satu dari pengguna ini sedang bekerja. Daftar kosong = jam kantor global. */
    public static function menitGabungan(array $uids, Carbon $dari, Carbon $sampai): int
    {
        if (! $uids) {
            return self::menit(null, $dari, $sampai);
        }
        $semua = [];
        foreach (array_unique(array_map('intval', $uids)) as $u) {
            array_push($semua, ...self::rentang($u, $dari, $sampai));
        }

        return self::jumlahMenit(self::gabung($semua));
    }

    /** Apakah pengguna sedang dalam jam kerjanya pada waktu ini. */
    public static function dalam(?int $uid, Carbon $t): bool
    {
        return (bool) self::rentang($uid, $t, $t->copy()->addSecond());
    }

    /** Pengguna yang sedang bekerja pada waktu ini. */
    public static function bertugas(array $uids, ?Carbon $t = null): array
    {
        $t ??= now();

        return array_values(array_filter(array_unique(array_map('intval', $uids)), fn ($u) => self::dalam($u, $t)));
    }

    /** Ringkasan jadwal untuk rincian KPI. */
    public static function label(?int $uid): string
    {
        if (! self::punyaJadwal($uid)) {
            return 'jam kantor ' . JamKantor::label();
        }
        $nama = [1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
        $pola = self::pola($uid);
        if (! $pola) {
            return 'jadwal per tanggal';
        }

        return collect($pola)->sortKeys()->map(fn ($p, $h) => $nama[$h] . ' ' . self::labelBaris($p))->implode(', ');
    }

    /**
     * Pintu masuk untuk web absensi nanti: catat jam hadir sebenarnya satu tanggal (menimpa jadwal admin di tanggal itu).
     */
    public static function catatHadir(int $uid, Carbon $mulai, Carbon $selesai, ?string $referensi = null): JadwalKerjaTanggal
    {
        $baris = JadwalKerjaTanggal::updateOrCreate(
            ['user_id' => $uid, 'tanggal' => $mulai->toDateString()],
            ['status' => 'kerja', 'mulai_at' => $mulai, 'selesai_at' => $selesai, 'sumber' => 'absensi', 'referensi' => $referensi]
        );
        self::reset();

        return $baris;
    }

    /** Pengguna yang sudah punya jadwal kerja sendiri. */
    public static function anggota(): array
    {
        self::punyaJadwal(-1);

        return array_keys(self::$punya ?? []);
    }

    /**
     * Rincian jadwal satu pengguna pada satu tanggal (untuk kalender & pengingat), atau null bila belum punya jadwal.
     * nilai: 'shift:ID' | 'jam' (jam khusus / absensi) | 'libur' | 'cuti' | 'izin' | 'sakit'.
     * sumber: pola | admin | absensi | pengajuan | hari_libur.
     *
     * @return array{nilai: string, status: string, shift: ?ShiftKerja, mulai: ?Carbon, selesai: ?Carbon, sumber: string, catatan: ?string, terkunci: bool}|null
     */
    public static function rincianHari(int $uid, Carbon $d): ?array
    {
        if (! self::punyaJadwal($uid)) {
            return null;
        }
        $d0 = $d->copy()->startOfDay();
        $t = self::barisTanggal($uid, $d0);
        if ($t) {
            $hasil = ['status' => $t->status, 'shift' => null, 'mulai' => null, 'selesai' => null, 'sumber' => $t->sumber, 'catatan' => $t->catatan,
                'terkunci' => in_array($t->sumber, ['absensi', 'pengajuan'], true)];
            if ($t->status !== 'kerja') {
                return $hasil + ['nilai' => $t->status];
            }
            $j = self::jendelaHari($uid, $d0);
            $s = $t->shift_kerja_id ? self::shift($t->shift_kerja_id) : null;
            if (! $s && ! $t->mulai_at && ($p = self::pola($uid)[$d0->dayOfWeekIso] ?? null) && $p->shift_kerja_id) {
                $s = self::shift($p->shift_kerja_id);
            }

            return array_merge($hasil, ['nilai' => $t->mulai_at ? 'jam' : ($s ? 'shift:' . $s->id : 'libur'), 'shift' => $t->mulai_at ? null : $s,
                'mulai' => $j[0] ?? null, 'selesai' => $j[1] ?? null]);
        }

        return self::rincianPola($uid, $d0);
    }

    /** Sudah punya jadwal tetap mingguan? Bila ya, hari yang kosong di jadwal tetap = libur mingguannya. */
    public static function punyaPolaTetap(int $uid): bool
    {
        return ! empty(self::pola($uid));
    }

    /** Jendela jadwal tetap (pola mingguan) pada tanggal ini, mengabaikan Hari Libur nasional. Dipakai ShiftOrang. */
    public static function jendelaPolaHari(int $uid, Carbon $d): ?array
    {
        $p = self::pola($uid)[$d->dayOfWeekIso] ?? null;

        return $p ? self::jendelaPola($d->copy()->startOfDay(), $p) : null;
    }

    /** Ada jadwal tetap pada hari ISO ini? (false = hari itu "kosong", belum pernah diatur) */
    public static function adaPola(int $uid, int $hariIso): bool
    {
        return isset(self::pola($uid)[$hariIso]);
    }

    /** Nilai bawaan dari jadwal tetap (tanpa isian per tanggal): 'shift:ID' atau 'libur'. */
    public static function nilaiPola(int $uid, Carbon $d): string
    {
        return self::rincianPola($uid, $d->copy()->startOfDay())['nilai'];
    }

    private static function rincianPola(int $uid, Carbon $d0): array
    {
        $kosong = ['nilai' => 'libur', 'status' => 'libur', 'shift' => null, 'mulai' => null, 'selesai' => null, 'sumber' => 'pola', 'catatan' => null, 'terkunci' => false];
        if (isset(self::liburBulan($d0)[$d0->toDateString()])) {
            return ['sumber' => 'hari_libur'] + $kosong;
        }
        $p = self::pola($uid)[$d0->dayOfWeekIso] ?? null;
        $j = $p ? self::jendelaPola($d0, $p) : null;
        if (! $j) {
            return $kosong;
        }
        $s = $p->shift_kerja_id ? self::shift($p->shift_kerja_id) : null;

        return ['nilai' => $s ? 'shift:' . $s->id : 'jam', 'status' => 'kerja', 'shift' => $s, 'mulai' => $j[0], 'selesai' => $j[1],
            'sumber' => 'pola', 'catatan' => null, 'terkunci' => false];
    }

    // ------------------------------------------------------------------

    /** Jendela kerja satu hari (mulai hari itu, boleh berakhir esok hari), atau null. */
    private static function jendelaHari(?int $uid, Carbon $d): ?array
    {
        $d0 = $d->copy()->startOfDay();
        if (! self::punyaJadwal($uid)) {
            return JamKantor::rentangHari($d0, self::liburBulan($d0));
        }
        $t = self::barisTanggal($uid, $d0);
        $p = self::pola($uid)[$d0->dayOfWeekIso] ?? null;
        if ($t) {
            if ($t->status !== 'kerja') {
                return null;
            }
            if ($t->mulai_at && $t->selesai_at && $t->selesai_at->gt($t->mulai_at)) {
                return [$t->mulai_at->copy(), $t->selesai_at->copy()];
            }
            $s = $t->shift_kerja_id ? self::shift($t->shift_kerja_id) : null;
            if ($s) {
                return self::jam($d0, $s->jam_mulai, $s->jam_selesai);
            }

            return $p ? self::jendelaPola($d0, $p) : null; // "kerja" tanpa jam: ikut jadwal tetap meski hari libur
        }
        if (isset(self::liburBulan($d0)[$d0->toDateString()])) {
            return null;
        }

        return $p ? self::jendelaPola($d0, $p) : null;
    }

    private static function jendelaPola(Carbon $d0, JadwalKerjaPola $p): ?array
    {
        if ($p->shift_kerja_id && ($s = self::shift($p->shift_kerja_id))) {
            return self::jam($d0, $s->jam_mulai, $s->jam_selesai);
        }

        return $p->jam_mulai && $p->jam_selesai ? self::jam($d0, $p->jam_mulai, $p->jam_selesai) : null;
    }

    private static function jam(Carbon $d0, string $mulai, string $selesai): array
    {
        $a = $d0->copy()->setTimeFromTimeString($mulai);
        $b = $d0->copy()->setTimeFromTimeString($selesai);
        if ($b->lte($a)) {
            $b->addDay();
        }

        return [$a, $b];
    }

    private static function labelBaris(JadwalKerjaPola $p): string
    {
        if ($p->shift_kerja_id && ($s = self::shift($p->shift_kerja_id))) {
            return substr($s->jam_mulai, 0, 5) . '–' . substr($s->jam_selesai, 0, 5);
        }

        return substr((string) $p->jam_mulai, 0, 5) . '–' . substr((string) $p->jam_selesai, 0, 5);
    }

    /** @return array<int, JadwalKerjaPola> kunci = hari ISO */
    private static function pola(int $uid): array
    {
        if (! array_key_exists($uid, self::$pola)) {
            try {
                self::$pola[$uid] = JadwalKerjaPola::where('user_id', $uid)->get()->keyBy('hari')->all();
            } catch (\Throwable $e) {
                self::$pola[$uid] = [];
            }
        }

        return self::$pola[$uid];
    }

    private static function barisTanggal(int $uid, Carbon $d0): ?JadwalKerjaTanggal
    {
        $bulan = $d0->format('Y-m');
        if (! isset(self::$tanggal[$uid][$bulan])) {
            try {
                self::$tanggal[$uid][$bulan] = JadwalKerjaTanggal::where('user_id', $uid)
                    ->whereBetween('tanggal', [$d0->copy()->startOfMonth()->toDateString(), $d0->copy()->endOfMonth()->toDateString()])
                    ->get()->keyBy(fn ($x) => $x->tanggal->toDateString())->all();
            } catch (\Throwable $e) {
                Log::info('Jadwal kerja per tanggal tidak terbaca: ' . $e->getMessage());
                self::$tanggal[$uid][$bulan] = [];
            }
        }

        return self::$tanggal[$uid][$bulan][$d0->toDateString()] ?? null;
    }

    private static function liburBulan(Carbon $d0): array
    {
        $bulan = $d0->format('Y-m');
        if (! isset(self::$libur[$bulan])) {
            try {
                self::$libur[$bulan] = HariLibur::whereBetween('tanggal', [$d0->copy()->startOfMonth()->toDateString(), $d0->copy()->endOfMonth()->toDateString()])
                    ->pluck('tanggal')->map(fn ($t) => Carbon::parse($t)->toDateString())->flip()->all();
            } catch (\Throwable $e) {
                self::$libur[$bulan] = [];
            }
        }

        return self::$libur[$bulan];
    }

    private static function shift(int $id): ?ShiftKerja
    {
        if (self::$shift === null) {
            try {
                self::$shift = ShiftKerja::all()->keyBy('id')->all();
            } catch (\Throwable $e) {
                self::$shift = [];
            }
        }

        return self::$shift[$id] ?? null;
    }

    /** @param array<int, array{0: Carbon, 1: Carbon}> $r */
    private static function gabung(array $r): array
    {
        usort($r, fn ($x, $y) => $x[0] <=> $y[0]);
        $hasil = [];
        foreach ($r as [$a, $b]) {
            $n = count($hasil);
            if ($n && $a->lte($hasil[$n - 1][1])) {
                if ($b->gt($hasil[$n - 1][1])) {
                    $hasil[$n - 1][1] = $b;
                }
            } else {
                $hasil[] = [$a, $b];
            }
        }

        return $hasil;
    }

    private static function jumlahMenit(array $r): int
    {
        $detik = 0;
        foreach ($r as [$a, $b]) {
            $detik += $b->getTimestamp() - $a->getTimestamp();
        }

        return intdiv($detik, 60);
    }
}

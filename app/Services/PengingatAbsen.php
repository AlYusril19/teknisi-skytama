<?php

namespace App\Services;

use App\Models\Absensi as AbsensiModel;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi tahap A4: dijalankan tiap menit oleh `absen:jalankan` (docs/RANCANGAN-ABSENSI.md §3.5).
 *
 * - N menit sebelum shift, belum absen: peringatan segera absen (push + lonceng).
 * - Lewat toleransi, belum absen, tanpa izin: teguran (push + lonceng).
 * - Lewat setengah shift tanpa absen & izin: catatan tidak hadir dibuat, admin diberi ringkasan.
 * - Lewat batas absen pulang: catatan lupa absen pulang (staf diberi tahu).
 *
 * Tiap pesan sekali per orang per tanggal shift (tabel absen_kirim). Shift lewat tengah malam ikut terbaca
 * karena tanggal kemarin juga diperiksa.
 */
class PengingatAbsen
{
    private static ?bool $siap = null;

    public static function siap(): bool
    {
        try {
            return self::$siap ??= Absensi::siap() && Schema::hasTable('absen_kirim');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function reset(): void
    {
        self::$siap = null;
    }

    /** @return array{ingat: int, tegur: int, tidak_hadir: int, lupa_pulang: int} */
    public static function jalankan(?Carbon $t = null): array
    {
        $hitung = ['ingat' => 0, 'tegur' => 0, 'tidak_hadir' => 0, 'lupa_pulang' => 0];
        if (! Absensi::aktif() || ! self::siap()) {
            return $hitung;
        }
        $t ??= now();
        $ingat = Absensi::angka('absen_ingat_menit');
        $tegur = Absensi::get('absen_tegur_aktif') === '1';
        $toleransi = Absensi::angka('absen_toleransi_menit');
        $pengguna = Absensi::wajibDalam('skytama')->concat(Absensi::wajibDalam('magang'))->unique('id')->values();
        if ($pengguna->isEmpty()) {
            return $hitung;
        }
        $hari = [$t->copy()->subDay()->startOfDay(), $t->copy()->startOfDay()];
        $baris = AbsensiModel::whereIn('tanggal', array_map(fn ($d) => $d->toDateString(), $hari))
            ->whereIn('user_id', $pengguna->pluck('id'))->get()
            ->keyBy(fn ($a) => $a->user_id . '|' . $a->tanggal->toDateString());
        $izin = IzinAbsen::siap() ? IzinAbsen::peta($pengguna->pluck('id')->all(), $hari[0], $hari[1]) : [];
        $alpa = [];

        foreach ($pengguna as $u) {
            $uid = (int) $u->id;
            foreach ($hari as $d) {
                try {
                    $tgl = $d->toDateString();
                    $a = $baris[$uid . '|' . $tgl] ?? null;
                    $iz = $izin[$uid][$tgl] ?? null;
                    $x = Absensi::rekapOrang($uid, $d, $a, $t, $iz);
                    $j = $x['jadwal'];
                    if (! $j || ! $j['kerja'] || in_array($x['keadaan'], ['sebelum_aktif', 'tidak_wajib', 'libur'], true)) {
                        continue;
                    }
                    $belumMasuk = ! $a || ! $a->masuk_at || $a->masuk_sah === 'ditolak';

                    if ($belumMasuk && ! $iz && $ingat > 0 && $t->lt($j['mulai']) && $t->gte($j['mulai']->copy()->subMinutes($ingat))
                        && self::tandai($uid, $d, 'ingat')) {
                        PushWeb::catat([$uid], 'absensi', 'Segera absen masuk',
                            'Shift ' . $j['label'] . ' mulai pukul ' . $j['mulai']->format('H:i') . '. Jangan lupa absen masuk.', IzinAbsen::urlStaf($uid));
                        $hitung['ingat']++;
                    }

                    if ($belumMasuk && ! $iz && $tegur && $x['keadaan'] === 'belum_absen' && $t->gt($j['mulai']->copy()->addMinutes($toleransi))
                        && self::tandai($uid, $d, 'tegur')) {
                        PushWeb::catat([$uid], 'absensi', 'Anda belum absen masuk',
                            'Shift ' . $j['label'] . ' sudah lewat toleransi ' . $toleransi . ' menit. Segera absen, atau hubungi admin / ajukan izin telat bila ada kendala.',
                            IzinAbsen::urlStaf($uid));
                        $hitung['tegur']++;
                    }

                    if ($x['keadaan'] === 'tidak_hadir' && $belumMasuk && self::tandai($uid, $d, 'tidak_hadir')) {
                        self::catatan($uid, $d, $t, 'Tidak hadir ' . $d->format('d-m-Y'), 'Tidak ada absen masuk sampai lewat setengah shift ' . $j['label'] . '.');
                        $alpa[Absensi::divisi($uid)][] = [$uid, $d];
                        $hitung['tidak_hadir']++;
                    }

                    if ($x['lupa_pulang'] && self::tandai($uid, $d, 'lupa_pulang')) {
                        self::catatan($uid, $d, $t, 'Lupa absen pulang ' . $d->format('d-m-Y'), 'Absen pulang shift ' . $j['label'] . ' tidak tercatat.');
                        $hitung['lupa_pulang']++;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Pengingat absen gagal untuk user ' . $uid . ': ' . $e->getMessage());
                }
            }
        }

        foreach ($alpa as $divisi => $semua) {
            // anak magang dikelompokkan per PIC kantornya; tanpa PIC (kunci kosong) ke admin magang
            $kelompok = $divisi === 'magang' ? collect($semua)->groupBy(fn ($x) => implode(',', PicMagang::untuk($x[0], $x[1])))->map->all() : [$semua];
            foreach ($kelompok as $baris) {
                [$pertama, $tanggal] = $baris[0];
                $ids = array_column($baris, 0);
                $nama = User::whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', ');
                IzinAbsen::kabariAdmin($divisi, count($ids) . ' staf tidak hadir (tanpa absen & izin)', $nama, 'hari', $pertama, $tanggal);
            }
        }

        return $hitung;
    }

    /** Tandai pesan sudah dikirim; false bila sudah pernah (aman dijalankan bersamaan). */
    public static function tandai(int $uid, Carbon $d, string $jenis): bool
    {
        return DB::table('absen_kirim')->insertOrIgnore([
            'user_id' => $uid, 'tanggal' => $d->toDateString(), 'jenis' => $jenis, 'created_at' => now(),
        ]) > 0;
    }

    public static function sudah(int $uid, Carbon $d, string $jenis): bool
    {
        return self::siap() && DB::table('absen_kirim')->where('user_id', $uid)->where('tanggal', $d->toDateString())->where('jenis', $jenis)->exists();
    }

    /** Catatan disiplin (beserta lonceng ke staf); tanpa tabel catatan, cukup lonceng. */
    private static function catatan(int $uid, Carbon $d, Carbon $t, string $judul, string $isi): void
    {
        if (CatatanAbsen::siap()) {
            CatatanAbsen::sinkronAman($uid, $d, $t);
        } else {
            PushWeb::catat([$uid], 'absensi', $judul, $isi, IzinAbsen::urlStaf($uid));
        }
    }

    /** Membersihkan penanda lama (dipanggil oleh absen:bersihkan). */
    public static function bersihkan(int $hari = 14): int
    {
        return self::siap() ? DB::table('absen_kirim')->where('tanggal', '<', today()->subDays($hari)->toDateString())->delete() : 0;
    }
}

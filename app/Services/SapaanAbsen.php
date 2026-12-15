<?php

namespace App\Services;

use App\Models\AbsenIzin;
use App\Models\AbsenSapaan;
use App\Models\Absensi as AbsensiModel;
use App\Models\PengajuanIzin;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Sapaan web absensi (tahap A4, docs/RANCANGAN-ABSENSI.md §3.6): kartu di halaman Absen Saya, tanpa notifikasi.
 * Kalimat dipilih acak dari bank template per jenis; sehari kalimatnya tetap, besoknya tidak mengulang kalimat yang sama.
 * Tiap jenis punya saklar absen_sapaan_{jenis}.
 */
class SapaanAbsen
{
    private static ?bool $siap = null;

    public static function siap(): bool
    {
        try {
            return self::$siap ??= Schema::hasTable('absen_sapaan');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function reset(): void
    {
        self::$siap = null;
    }

    public static function nyala(string $jenis): bool
    {
        return Absensi::get('absen_sapaan_' . $jenis) === '1';
    }

    /** @return array{jenis: string, teks: string}|null */
    public static function untuk(int $uid, ?Carbon $t = null): ?array
    {
        try {
            if (! Absensi::aktif() || ! self::siap()) {
                return null;
            }
            $t ??= now();
            $hari = $t->copy()->startOfDay();
            $pilihan = self::keadaan($uid, $hari, $t);
            if (! $pilihan) {
                return null;
            }
            [$jenis, $isian] = $pilihan;
            $teks = self::pilihTeks($uid, $jenis, $hari);
            if ($teks === null) {
                return null;
            }
            $isian['{nama}'] = $isian['{nama}'] ?? self::namaDepan($uid);

            return ['jenis' => $jenis, 'teks' => strtr($teks, $isian + ['{shift}' => '', '{jam}' => '', '{tanggal}' => '', '{sampai}' => ''])];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @return array{0: string, 1: array<string, string>}|null */
    private static function keadaan(int $uid, Carbon $hari, Carbon $t): ?array
    {
        $j = Absensi::jadwalHari($uid, $hari);
        $kerja = $j && $j['kerja'];
        $a = $kerja ? AbsensiModel::where('user_id', $uid)->whereDate('tanggal', $hari->toDateString())->first() : null;
        $sudahMasuk = $a && $a->masuk_at && $a->masuk_sah !== 'ditolak';
        $dasar = ['{tanggal}' => $hari->format('d-m-Y')];
        if ($kerja) {
            $dasar += ['{shift}' => $j['label'], '{jam}' => $j['mulai']->format('H:i')];
        }

        // izin / sakit / cuti yang sedang berjalan (disetujui admin)
        $p = self::pengajuan($uid)->first(fn ($p) => $p->mulai->lte($hari) && $p->selesai->gte($hari));
        if ($p) {
            $jenis = $p->jenis === 'sakit' ? 'sakit' : 'izin';

            return self::nyala($jenis) ? [$jenis, $dasar + ['{sampai}' => $p->selesai->format('d-m-Y')]] : null;
        }
        if (! $kerja || $t->gte($j['selesai'])) {
            return null;
        }

        // hari kerja pertama setelah izin / sakit / cuti
        $lalu = self::pengajuan($uid)->filter(fn ($p) => $p->selesai->lt($hari) && $p->selesai->gte($hari->copy()->subDays(14)))->sortByDesc('selesai')->first();
        if ($lalu && self::nyala('kembali')) {
            $sudahKerja = AbsensiModel::where('user_id', $uid)->whereNotNull('masuk_at')
                ->where('tanggal', '>', $lalu->selesai->toDateString())->where('tanggal', '<', $hari->toDateString())->exists();
            if (! $sudahKerja) {
                return ['kembali', $dasar + ['{sampai}' => $lalu->selesai->format('d-m-Y')]];
            }
        }

        if ($sudahMasuk && in_array($a->status, ['awal', 'tepat'], true) && $t->lte($a->masuk_at->copy()->addHours(4))) {
            $jenis = $a->status === 'awal' ? 'awal' : 'tepat';

            return self::nyala($jenis) ? [$jenis, ['{jam}' => $a->masuk_at->format('H:i')] + $dasar] : null;
        }

        if (IzinAbsen::siap()) {
            $iz = AbsenIzin::where('user_id', $uid)->whereDate('tanggal', $hari->toDateString())->where('status', 'disetujui')->first();
            if ($iz && ! $sudahMasuk) {
                return self::nyala('izin_telat') ? ['izin_telat', $dasar] : null;
            }
        }

        if (! $sudahMasuk && self::nyala('pagi')) {
            $dari = $j['mulai']->copy()->subMinutes(Absensi::angka('absen_sapaan_pagi_menit'));
            if ($t->gte($dari) && $t->lte($j['mulai'])) {
                return ['pagi', $dasar];
            }
        }

        return null;
    }

    private static function pengajuan(int $uid)
    {
        static $tembolok = [];
        try {
            return $tembolok[$uid] ??= Schema::hasTable('pengajuan_izin')
                ? PengajuanIzin::where('user_id', $uid)->where('status', 'disetujui')
                    ->where('selesai', '>=', today()->subDays(14)->toDateString())->get()
                : collect();
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /** Kalimat yang sama sepanjang hari; hari berikutnya tidak mengulang kalimat terakhir. */
    private static function pilihTeks(int $uid, string $jenis, Carbon $hari): ?string
    {
        $daftar = AbsenSapaan::where('jenis', $jenis)->where('aktif', true)->pluck('teks', 'id');
        if ($daftar->isEmpty()) {
            return null;
        }
        $kunci = 'absen:sapaan:' . $uid . ':' . $jenis;
        $simpan = Cache::get($kunci);
        if (is_array($simpan) && ($simpan['tanggal'] ?? null) === $hari->toDateString() && isset($daftar[$simpan['id']])) {
            return $daftar[$simpan['id']];
        }
        $calon = $daftar->keys();
        if ($calon->count() > 1 && is_array($simpan) && isset($simpan['id'])) {
            $calon = $calon->reject(fn ($id) => $id === $simpan['id'])->values();
        }
        $id = $calon->random();
        Cache::put($kunci, ['tanggal' => $hari->toDateString(), 'id' => $id], now()->addDays(3));

        return $daftar[$id];
    }

    private static function namaDepan(int $uid): string
    {
        $nama = trim((string) User::where('id', $uid)->value('name'));

        return $nama !== '' ? explode(' ', $nama)[0] : 'Rekan';
    }
}

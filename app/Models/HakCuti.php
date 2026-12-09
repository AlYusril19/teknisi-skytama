<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Hak cuti pengguna: hanya pemegang hak yang bisa mengajukan cuti, maksimal jatah_hari per tahun kalender.
 * Hari dihitung per hari kalender (sama dengan jumlah hari di pengajuan). Pengajuan cuti menunggu & disetujui
 * mengurangi sisa jatah; ditolak / dibatalkan tidak. Izin & sakit tidak memakai jatah.
 */
class HakCuti extends Model
{
    protected $table = 'hak_cuti';

    protected $fillable = ['user_id', 'jatah_hari', 'catatan', 'diubah_oleh'];

    protected $casts = ['jatah_hari' => 'integer'];

    public const JATAH_BAWAAN = 12;

    public const JATAH_MAKS = 60;

    private static ?bool $ada = null;

    /** Tabel belum dimigrasi = aturan lama (semua boleh mengajukan cuti). */
    public static function adaTabel(): bool
    {
        try {
            return self::$ada ??= Schema::hasTable('hak_cuti');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function untuk(int $uid): ?self
    {
        return self::adaTabel() ? self::where('user_id', $uid)->first() : null;
    }

    /** Hari cuti (menunggu + disetujui) yang jatuh di tahun itu. */
    public static function terpakai(int $uid, int $tahun): int
    {
        $awal = Carbon::create($tahun, 1, 1)->startOfDay();
        $akhir = Carbon::create($tahun, 12, 31)->startOfDay();

        return (int) PengajuanIzin::where('user_id', $uid)->where('jenis', 'cuti')->whereIn('status', ['menunggu', 'disetujui'])
            ->whereDate('mulai', '<=', $akhir->toDateString())->whereDate('selesai', '>=', $awal->toDateString())
            ->get(['mulai', 'selesai'])
            ->sum(fn ($p) => self::hariDalam($p->mulai, $p->selesai, $tahun));
    }

    public static function sisa(int $uid, int $tahun): ?int
    {
        $hak = self::untuk($uid);

        return $hak ? max(0, $hak->jatah_hari - self::terpakai($uid, $tahun)) : null;
    }

    /** Jumlah hari kalender rentang [mulai, selesai] yang jatuh di tahun itu. */
    public static function hariDalam(Carbon $mulai, Carbon $selesai, int $tahun): int
    {
        $dari = $mulai->copy()->startOfDay()->max(Carbon::create($tahun, 1, 1)->startOfDay());
        $sampai = $selesai->copy()->startOfDay()->min(Carbon::create($tahun, 12, 31)->startOfDay());

        return $sampai->lt($dari) ? 0 : (int) $dari->diffInDays($sampai) + 1;
    }

    /** Pesan penolakan bila pengguna tidak boleh mengajukan cuti di rentang itu, null bila boleh. */
    public static function cekPengajuan(int $uid, Carbon $mulai, Carbon $selesai): ?string
    {
        if (! self::adaTabel()) {
            return null;
        }
        $hak = self::untuk($uid);
        if (! $hak) {
            return 'Anda belum memiliki hak cuti. Hubungi admin bila Anda sudah berhak cuti. Izin & sakit tetap bisa diajukan.';
        }
        for ($th = $mulai->year; $th <= $selesai->year; $th++) {
            $minta = self::hariDalam($mulai, $selesai, $th);
            $sisa = max(0, $hak->jatah_hari - self::terpakai($uid, $th));
            if ($minta > $sisa) {
                return 'Jatah cuti ' . $th . ' tidak cukup: diminta ' . $minta . ' hari, sisa ' . $sisa . ' dari ' . $hak->jatah_hari . ' hari (termasuk pengajuan yang masih menunggu).';
            }
        }

        return null;
    }
}

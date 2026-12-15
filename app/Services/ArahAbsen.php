<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Arahkan staf ke Absen Saya saat membuka web bila absen masuk sudah dibuka tetapi belum dilakukan.
 * Staf boleh "Lewati dulu" (berlaku untuk shift itu, selama sesi login). Saklar: absen_arahkan.
 * Dipakai middleware ArahkanAbsen. docs/RANCANGAN-ABSENSI.md bagian 9f.
 */
class ArahAbsen
{
    public const SESI_LEWATI = 'absen_lewati';

    public const SESI_TUJUAN = 'absen_tujuan';

    /** Tanggal shift (Y-m-d) yang belum diabsen masuk, atau null bila staf tidak perlu diarahkan. Disimpan 60 detik. */
    public static function tanggal(int $uid): ?string
    {
        if (! Absensi::aktif() || Absensi::get('absen_arahkan') !== '1') {
            return null;
        }
        $hasil = Cache::remember(self::kunci($uid), 60, function () use ($uid) {
            if (! Absensi::wajib($uid)) {
                return '';
            }
            $k = Absensi::keadaan($uid);
            if ($k['aksi'] !== 'masuk') {
                return '';
            }
            $tgl = $k['tanggal']->toDateString();
            // sudah mengajukan / diberi izin telat atau setengah hari untuk shift ini: jangan dipaksa
            if (IzinAbsen::siap() && isset(IzinAbsen::peta([$uid], $k['tanggal'], $k['tanggal'])[$uid][$tgl])) {
                return '';
            }

            return $tgl;
        });

        return $hasil !== '' ? $hasil : null;
    }

    /** Tanggal shift yang perlu diabsen dan belum dilewati staf di sesi ini. */
    public static function perlu(int $uid): ?string
    {
        $tgl = self::tanggal($uid);

        return $tgl && session(self::SESI_LEWATI) !== $tgl ? $tgl : null;
    }

    public static function lupakan(int $uid): void
    {
        Cache::forget(self::kunci($uid));
    }

    private static function kunci(int $uid): string
    {
        return 'absen:arah:' . $uid;
    }
}

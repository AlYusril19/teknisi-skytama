<?php

namespace App\Nms;

use App\Models\Pengaturan;
use Illuminate\Support\Facades\Crypt;

/**
 * Kredensial khusus baca milik NMS yang boleh diisi dari halaman NMS → Kelola (tabel pengaturan, terenkripsi APP_KEY).
 * Nilai dari web dipakai lebih dulu; kosong = nilai .env (perilaku lama). Nilai rahasia tidak pernah ditampilkan kembali.
 */
class KredensialNms
{
    /** nama => [kunci pengaturan, kunci config (.env), rahasia?, label] */
    public const DAFTAR = [
        'billing_key' => ['nms_kred_billing_key', 'nms.billing.key', true, 'Key Klien API Billing (NMS_BILLING_API_KEY)'],
        'telegram_token' => ['nms_kred_telegram_token', 'nms.telegram.bot_token', true, 'Token bot Telegram (NMS_TELEGRAM_BOT_TOKEN)'],
        'mikrotik_user' => ['nms_kred_mikrotik_user', 'nms.mikrotik.user', false, 'User API MikroTik (NMS_MIKROTIK_USER)'],
        'mikrotik_password' => ['nms_kred_mikrotik_password', 'nms.mikrotik.password', true, 'Password API MikroTik (NMS_MIKROTIK_PASSWORD)'],
    ];

    /** Nilai yang dipakai: web dulu, lalu .env. */
    public static function ambil(string $nama): ?string
    {
        $web = self::dariWeb($nama);

        return filled($web) ? $web : (filled($v = config(self::DAFTAR[$nama][1])) ? (string) $v : null);
    }

    /** 'web' | 'env' | null */
    public static function sumber(string $nama): ?string
    {
        return filled(self::dariWeb($nama)) ? 'web' : (filled(config(self::DAFTAR[$nama][1])) ? 'env' : null);
    }

    /** Hanya untuk nilai bukan rahasia (user MikroTik) yang boleh tampil di form. */
    public static function tampil(string $nama): ?string
    {
        return self::DAFTAR[$nama][2] ? null : self::dariWeb($nama);
    }

    /**
     * Isian kosong = nilai lama tetap. $hapus = daftar nama yang dikosongkan (kembali ke .env).
     *
     * @return string[] nama yang berubah
     */
    public static function simpan(array $isian, array $hapus, ?int $userId): array
    {
        $ubah = [];
        foreach (self::DAFTAR as $nama => [$kunci, , $rahasia]) {
            if (in_array($nama, $hapus, true)) {
                Pengaturan::where('kunci', $kunci)->delete();
                $ubah[] = $nama;
            } elseif (filled($isian[$nama] ?? null)) {
                $nilai = trim((string) $isian[$nama]);
                Pengaturan::updateOrCreate(['kunci' => $kunci], ['nilai' => $rahasia ? Crypt::encryptString($nilai) : $nilai, 'diubah_oleh' => $userId]);
                $ubah[] = $nama;
            }
        }

        return $ubah;
    }

    private static function dariWeb(string $nama): ?string
    {
        [$kunci, , $rahasia] = self::DAFTAR[$nama];
        try {
            $nilai = Pengaturan::where('kunci', $kunci)->value('nilai');
        } catch (\Throwable) {
            return null; // tabel belum ada
        }
        if (! filled($nilai)) {
            return null;
        }
        if (! $rahasia) {
            return $nilai;
        }
        try {
            return Crypt::decryptString($nilai);
        } catch (\Throwable) {
            return null; // APP_KEY berganti: anggap kosong, isi ulang dari web
        }
    }
}

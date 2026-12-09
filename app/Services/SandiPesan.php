<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Enkripsi lampiran pesan pribadi (foto & voice note) di disk: AES-256-GCM.
 *  - kunci diturunkan dari APP_KEY (HMAC-SHA256, terpisah dari kunci enkripsi Laravel lainnya);
 *  - format berkas: "PSN1" + IV (12 byte) + tag (16 byte) + ciphertext → hanya +32 byte, tidak membengkak;
 *  - GCM sekaligus mendeteksi berkas yang diubah orang lain (dekripsi gagal = berkas ditolak).
 * Berkas tanpa awalan "PSN1" dianggap belum terenkripsi dan dibaca apa adanya.
 *
 * PENTING: bila APP_KEY diganti, lampiran & isi pesan lama tidak bisa dibuka lagi.
 */
class SandiPesan
{
    private const MAGIC = 'PSN1';
    private const CIPHER = 'aes-256-gcm';

    private static function kunci(): string
    {
        $appKey = (string) config('app.key');
        if (Str::startsWith($appKey, 'base64:')) {
            $appKey = base64_decode(substr($appKey, 7));
        }
        if ($appKey === '') {
            throw new \RuntimeException('APP_KEY belum diatur, lampiran pesan tidak bisa dienkripsi.');
        }

        return hash_hmac('sha256', 'pesan-pribadi-lampiran-v1', $appKey, true);
    }

    public static function enkripsi(string $biner): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $sandi = openssl_encrypt($biner, self::CIPHER, self::kunci(), OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC, 16);
        if ($sandi === false) {
            throw new \RuntimeException('Gagal mengenkripsi lampiran.');
        }

        return self::MAGIC . $iv . $tag . $sandi;
    }

    public static function terenkripsi(string $isi): bool
    {
        return strncmp($isi, self::MAGIC, 4) === 0;
    }

    public static function dekripsi(string $isi): string
    {
        if (! self::terenkripsi($isi)) {
            return $isi; // berkas lama / belum terenkripsi
        }
        $iv = substr($isi, 4, 12);
        $tag = substr($isi, 16, 16);
        $polos = openssl_decrypt(substr($isi, 32), self::CIPHER, self::kunci(), OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC);
        if ($polos === false) {
            throw new \RuntimeException('Lampiran rusak atau kunci tidak cocok.');
        }

        return $polos;
    }
}

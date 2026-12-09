<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/**
 * Kompres foto di server apa pun yang dikirim browser (pesan pribadi, foto catatan work order):
 * sisi terpanjang maks 1280 px, WebP q60 (JPEG q65 bila server tanpa WebP).
 * Re-encode sekaligus membuang EXIF (lokasi GPS kamera ikut terhapus) dan memutar sesuai orientasi kamera.
 */
class KompresFoto
{
    public const SISI_MAKS = 1280;
    public const MUTU_WEBP = 60;
    public const MUTU_JPEG = 65;

    /**
     * @return array{biner:string, mime:string, ext:string}
     *
     * @throws \InvalidArgumentException pesan yang bisa ditampilkan ke user
     */
    public static function kompres(UploadedFile $file, int $sisiMaks = self::SISI_MAKS, bool $paksaJpeg = false, int $mutuJpeg = self::MUTU_JPEG): array
    {
        $info = @getimagesize($file->getRealPath());
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF, IMAGETYPE_BMP], true)) {
            throw new \InvalidArgumentException('Format foto tidak didukung (pakai JPG, PNG, atau WebP).');
        }
        [$w, $h] = $info;
        if ($w * $h > 50_000_000) {
            throw new \InvalidArgumentException('Resolusi foto terlalu besar.');
        }

        $lamaMemori = ini_get('memory_limit');
        @ini_set('memory_limit', '512M');
        try {
            $src = match ($info[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($file->getRealPath()),
                IMAGETYPE_PNG => @imagecreatefrompng($file->getRealPath()),
                IMAGETYPE_WEBP => @imagecreatefromwebp($file->getRealPath()),
                IMAGETYPE_GIF => @imagecreatefromgif($file->getRealPath()),
                IMAGETYPE_BMP => @imagecreatefrombmp($file->getRealPath()),
            };
            if (! $src) {
                throw new \InvalidArgumentException('Foto rusak atau tidak bisa dibaca.');
            }

            // putar sesuai orientasi kamera (EXIF) sebelum metadata dibuang
            if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $o = (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1);
                $putar = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
                if ($putar) {
                    $baru = imagerotate($src, $putar, 0);
                    imagedestroy($src);
                    $src = $baru;
                }
            }

            $w = imagesx($src);
            $h = imagesy($src);
            $skala = min(1, $sisiMaks / max($w, $h));
            $nw = max(1, (int) round($w * $skala));
            $nh = max(1, (int) round($h * $skala));

            $webp = ! $paksaJpeg && function_exists('imagewebp');
            $dst = imagecreatetruecolor($nw, $nh);
            if ($webp) {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
            } else {
                imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            }
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($src);

            ob_start();
            $webp ? imagewebp($dst, null, self::MUTU_WEBP) : imagejpeg($dst, null, $mutuJpeg);
            $biner = ob_get_clean();
            imagedestroy($dst);
        } finally {
            @ini_set('memory_limit', $lamaMemori);
        }

        return $webp
            ? ['biner' => $biner, 'mime' => 'image/webp', 'ext' => 'webp']
            : ['biner' => $biner, 'mime' => 'image/jpeg', 'ext' => 'jpg'];
    }
}

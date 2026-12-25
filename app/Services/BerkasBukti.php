<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Berkas bukti bayar & bukti pencairan (kebutuhan web finance T10): berkas baru di disk "local" (tidak bisa dibuka lewat
 * alamat /storage), dibuka lewat rute berizin atau tautan bertanda tangan API finance. Berkas lama di disk "public" tetap terbaca.
 */
class BerkasBukti
{
    public const DISK = 'local';

    /** Disk tempat berkas berada, atau null bila tidak ada. */
    public static function disk(?string $path): ?string
    {
        if (! $path || str_contains($path, '..')) {
            return null;
        }

        return collect([self::DISK, 'public'])->first(fn ($d) => Storage::disk($d)->exists($path));
    }

    public static function kirim(?string $path): StreamedResponse
    {
        $disk = self::disk($path);
        abort_unless($disk !== null, 404);

        return Storage::disk($disk)->response($path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }
}

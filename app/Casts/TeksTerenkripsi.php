<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Teks disimpan terenkripsi (format sama dengan cast "encrypted" Laravel / Crypt::encryptString).
 * Bedanya: nilai lama yang tersimpan polos (sebelum enkripsi diaktifkan) tetap dibaca apa adanya,
 * jadi satu pesan lama tidak membuat seluruh percakapan gagal dimuat. Disimpan ulang → ikut terenkripsi.
 */
class TeksTerenkripsi implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException $e) {
            return $value;
        }
    }

    public function set($model, string $key, $value, array $attributes): ?string
    {
        return $value === null ? null : Crypt::encryptString((string) $value);
    }
}

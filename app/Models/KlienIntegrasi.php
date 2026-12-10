<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\HasApiTokens;

/**
 * Klien API integrasi (web finance). Pemilik token Sanctum; token ditampilkan sekali saat dibuat dan disimpan ter-hash.
 */
class KlienIntegrasi extends Model
{
    use HasApiTokens;

    protected $table = 'klien_integrasi';

    /** Kemampuan token: hanya baca data finance. */
    public const KEMAMPUAN = 'finance:baca';

    protected $fillable = ['nama', 'ip_diizinkan', 'aktif', 'dibuat_oleh', 'dicabut_oleh', 'dicabut_at'];

    protected $casts = ['aktif' => 'boolean', 'dicabut_at' => 'datetime'];

    /** Daftar IP yang diizinkan; kosong = semua IP. */
    public function daftarIp(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $this->ip_diizinkan))));
    }

    public function ipDiizinkan(?string $ip): bool
    {
        $daftar = $this->daftarIp();

        return $daftar === [] || in_array((string) $ip, $daftar, true);
    }
}

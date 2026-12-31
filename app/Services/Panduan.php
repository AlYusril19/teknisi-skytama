<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * Halaman Panduan: menyaring isi config/panduan.php sesuai role & izin user yang login.
 * Hanya membaca config dan session; tidak menyentuh database.
 */
class Panduan
{
    /** Boleh melihat topik / FAQ dengan aturan 'untuk' ini? */
    public static function boleh(array $untuk, ?string $role = null): bool
    {
        $role = $role ?? session('user_role');
        $portal = HakAkses::portal($role);
        if (! $portal || ! in_array($portal, $untuk['portal'] ?? [], true)) {
            return false;
        }
        if (! empty($untuk['peran']) && ! in_array($role, $untuk['peran'], true)) {
            return false;
        }
        if ($portal !== 'admin') {
            return true;
        }
        // sama dengan sidebar: Role & Akses / Integrasi Finance hanya role superadmin
        if (! empty($untuk['superadmin'])) {
            return $role === HakAkses::SUPERADMIN;
        }

        return empty($untuk['izin']) || HakAkses::punyaSalahSatu($untuk['izin'], $role);
    }

    /** Topik yang boleh dilihat user, sudah lengkap dengan URL tautan & tur. */
    public static function topik(?string $role = null): array
    {
        $role = $role ?? session('user_role');
        $portal = HakAkses::portal($role);
        $hasil = [];
        foreach (config('panduan.topik', []) as $id => $t) {
            if (! self::boleh($t['untuk'] ?? [], $role) || ! self::syarat($t['syarat'] ?? null)) {
                continue;
            }
            $t['id'] = $id;
            $t['tautan'] = self::tautan($t['tautan'] ?? [], $portal, $role);
            $t['tur'] = self::tur($t['tur'] ?? null, $portal);
            $t['catatan'] = $t['catatan_peran'][$role] ?? null;
            $hasil[$id] = $t;
        }

        return $hasil;
    }

    /** FAQ yang boleh dilihat user. */
    public static function faq(?string $role = null): array
    {
        return array_values(array_filter(config('panduan.faq', []),
            fn ($f) => empty($f['untuk']) || self::boleh($f['untuk'], $role)));
    }

    /** Topik untuk tombol "?" di navbar berdasarkan route yang sedang dibuka (null = tidak ada). */
    public static function topikUntukRute(): ?string
    {
        try {
            $rute = Route::currentRouteName();
            if (! $rute) {
                return null;
            }
            foreach (self::topik() as $id => $t) {
                foreach ($t['bantuan'] ?? [] as $pola) {
                    if (\Illuminate\Support\Str::is($pola, $rute)) {
                        return $id;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::info('Panduan: topik bantuan gagal', ['pesan' => $e->getMessage()]);
        }

        return null;
    }

    /** Semua nama route yang dirujuk config (untuk tes). */
    public static function semuaRute(): array
    {
        $rute = [];
        foreach (config('panduan.topik', []) as $t) {
            foreach ($t['tautan'] ?? [] as $l) {
                $rute[] = $l[1];
            }
            $mulai = $t['tur']['mulai'] ?? null;
            foreach ((array) $mulai as $r) {
                $rute[] = $r;
            }
            foreach ($t['tur']['langkah'] ?? [] as $l) {
                if (str_starts_with($l[0], '@rute:')) {
                    $rute[] = substr($l[0], 6);
                }
            }
        }

        return array_values(array_unique(array_filter($rute)));
    }

    /** Tautan "Buka halamannya" yang boleh dibuka user ini. */
    private static function tautan(array $daftar, ?string $portal, ?string $role): array
    {
        $hasil = [];
        foreach ($daftar as $l) {
            [$label, $rute] = $l;
            if (isset($l['portal']) && $l['portal'] !== $portal) {
                continue;
            }
            if (isset($l['izin']) && ! HakAkses::punyaSalahSatu($l['izin'], $role)) {
                continue;
            }
            if (! self::syarat($l['syarat'] ?? null)) {
                continue;
            }
            if (! Route::has($rute)) {
                continue;
            }
            $hasil[] = ['label' => $label, 'url' => route($rute, $l['query'] ?? [])];
        }

        return $hasil;
    }

    /** Tur siap pakai di browser: URL halaman awal + langkah dengan selektor CSS. */
    private static function tur(?array $tur, ?string $portal): ?array
    {
        if (! $tur || empty($tur['langkah']) || ! self::syarat($tur['syarat'] ?? null)) {
            return null;
        }
        $mulai = $tur['mulai'] ?? null;
        if (is_array($mulai)) {
            $mulai = $mulai[$portal] ?? null;
            if (! $mulai) {
                return null;
            }
        }
        if ($mulai && ! Route::has($mulai)) {
            return null;
        }
        $langkah = [];
        foreach ($tur['langkah'] as [$el, $teks]) {
            if (str_starts_with($el, '@rute:')) {
                $r = substr($el, 6);
                if (! Route::has($r)) {
                    continue;
                }
                $el = '#layout-menu a[href="' . route($r) . '"]';
            }
            $langkah[] = ['el' => $el, 'teks' => $teks];
        }

        return $langkah ? ['url' => $mulai ? route($mulai) : null, 'langkah' => $langkah] : null;
    }

    /** Syarat tambahan tautan, sama dengan kondisi menunya di sidebar. */
    private static function syarat(?string $syarat): bool
    {
        try {
            return match ($syarat) {
                null => true,
                'pesan' => PesanPribadi::bolehPakai(),
                'absensi' => Absensi::aktif(),
                'pic_magang' => Absensi::siap() && PicMagang::kantorDipegang((int) session('user_id')) !== null,
                default => false,
            };
        } catch (\Throwable $e) {
            return false;
        }
    }
}

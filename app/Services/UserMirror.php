<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Menyimpan salinan (mirror) user dari API gudang ke tabel users lokal.
 * Semua method aman dipanggil: jika gagal hanya dicatat di log, tidak pernah melempar error,
 * supaya login dan halaman lain tetap berjalan walau sinkronisasi bermasalah.
 */
class UserMirror
{
    public static function sync(?array $data, bool $login = false): ?User
    {
        if (empty($data['id']) || empty($data['email'])) {
            return null;
        }

        try {
            // email unik: lepaskan dari mirror lama dengan id berbeda (email pernah dipindah di gudang)
            User::where('email', $data['email'])->where('id', '!=', $data['id'])
                ->update(['email' => 'stale-' . $data['id'] . '-' . time() . '@mirror.local']);

            $user = User::firstOrNew(['id' => (int) $data['id']]);
            $user->fill([
                'name' => $data['name'] ?? $user->name ?? '-',
                'email' => $data['email'],
                'role' => $data['role'] ?? $user->role,
                'status' => $data['status'] ?? $user->status,
                'photo' => $data['photo'] ?? null,
                'nohp' => $data['nohp'] ?? $user->nohp,
                'id_telegram' => $data['id_telegram'] ?? null,
                'synced_at' => now(),
            ]);
            if ($login) {
                $user->last_login_at = now();
            }
            $user->save();

            return $user;
        } catch (\Throwable $e) {
            Log::warning('UserMirror sync gagal untuk user ' . $data['id'] . ': ' . $e->getMessage());

            return null;
        }
    }

    private const KUNCI_SEGAR = 'user-mirror:segar';

    /** Maksimal user yang disegarkan per putaran (jatah API gudang 60 request/menit dipakai bersama). */
    public const PER_PUTARAN = 10;

    /** Sudah lebih dari $jedaDetik sejak status semua user terakhir disegarkan dari gudang. */
    public static function perluSegar(int $jedaDetik): bool
    {
        return time() - (int) Cache::get(self::KUNCI_SEGAR, 0) >= $jedaDetik;
    }

    /**
     * Segarkan data (terutama status aktif / nonaktif) semua user di mirror dari API gudang.
     * API gudang butuh token login, jadi hanya bisa dari request user yang sedang login (tidak dari scheduler).
     * Dibatasi sekali per $jedaDetik; gudang tidak terhubung / token ditolak = berhenti, mirror tetap seperti semula.
     *
     * @return int jumlah user yang diperbarui
     */
    public static function segarkanStatus(?string $token, int $jedaDetik = 300): int
    {
        if (! $token || ! self::perluSegar($jedaDetik)) {
            return 0;
        }
        $kunci = Cache::lock('user-mirror:segar:jalan', 120);
        if (! $kunci->get()) {
            return 0;
        }
        $n = 0;
        try {
            // API gudang dibatasi 60 request/menit per IP, dan semua user web ini berbagi satu IP server:
            // segarkan per kelompok kecil (yang paling lama tidak disinkron dulu), bukan semua user sekaligus.
            $ids = User::where('email', 'not like', 'stale-%')->orderByRaw('synced_at IS NOT NULL')->orderBy('synced_at')
                ->limit(self::PER_PUTARAN)->pluck('id');
            foreach ($ids as $id) {
                try {
                    $res = \ApiResponse::get('/api/get-user/' . $id, $token);
                } catch (\Throwable $e) {
                    Log::info('Segarkan status user berhenti: gudang tidak terhubung. ' . $e->getMessage());
                    break;
                }
                if (in_array($res->status(), [401, 403, 429], true)) {
                    break; // token ditolak / jatah request gudang habis: coba lagi di putaran berikutnya
                }
                $data = $res->successful() ? $res->json() : null;
                if (is_array($data) && ! empty($data['id']) && self::sync($data)) {
                    Cache::forget("user_{$id}");
                    $n++;
                }
            }
            Cache::put(self::KUNCI_SEGAR, time(), now()->addDay());
        } finally {
            $kunci->release();
        }

        return $n;
    }

    private const KUNCI_MITRA = 'user-mirror:mitra';

    /**
     * Salin semua akun mitra dari gudang (GET /api/get-user-mitra, gudang v1.9.2) ke mirror.
     * Mirror biasanya hanya terisi saat login, jadi tanpa ini mitra yang belum pernah login tidak bisa
     * dipilih admin (booking atas nama mitra, halaman Role). Diambil ulang setiap halaman dibuka supaya
     * mitra yang baru dibuat di gudang langsung muncul (1 request, hanya halaman admin).
     * Gudang lama (404) / mati / token ditolak = diam, mirror tetap, lalu jeda $jedaGagal detik
     * supaya halaman tidak terus menunggu gudang yang bermasalah.
     *
     * @return int jumlah akun mitra yang disalin
     */
    public static function syncMitra(?string $token, int $jedaGagal = 60): int
    {
        if (! $token || Cache::has(self::KUNCI_MITRA)) {
            return 0;
        }
        try {
            $res = \ApiResponse::get('/api/get-user-mitra', $token);
        } catch (\Throwable $e) {
            Log::info('Sinkron akun mitra dilewati: gudang tidak terhubung. ' . $e->getMessage());
            Cache::put(self::KUNCI_MITRA, time(), $jedaGagal);

            return 0;
        }
        $daftar = $res->successful() ? $res->json() : null;
        if (! is_array($daftar)) {
            Cache::put(self::KUNCI_MITRA, time(), $jedaGagal);

            return 0;
        }
        $n = 0;
        foreach ($daftar as $data) {
            // jaga-jaga: hanya akun ber-role mitra di gudang yang disalin lewat jalur ini
            if (is_array($data) && ($data['role'] ?? null) === 'mitra' && self::sync($data)) {
                Cache::forget('user_' . $data['id']);
                $n++;
            }
        }

        return $n;
    }

    /** Data user dari mirror lokal (dipakai saat API gudang tidak bisa dihubungi). */
    public static function find($id): ?array
    {
        try {
            return User::find($id)?->toApiArray();
        } catch (\Throwable $e) {
            return null;
        }
    }
}

<?php

namespace App\Services;

use App\Models\User;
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

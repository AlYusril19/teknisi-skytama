<?php

namespace App\Models;

use ApiResponse;
use App\Services\UserMirror;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class UserApi extends Model
{
    // Disable Eloquent default table behavior
    protected $table = null;

    // Function to get user data from external API
    // Data yang berhasil diambil ikut disimpan ke mirror lokal (tabel users).
    // Jika API gudang gagal/menolak, dipakai data mirror agar nama dsb. tetap tampil.
    public static function getUserById($userId)
    {
        $cached = Cache::get("user_{$userId}");
        if (is_array($cached) && ! empty($cached['id'])) {
            return $cached;
        }

        try {
            $response = ApiResponse::get('/api/get-user/'.$userId);
            $data = json_decode($response->getBody(), true);
        } catch (\Throwable $e) {
            $response = null;
            $data = null;
        }

        if ($response && $response->successful() && is_array($data) && ! empty($data['id'])) {
            Cache::put("user_{$userId}", $data, 60);
            UserMirror::sync($data);

            return $data;
        }

        // API gagal: pakai mirror lokal (cache singkat supaya tidak membanjiri API yang sedang bermasalah)
        $mirror = UserMirror::find($userId);
        if ($mirror) {
            Cache::put("user_{$userId}", $mirror, 15);

            return $mirror;
        }

        return $data;
    }

    /**
     * Data profil terbaru untuk halaman akun (tanpa cache). API gudang dulu; bila gagal dipakai mirror lokal
     * supaya halaman tidak error, dan kunci profil selalu ada. Null = token login ditolak gudang (sesi harus login ulang).
     */
    public static function profil($userId): ?array
    {
        $data = null;
        try {
            $res = \Illuminate\Support\Facades\Http::withToken(session('api_token'))->acceptJson()->timeout(15)
                ->get(config('api.base_url') . '/api/get-user/' . $userId);
            if ($res->status() === 401) {
                \Illuminate\Support\Facades\Log::warning("Token gudang user {$userId} ditolak (401) saat membuka profil.");

                return null;
            }
            $data = $res->successful() ? $res->json() : null;
            if (! is_array($data) || empty($data['id'])) {
                \Illuminate\Support\Facades\Log::warning("API get-user gagal untuk profil user {$userId}: HTTP " . $res->status());
                $data = null;
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("API get-user tidak bisa dihubungi untuk profil user {$userId}: " . $e->getMessage());
        }

        if ($data) {
            Cache::put("user_{$userId}", $data, 60);
            UserMirror::sync($data);
        } else {
            $data = UserMirror::find($userId) ?? ['mirror' => true];
        }

        return $data + [
            'id' => (int) $userId, 'name' => session('user_name'), 'email' => session('user_email'), 'nohp' => session('nohp'),
            'alamat' => null, 'tanggal_lahir' => null, 'id_telegram' => session('id_telegram'), 'photo' => null,
        ];
    }

    public static function getUserByName($userName)
    {
        return Cache::remember("user_{$userName}", 60, function () use ($userName) {
            $response = ApiResponse::get('/api/get-username/'.$userName);
            return json_decode($response->getBody(), true);
        });
    }
}

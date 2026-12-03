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

    public static function getUserByName($userName)
    {
        return Cache::remember("user_{$userName}", 60, function () use ($userName) {
            $response = ApiResponse::get('/api/get-username/'.$userName);
            return json_decode($response->getBody(), true);
        });
    }
}

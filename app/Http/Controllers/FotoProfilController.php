<?php

namespace App\Http\Controllers;

use App\Services\KompresFoto;
use App\Services\UserMirror;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Ganti foto profil lewat server web ini (dulu browser langsung memanggil API Gudang dengan token terbuka di halaman).
 * Foto ukuran berapa pun dikompres ke JPEG kecil (Gudang hanya menerima jpeg/png/gif maks 2 MB),
 * lalu data user lokal (mirror & cache) disegarkan supaya foto lama yang sudah dihapus Gudang tidak tampil rusak.
 */
class FotoProfilController extends Controller
{
    public const SISI = 600;          // foto profil cukup 600 px
    public const BATAS_GUDANG = 2000; // KB, sedikit di bawah batas 2048 KB Gudang

    public function update(Request $request)
    {
        $request->validate([
            // batas besar hanya pengaman server; foto normal dari kamera HP (5–20 MB) tetap diterima
            'photo' => 'required|file|max:51200',
        ], [
            'photo.max' => 'Ukuran foto melebihi 50 MB.',
        ]);

        try {
            $mutu = 85;
            do {
                $f = KompresFoto::kompres($request->file('photo'), self::SISI, true, $mutu);
                $mutu -= 15;
            } while (strlen($f['biner']) > self::BATAS_GUDANG * 1024 && $mutu >= 40);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        try {
            $res = Http::withToken(session('api_token'))->timeout(30)
                ->attach('photo', $f['biner'], 'profil.jpg', ['Content-Type' => 'image/jpeg'])
                ->post(config('api.base_url') . '/api/user/profile-update', ['_method' => 'PUT']);
        } catch (\Throwable $e) {
            Log::warning('Ganti foto profil gagal terhubung ke Gudang: ' . $e->getMessage());

            return response()->json(['message' => 'Server Gudang tidak bisa dihubungi. Coba lagi nanti.'], 502);
        }

        if (! $res->successful()) {
            $pesan = $res->json('message') ?: 'Gudang menolak foto (kode ' . $res->status() . ').';

            return response()->json(['message' => 'Gagal menyimpan foto: ' . $pesan], $res->status() === 422 ? 422 : 502);
        }

        $this->segarkanUser($res->json('photo_url'));

        return response()->json([
            'message' => 'Foto profil berhasil diperbarui!',
            'photo_url' => $res->json('photo_url'),
            'ukuran_kb' => (int) ceil(strlen($f['biner']) / 1024),
        ]);
    }

    /** Ambil ulang data user dari Gudang: mirror lokal, cache dan session ikut memakai path foto baru. */
    private function segarkanUser(?string $photoUrl): void
    {
        $id = (int) session('user_id');
        Cache::forget("user_{$id}");
        // path foto baru dari balasan gudang ("/storage/photos/x.jpg" → "photos/x.jpg"): mirror langsung benar
        // walau get-user sesudahnya gagal (mis. jatah request API gudang sedang habis)
        $path = $photoUrl ? ltrim(preg_replace('#^.*?/storage/#', '', (string) parse_url($photoUrl, PHP_URL_PATH)), '/') : null;
        if ($path) {
            \App\Models\User::whereKey($id)->update(['photo' => $path]);
            session(['user_photo' => $path]);
        }
        try {
            $data = \ApiResponse::get('/api/get-user/' . $id)->json();
            if (is_array($data) && ! empty($data['id'])) {
                UserMirror::sync($data);
                session(['user_photo' => $data['photo'] ?? null]);
            }
        } catch (\Throwable $e) {
            Log::info('Data user belum tersegarkan setelah ganti foto: ' . $e->getMessage());
        }
    }
}

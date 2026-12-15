<?php

namespace App\Http\Controllers;

use App\Models\UserApi;
use App\Services\HakAkses;

/**
 * Popup profil rekan (klik foto/nama di komentar laporan, reimburse, work order).
 * Data dari Gudang (UserApi::getUserById, jatuh ke mirror lokal bila Gudang gagal).
 * Hanya data kerja: nama, foto, role, status, email, no HP. Alamat, tanggal lahir & ID Telegram tidak dikirim.
 */
class ProfilRekanController extends Controller
{
    public function show(int $user)
    {
        $data = UserApi::getUserById($user);
        if (! is_array($data) || empty($data['id'])) {
            return response()->json(['message' => 'User tidak ditemukan.'], 404);
        }

        // mitra hanya melihat profil staf Skytama, bukan sesama mitra
        $saya = HakAkses::portal(session('user_role'));
        if ($saya === 'mitra' && strtolower((string) ($data['role'] ?? '')) === 'mitra' && (int) $data['id'] !== (int) session('user_id')) {
            return response()->json(['message' => 'Tidak diizinkan.'], 403);
        }

        return response()->json([
            'id' => (int) $data['id'],
            'name' => $data['name'] ?? '-',
            'email' => $data['email'] ?? null,
            'nohp' => $data['nohp'] ?? null,
            'role' => HakAkses::peran(HakAkses::peranUntuk($data['id'], $data['role'] ?? null))['nama'] ?? ucfirst((string) ($data['role'] ?? '')),
            'status' => $data['status'] ?? null,
            'photo' => ! empty($data['photo']) ? config('api.base_url').'/storage/'.$data['photo'] : null,
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\UserMirror;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

class LoginController extends Controller
{
    public function loginForm() {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        // Validasi input form
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        // Request ke API login web Laravel lama
        $urlApi = env('APP_URL_API');
        $response = Http::post($urlApi . '/api/login', [
            'email' => $request->email,
            'password' => $request->password,
        ]);

        // Jika berhasil login
        if ($response->successful()) {
            $token = $response->json()['token'];
            $user = $response->json()['user']; // Ambil data user dari response

            // cegah session fixation: id session baru setiap login
            $request->session()->regenerate();

            // Simpan token dan data user di session
            session([
                'api_token' => $token,
                'user_id' => $user['id'],
                'user_name' => $user['name'],
                'user_role' => $user['role'],
                'user_email' => $user['email'],
                'user_photo' => $user['photo'],
                'id_telegram' => $user['id_telegram'],
                'nohp' => $user['nohp'],
                // dipakai middleware IdleTimeout (logout otomatis saat tidak ada aktivitas)
                'last_activity_at' => time(),
            ]);

            // status aktif
            if ($user['status'] === 'aktif') {
                // simpan mirror user dari API gudang ke tabel users lokal & tandai login di guard web.
                // Gagal sync tidak menghentikan login (session API di atas tetap jadi acuan utama).
                $mirror = UserMirror::sync($user, true);
                if ($mirror) {
                    Auth::login($mirror);
                }

                // Redirect ke dashboard atau halaman lain
                if ($user['role'] === 'mitra') {
                    return redirect()->route('mitra.index')->with('success', 'Login successful');
                }
                if ($user['role'] === 'staff' || $user['role'] === 'magang') {
                    return redirect()->route('teknisi.index')->with('success', 'Login successful');
                }
                if ($user['role'] === 'admin' || $user['role'] === 'superadmin') {
                    return redirect()->route('admin.index')->with('success', 'Login successful');
                }
            } else {
                return view('layouts.app_sneat_error');
            }
        } else {
            return back()->with('error', 'Login failed. Please check your credentials.');
        }
    }


    public function logout(Request $request)
    {
        self::clearSession();

        if ($request->input('reason') === 'idle') {
            return redirect('/login')->with('error', self::pesanIdle());
        }

        return redirect('/login')->with('success', 'Logout berhasil.');
    }

    /** Hapus data login dari session (dipakai logout manual & logout otomatis karena idle). */
    public static function clearSession(): void
    {
        Auth::logout();
        session()->forget([
            'api_token', 'user_id', 'user_name', 'user_role', 'user_email',
            'user_photo', 'id_telegram', 'nohp', 'last_activity_at',
        ]);
        session()->regenerateToken();
    }

    public static function pesanIdle(): string
    {
        $menit = (int) config('session.idle_timeout', 10);

        return "Sesi berakhir karena tidak ada aktivitas selama {$menit} menit. Silakan login kembali.";
    }
}

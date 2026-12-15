<?php

namespace App\Http\Controllers;

use App\Services\HakAkses;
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
        $urlApi = config('api.base_url');
        $response = Http::post($urlApi . '/api/login', [
            'email' => $request->email,
            'password' => $request->password,
        ]);

        // Jika berhasil login
        if ($response->successful()) {
            $token = $response->json()['token'];
            $user = $response->json()['user']; // Ambil data user dari response

            // akun nonaktif di gudang: tolak SEBELUM session diisi (dulu session sudah terisi lalu hanya tampil halaman error,
            // sehingga user nonaktif tetap bisa membuka halaman lain). Status mirror lokal ikut diperbarui.
            if (! self::statusAktif($user['status'] ?? null)) {
                UserMirror::sync($user);

                return redirect('/login')->with('error', self::PESAN_NONAKTIF);
            }

            // cegah session fixation: id session baru setiap login
            $request->session()->regenerate();

            // Simpan token dan data user di session
            session([
                'api_token' => $token,
                'user_id' => $user['id'],
                'user_name' => $user['name'],
                // role efektif di web ini (bisa diatur superadmin), role asli dari gudang tetap disimpan
                'user_role' => HakAkses::peranUntuk($user['id'], $user['role']),
                'user_role_gudang' => $user['role'],
                'user_email' => $user['email'],
                'user_photo' => $user['photo'],
                'id_telegram' => $user['id_telegram'],
                'nohp' => $user['nohp'],
                // dipakai middleware IdleTimeout (logout otomatis saat tidak ada aktivitas)
                'last_activity_at' => time(),
            ]);

            // simpan mirror user dari API gudang ke tabel users lokal & tandai login di guard web.
            // Gagal sync tidak menghentikan login (session API di atas tetap jadi acuan utama).
            $mirror = UserMirror::sync($user, true);
            if ($mirror) {
                Auth::login($mirror);
            }

            // Redirect ke halaman pertama yang boleh dibuka role ini
            $halaman = HakAkses::halamanAwal(session('user_role'));
            if ($halaman) {
                return redirect($halaman)->with('success', 'Login successful');
            }

            // role belum diberi akses (mis. operator baru): jangan tampilkan halaman kosong
            $role = session('user_role');
            self::clearSession();

            return redirect('/login')->with('error', 'Akun Anda (role ' . $role . ') belum diberi akses ke web ini. Hubungi superadmin.');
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
        self::cabutTokenGudang((string) session('api_token'));
        Auth::logout();
        session()->forget([
            'api_token', 'user_id', 'user_name', 'user_role', 'user_role_gudang', 'user_email',
            'user_photo', 'id_telegram', 'nohp', 'last_activity_at',
        ]);
        session()->regenerateToken();
    }

    /**
     * Cabut token Gudang milik sesi ini (POST /api/auth/logout) agar token sesi yang sudah berakhir tidak
     * bisa dipakai lagi. Dulu token tetap berlaku selamanya. Gudang lambat / mati tidak menahan logout.
     */
    public static function cabutTokenGudang(string $token): void
    {
        if ($token === '') {
            return;
        }

        rescue(fn () => Http::withToken($token)->acceptJson()->connectTimeout(2)->timeout(3)
            ->post(config('api.base_url') . '/api/auth/logout'), report: false);
    }

    public const PESAN_NONAKTIF = 'Akun Anda nonaktif, tidak bisa login ke web ini. Hubungi admin.';

    /** Hanya status "aktif" yang boleh login (status dari API gudang / mirror lokal). */
    public static function statusAktif(?string $status): bool
    {
        return mb_strtolower(trim((string) $status)) === 'aktif';
    }

    public static function pesanIdle(): string
    {
        $menit = (int) config('session.idle_timeout', 10);

        return "Sesi berakhir karena tidak ada aktivitas selama {$menit} menit. Silakan login kembali.";
    }
}

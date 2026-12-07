<?php

namespace App\Http\Middleware;

use App\Http\Controllers\LoginController;
use App\Services\UserMirror;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sesi yang sudah login dihentikan bila akunnya kini nonaktif. Status dibaca dari mirror lokal (tabel users),
 * yang diperbarui saat login, saat data user diambil dari API gudang (UserApi), dan tiap 5 menit untuk semua user
 * (UserMirror::segarkanStatus, setelah respons terkirim). Status kosong (mirror belum ada)
 * tidak memblokir, supaya user lama yang belum pernah tersinkron tidak ikut terkunci.
 */
class TolakAkunNonaktif
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $request->session()->has('api_token') || ! $request->session()->get('user_id')) {
            return $next($request);
        }

        try {
            $status = DB::table('users')->where('id', (int) $request->session()->get('user_id'))->value('status');
        } catch (\Throwable $e) {
            return $next($request); // tabel / kolom belum siap: perilaku lama
        }

        if ($status !== null && trim($status) !== '' && ! LoginController::statusAktif($status)) {
            LoginController::clearSession();

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['message' => LoginController::PESAN_NONAKTIF, 'login_url' => route('login')], 401);
            }

            return redirect()->route('login')->with('error', LoginController::PESAN_NONAKTIF);
        }

        // status semua user disegarkan dari gudang paling lama tiap 5 menit, SETELAH respons terkirim (tidak memperlambat halaman):
        // akun yang dinonaktifkan di gudang ikut terputus & hilang dari semua pilihan user.
        if (UserMirror::perluSegar(300)) {
            $token = (string) $request->session()->get('api_token');
            app()->terminating(fn () => UserMirror::segarkanStatus($token, 300));
        }

        return $next($request);
    }
}

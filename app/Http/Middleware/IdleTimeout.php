<?php

namespace App\Http\Middleware;

use App\Http\Controllers\LoginController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logout otomatis jika user tidak beraktivitas selama config('session.idle_timeout') menit.
 * - Request dengan header X-Idle-Ignore (polling notifikasi/chat) tidak dihitung sebagai aktivitas,
 *   tetapi tetap dicek: jika sesi sudah habis, dibalas 401 agar browser diarahkan ke login.
 * - Aktivitas mouse/keyboard di browser dikirim lewat POST /sesi/ping (public/js/sesi-idle.js).
 */
class IdleTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        $menit = (int) config('session.idle_timeout', 10);

        if ($menit <= 0 || ! $request->hasSession() || ! $request->session()->has('api_token')) {
            return $next($request);
        }

        $last = (int) $request->session()->get('last_activity_at', 0);

        // +60 detik toleransi: browser melapor aktivitas maksimal sekali per menit
        if ($last > 0 && time() - $last > $menit * 60 + 60) {
            LoginController::clearSession();

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'message' => LoginController::pesanIdle(),
                    'idle' => true,
                    'login_url' => route('login'),
                ], 401);
            }

            return redirect()->route('login')->with('error', LoginController::pesanIdle());
        }

        // sesi lama (sebelum fitur ini) belum punya penanda: mulai hitung dari sekarang
        if ($last === 0 || ! $request->headers->has('X-Idle-Ignore')) {
            $request->session()->put('last_activity_at', time());
        }

        return $next($request);
    }
}

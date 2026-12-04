<?php

namespace App\Http\Middleware;

use App\Services\HakAkses;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * izin:a,b  -> lolos jika role user punya salah satu izin (superadmin selalu lolos).
 * Dipakai di halaman panel admin, menggantikan role:admin,superadmin.
 */
class IzinMiddleware
{
    public function handle(Request $request, Closure $next, ...$izin): Response
    {
        HakAkses::segarkanSesi();

        if (HakAkses::punyaSalahSatu($izin)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'Anda tidak punya akses ke fitur ini.');
        }
        $awal = HakAkses::halamanAwal(session('user_role'));
        if ($awal && $request->isMethod('GET') && rtrim($awal, '/') !== rtrim($request->url(), '/')) {
            return redirect($awal)->with('error', 'Anda tidak punya akses ke halaman tersebut.');
        }
        abort(403, 'Anda tidak punya akses ke halaman ini.');
    }
}

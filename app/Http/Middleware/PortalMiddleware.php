<?php

namespace App\Http\Middleware;

use App\Services\HakAkses;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** portal:teknisi / portal:mitra / portal:admin -> sesuai portal role efektif user. */
class PortalMiddleware
{
    public function handle(Request $request, Closure $next, string ...$portal): Response
    {
        HakAkses::segarkanSesi();

        if (in_array(HakAkses::portal(session('user_role')), $portal, true)) { // portal:admin,teknisi = salah satu
            return $next($request);
        }

        $awal = HakAkses::halamanAwal(session('user_role'));
        if ($awal && $request->isMethod('GET') && ! $request->expectsJson()) {
            return redirect($awal)->with('error', 'Anda tidak punya akses ke halaman tersebut.');
        }
        abort(403, 'Unauthorized');
    }
}

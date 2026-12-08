<?php

namespace App\Http\Middleware;

use App\Services\DivisiMagang;
use App\Services\HakAkses;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Halaman kelola Divisi Magang: admin magang yang sudah disetujui admin Skytama (role berizin penuh selalu boleh). */
class PengelolaMagang
{
    public function handle(Request $request, Closure $next): Response
    {
        HakAkses::segarkanSesi();
        if (DivisiMagang::siap() && DivisiMagang::bolehKelola()) {
            return $next($request);
        }
        if ($request->expectsJson() || ! $request->isMethod('GET')) {
            abort(403, 'Penunjukan Anda sebagai admin magang belum disetujui admin Skytama.');
        }

        return redirect()->route('divisi-magang.index')->with('error', 'Menu ini aktif setelah penunjukan Anda sebagai admin magang disetujui admin Skytama.');
    }
}

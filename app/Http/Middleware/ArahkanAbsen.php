<?php

namespace App\Http\Middleware;

use App\Services\ArahAbsen;
use App\Services\HakAkses;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Staf (portal teknisi / admin) yang membuka halaman web saat absen masuk sudah dibuka tetapi belum absen
 * diarahkan dulu ke Absen Saya. Hanya untuk buka halaman biasa (GET, bukan ajax / unduhan). Lihat ArahAbsen.
 */
class ArahkanAbsen
{
    public function handle(Request $request, Closure $next): Response
    {
        $uid = (int) session('user_id');
        if (! $uid || ! $request->isMethod('GET') || $request->ajax() || $request->expectsJson() || ! $request->acceptsHtml()) {
            return $next($request);
        }
        $tujuan = $request->header('Sec-Fetch-Dest');
        $rute = (string) optional($request->route())->getName();
        if (($tujuan && $tujuan !== 'document') || Str::startsWith($rute, ['absen-saya', 'login', 'logout'])) {
            return $next($request);
        }

        try {
            $portal = HakAkses::portal(session('user_role'));
            if (! in_array($portal, ['teknisi', 'admin'], true) || ! ArahAbsen::perlu($uid)) {
                session()->forget(ArahAbsen::SESI_TUJUAN);

                return $next($request);
            }
        } catch (Throwable $e) {
            Log::warning('Arahkan absen gagal: ' . $e->getMessage());

            return $next($request);
        }

        // hanya halaman HTML biasa yang dialihkan; gambar, unduhan, JSON, dan redirect dibiarkan
        $respon = $next($request);
        if ($respon->getStatusCode() !== 200 || ! str_contains((string) $respon->headers->get('Content-Type'), 'text/html')
            || $respon->headers->has('Content-Disposition')) {
            return $respon;
        }
        session([ArahAbsen::SESI_TUJUAN => $request->fullUrl()]);

        return redirect()->route($portal === 'admin' ? 'absen-saya-admin.index' : 'absen-saya.index');
    }
}

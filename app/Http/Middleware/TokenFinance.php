<?php

namespace App\Http\Middleware;

use App\Models\KlienIntegrasi;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akses API finance: Bearer token Sanctum milik KlienIntegrasi aktif, berkemampuan finance:baca,
 * dari IP yang diizinkan, dan (di production) lewat HTTPS. Tidak memakai sesi / login Gudang.
 */
class TokenFinance
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json'); // galat validasi selalu JSON 422, bukan redirect
        if (app()->environment('production') && config('finance.wajib_https') && ! $request->secure()) {
            return self::tolak('API finance hanya bisa diakses lewat HTTPS.', 403);
        }

        $bearer = (string) $request->bearerToken();
        $token = $bearer !== '' ? PersonalAccessToken::findToken($bearer) : null;
        $klien = $token?->tokenable;
        if (! $token || ! $klien instanceof KlienIntegrasi || ! $klien->aktif || ! $token->can(KlienIntegrasi::KEMAMPUAN)) {
            return self::tolak('Token tidak valid atau sudah dicabut.', 401);
        }
        if ($token->expires_at && $token->expires_at->isPast()) {
            return self::tolak('Token sudah kedaluwarsa.', 401);
        }
        if (! $klien->ipDiizinkan($request->ip())) {
            return self::tolak('IP ' . $request->ip() . ' tidak diizinkan untuk token ini.', 403);
        }

        $token->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('finance_klien', $klien);
        $request->attributes->set('finance_token', $token);

        return $next($request);
    }

    private static function tolak(string $pesan, int $status): Response
    {
        return response()->json(['pesan' => $pesan], $status);
    }
}

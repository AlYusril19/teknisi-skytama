<?php

namespace App\Services;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Pengganti halaman "419 Page Expired" untuk kiriman form (token CSRF kedaluwarsa).
 *
 * Halaman 419 bawaan adalah hasil POST, jadi Refresh mengirim ulang token lama dan 419 muncul terus.
 * Di sini dialihkan ke halaman GET. Form tidak diproses; user mengirim ulang sendiri.
 * AJAX/fetch tetap menerima 419 (ditangani public/js/sesi-idle.js).
 */
class FormKedaluwarsa
{
    private const RAHASIA = ['_token', '_method', 'password', 'password_confirmation', 'current_password', 'snmp_community'];

    public const PESAN_LOGIN = 'Sesi sudah berakhir. Silakan login lagi.';

    public const PESAN_ULANG = 'Halaman sudah kedaluwarsa, data belum tersimpan. Periksa isian lalu kirim ulang.';

    public static function alihkan(HttpException $e, Request $request): ?RedirectResponse
    {
        if ($e->getStatusCode() !== 419 || ! self::navigasi($request)) {
            return null;
        }

        if (! $request->session()->has('api_token')) {
            return redirect()->route('login')->withInput($request->only('email'))->with('error', self::PESAN_LOGIN);
        }

        // Form login lama, tetapi sudah masuk lewat tab lain: langsung ke halaman awalnya.
        if ($request->is('login')) {
            return redirect(HakAkses::halamanAwal(session('user_role')) ?? route('login'));
        }

        return redirect()->to(self::halamanAsal($request) ?? HakAkses::halamanAwal(session('user_role')) ?? route('login'))
            ->withInput($request->except(self::RAHASIA))->with('error', self::PESAN_ULANG);
    }

    /** Form biasa dari browser. fetch() tanpa header Accept tidak dikenali expectsJson(), jadi diperiksa sendiri. */
    private static function navigasi(Request $request): bool
    {
        return ! $request->ajax() && ! $request->expectsJson()
            && str_contains((string) $request->header('Accept'), 'text/html')
            && $request->header('Sec-Fetch-Mode', 'navigate') === 'navigate';
    }

    /** Halaman GET tempat form dibuka, hanya bila masih di web ini. */
    private static function halamanAsal(Request $request): ?string
    {
        $asal = (string) $request->headers->get('referer');

        return $asal !== '' && str_starts_with($asal, $request->getSchemeAndHttpHost() . '/') ? $asal : null;
    }
}

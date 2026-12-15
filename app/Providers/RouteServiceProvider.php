<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
        // API finance: per token (bukan per IP), lihat config/finance.php
        RateLimiter::for('finance', function (Request $request) {
            $token = $request->attributes->get('finance_token');

            return Limit::perMinute(config('finance.batas_per_menit', 120))->by($token ? 'finance-token-' . $token->id : 'finance-ip-' . $request->ip());
        });

        // absensi: batas per pengguna (login memakai sesi, bukan auth Laravel; tanpa ini semua staf satu IP kantor berbagi jatah)
        foreach (['absen-kirim' => 12, 'absen-wajah' => 6, 'absen-izin' => 10, 'absen-push' => 10, 'absen-push-uji' => 3] as $nama => $jatah) {
            RateLimiter::for($nama, function (Request $request) use ($jatah) {
                $uid = $request->hasSession() ? $request->session()->get('user_id') : null;

                return Limit::perMinute($jatah)->by($uid ? 'u' . $uid : 'ip' . $request->ip());
            });
        }

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}

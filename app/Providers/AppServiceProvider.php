<?php

namespace App\Providers;

use ApiResponse;
use App\Models\Pembayaran;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // NMS: driver probe (diganti driver palsu di tes)
        $this->app->bind(\App\Nms\Probe\PengujiPing::class, \App\Nms\Probe\PingSistem::class);
        $this->app->bind(\App\Nms\Probe\PengujiSnmp::class, \App\Nms\Probe\SnmpExt::class);
        $this->app->bind(\App\Nms\Probe\PengujiMikrotik::class, \App\Nms\Probe\RouterOsApi::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // web memakai Bootstrap (Sneat): links() tanpa argumen jangan jatuh ke template Tailwind bawaan Laravel
        \Illuminate\Pagination\Paginator::useBootstrapFive();

        // Composer '*' dijalankan untuk SETIAP view (layout, partial, pagination, include...).
        // Data dihitung sekali per request lalu dipakai ulang, supaya tidak ada
        // puluhan request ke API /api/get-user dan query pembayaran dalam satu halaman.
        $shared = null;

        view()->composer('*', function ($view) use (&$shared) {
            if ($shared === null) {
                $userId = session('user_id');
                // cache singkat + cadangan mirror lokal: bila API gudang gagal, foto & ID Telegram tidak ikut hilang
                $user = $userId ? (\App\Models\UserApi::getUserById($userId) ?? []) : [];

                $shared = [
                    'userName' => session('user_name'),
                    'userRole' => session('user_role'),
                    'userProfil' => $user['photo'] ?? null,
                    'idTele' => $user['id_telegram'] ?? null,
                    // informasi pembayaran pending pelanggan
                    'pembayaranCount' => $userId ? Pembayaran::where('status', 'pending')->count() : 0,
                ];
            }

            $view->with($shared);
        });
    }
}

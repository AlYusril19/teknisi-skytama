<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use RuntimeException;

trait CreatesApplication
{
    /**
     * Creates the application.
     *
     * Pengaman: tes memakai RefreshDatabase (mengosongkan database). Tes hanya boleh berjalan
     * pada database yang namanya berakhiran "_test" (lihat phpunit.xml), tidak pernah database kerja / production.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        if ($app->configurationIsCached()) {
            throw new RuntimeException('Konfigurasi ter-cache (bootstrap/cache/config.php). Jalankan "php artisan config:clear" sebelum menjalankan tes.');
        }
        $koneksi = config('database.default');
        $database = (string) config("database.connections.{$koneksi}.database");
        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Tes dihentikan: database \"{$database}\" bukan database uji (harus berakhiran _test).");
        }

        return $app;
    }
}

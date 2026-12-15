<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Membuat sepasang kunci VAPID untuk notifikasi push web (absensi tahap A4). Hanya menampilkan kunci;
 * salin sendiri ke .env. Jangan membuat ulang setelah dipakai: semua langganan lama tidak berlaku lagi.
 */
class VapidAbsenCommand extends Command
{
    protected $signature = 'absen:vapid';

    protected $description = 'Buat kunci VAPID untuk notifikasi push web (salin hasilnya ke .env)';

    public function handle(): int
    {
        if (! class_exists(\Minishlink\WebPush\VAPID::class)) {
            $this->error('Paket minishlink/web-push belum terpasang. Jalankan composer install.');

            return self::FAILURE;
        }
        if (config('webpush.public_key')) {
            $this->warn('VAPID_PUBLIC_KEY sudah terisi. Kunci baru membuat semua langganan push lama tidak berlaku.');
            if (! $this->confirm('Tetap buat kunci baru?', false)) {
                return self::SUCCESS;
            }
        }
        try {
            $k = \Minishlink\WebPush\VAPID::createVapidKeys();
        } catch (\Throwable $e) {
            $this->error('Kunci tidak bisa dibuat: ' . $e->getMessage());
            if (PHP_OS_FAMILY === 'Windows' && ! getenv('OPENSSL_CONF')) {
                $this->line('Di Windows (XAMPP) OpenSSL butuh file konfigurasi. Jalankan di PowerShell:');
                $this->line('  $env:OPENSSL_CONF="' . str_replace('/', '\\', dirname(PHP_BINARY)) . '\\extras\\ssl\\openssl.cnf"; php artisan absen:vapid');
            }

            return self::FAILURE;
        }
        $this->line('Salin dua baris ini ke .env, lalu jalankan php artisan config:clear (atau config:cache):');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY=' . $k['publicKey']);
        $this->line('VAPID_PRIVATE_KEY=' . $k['privateKey']);
        $this->newLine();
        $this->line('Opsional: VAPID_SUBJECT=mailto:alamat-email-admin (bawaan: APP_URL).');

        return self::SUCCESS;
    }
}

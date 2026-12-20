<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // pemantau gangguan jaringan (baca API Billing). Butuh cron: * * * * * php artisan schedule:run
        $schedule->command('fsm:pantau-jaringan')->everyFiveMinutes()->withoutOverlapping(10);
        // pengingat jadwal kerja esok hari (jam diatur di Pengaturan KPI; sekali per hari)
        // detak: halaman Status Server memeriksa cron schedule:run masih berjalan
        $schedule->call(fn () => \Illuminate\Support\Facades\Cache::forever(\App\Services\KondisiServer::KUNCI_DETAK, time()))->everyMinute()->name('detak-scheduler');
        // riwayat pusat notifikasi lebih dari 90 hari dihapus
        $schedule->call(fn () => \App\Services\PusatNotifikasi::bersihkan())->dailyAt('02:30')->name('bersihkan-notifikasi')->withoutOverlapping();
        $schedule->command('fsm:ingat-jadwal')->everyFifteenMinutes()->withoutOverlapping(10);
        // absensi: selfie lewat batas simpan (bawaan 60 hari) & data wajah akun nonaktif dihapus
        $schedule->command('absen:bersihkan')->dailyAt('02:45')->withoutOverlapping(30);
        // absensi: catatan disiplin (tidak hadir / lupa absen pulang) yang muncul karena waktu berjalan
        $schedule->command('absen:catatan')->hourlyAt(5)->withoutOverlapping(30);
        // absensi: pengingat / teguran absen, tidak hadir & lupa absen pulang (tiap pesan sekali per orang per shift)
        $schedule->command('absen:jalankan')->everyMinute()->withoutOverlapping(10);
        // cadangan tutup otomatis WO & tiket bila tidak ada yang membuka web (tanpa Telegram; lonceng + push tetap)
        $schedule->command('fsm:tutup-otomatis')->everyFiveMinutes()->withoutOverlapping(10);
        // pengingat rekening pencairan reimburse yang belum diisi (integrasi finance), sekali per bulan menjelang akhir bulan
        // NMS (saklar NMS_AKTIF): ping + SNMP router tiap 5 menit, rollup tiap jam. Mati = perintah langsung selesai.
        $schedule->command('nms:kumpulkan')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
        $schedule->command('nms:rangkum')->hourlyAt(7)->withoutOverlapping(30);
        $schedule->command('finance:ingat-rekening')->monthlyOn(25, '08:00')->withoutOverlapping(10);
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

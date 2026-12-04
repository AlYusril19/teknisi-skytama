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
        $schedule->command('fsm:ingat-jadwal')->everyFifteenMinutes()->withoutOverlapping(10);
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

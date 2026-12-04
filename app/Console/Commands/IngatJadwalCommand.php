<?php

namespace App\Console\Commands;

use App\Services\RosterJadwal;
use Illuminate\Console\Command;

/** Pengingat jadwal kerja esok hari ke Telegram (sekali sehari setelah jam di Pengaturan KPI). */
class IngatJadwalCommand extends Command
{
    protected $signature = 'fsm:ingat-jadwal';

    protected $description = 'Kirim pengingat jadwal kerja esok hari ke staf yang terdaftar di Jadwal Kerja';

    public function handle(): int
    {
        try {
            $this->info('Pengingat terkirim ke ' . RosterJadwal::ingatkanBesok() . ' orang.');
        } catch (\Throwable $e) {
            $this->warn('Pengingat jadwal gagal: ' . $e->getMessage());
        }

        return self::SUCCESS;
    }
}
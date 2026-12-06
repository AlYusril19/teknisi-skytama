<?php

namespace App\Console\Commands;

use App\Services\PantauJaringan;
use Illuminate\Console\Command;

/** Catat pelanggan / router yang down dari API Billing (MikroTik). Dijadwalkan tiap 5 menit. */
class PantauJaringanCommand extends Command
{
    protected $signature = 'fsm:pantau-jaringan';

    protected $description = 'Pantau pelanggan & router yang down dari API Billing (dicatat sejak kapan down sampai pulih)';

    public function handle(): int
    {
        $r = PantauJaringan::jalankan();
        if ($r['error']) {
            $this->warn($r['error']);

            return self::SUCCESS; // Billing mati bukan kegagalan jadwal
        }
        if (! empty($r['basi'])) {
            $this->warn('Data monitoring Billing basi: tidak ada yang diubah.');

            return self::SUCCESS;
        }
        $this->info("Baru down {$r['baru']}, pulih {$r['pulih']}, router down {$r['router_down']}, router pulih {$r['router_pulih']}.");

        return self::SUCCESS;
    }
}

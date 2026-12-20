<?php

namespace App\Console\Commands;

use App\Nms\Pengumpul;
use App\Nms\Rangkuman;
use Illuminate\Console\Command;

/** NMS: rollup sampel per jam & per hari, hapus data lama (scheduler tiap jam). */
class NmsRangkumCommand extends Command
{
    protected $signature = 'nms:rangkum';

    protected $description = 'NMS: rangkum sampel (rollup jam/hari) dan hapus data lama';

    public function handle(Rangkuman $rangkuman): int
    {
        if (! Pengumpul::aktif()) {
            $this->info('NMS tidak aktif.');

            return self::SUCCESS;
        }
        $h = $rangkuman->jalankan();
        $this->info("rollup jam {$h['jam']}, hari {$h['hari']}; dihapus mentah {$h['hapus']['mentah']}, jam {$h['hapus']['jam']}, hari {$h['hapus']['hari']}");

        return self::SUCCESS;
    }
}

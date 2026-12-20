<?php

namespace App\Console\Commands;

use App\Nms\Pengumpul;
use Illuminate\Console\Command;

/** NMS: satu putaran ping + SNMP + analisis ring (scheduler tiap 5 menit). Saklar NMS_AKTIF. */
class NmsKumpulkanCommand extends Command
{
    protected $signature = 'nms:kumpulkan';

    protected $description = 'NMS: kumpulkan sampel ping & SNMP perangkat jaringan, perbarui status & riwayat';

    public function handle(Pengumpul $pengumpul): int
    {
        $h = $pengumpul->jalankan();
        if (! $h['aktif']) {
            $this->info('NMS tidak aktif (NMS_AKTIF=false atau migrasi belum dijalankan).');

            return self::SUCCESS;
        }
        $this->info("{$h['perangkat']} perangkat, {$h['lama_detik']} detik, link putus {$h['tautan_putus']}, kejadian baru {$h['kejadian']['buka']}, selesai {$h['kejadian']['tutup']}");
        foreach ($h['catatan'] as $c) {
            $this->warn($c);
        }

        return self::SUCCESS;
    }
}

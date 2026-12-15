<?php

namespace App\Console\Commands;

use App\Services\CatatanAbsen;
use Illuminate\Console\Command;

/**
 * Absensi tahap A3: perbarui catatan disiplin absen (tidak hadir, lupa absen pulang, dll.) untuk 2 hari terakhir.
 * Dijadwalkan tiap jam; aman dijalankan berulang (catatan yang sama tidak dibuat dua kali).
 */
class CatatanAbsenCommand extends Command
{
    protected $signature = 'absen:catatan {--hari=2 : Jumlah hari ke belakang}';

    protected $description = 'Perbarui catatan disiplin absensi (telat, tidak hadir, lupa pulang, pulang cepat)';

    public function handle(): int
    {
        $n = CatatanAbsen::sinkronSemua(max(0, (int) $this->option('hari')));
        $this->info($n . ' hari-orang diperiksa.');

        return self::SUCCESS;
    }
}

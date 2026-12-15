<?php

namespace App\Console\Commands;

use App\Services\PengingatAbsen;
use Illuminate\Console\Command;

/**
 * Absensi tahap A4: pengingat & teguran absen, penandaan tidak hadir / lupa absen pulang (docs/RANCANGAN-ABSENSI.md §3.5).
 * Dijadwalkan tiap menit; tiap pesan dikirim sekali per orang per shift.
 */
class JalankanAbsenCommand extends Command
{
    protected $signature = 'absen:jalankan';

    protected $description = 'Pengingat absen, teguran, tidak hadir, dan lupa absen pulang (tiap menit)';

    public function handle(): int
    {
        $h = PengingatAbsen::jalankan();
        $this->info("ingat {$h['ingat']}, tegur {$h['tegur']}, tidak hadir {$h['tidak_hadir']}, lupa pulang {$h['lupa_pulang']}");

        return self::SUCCESS;
    }
}

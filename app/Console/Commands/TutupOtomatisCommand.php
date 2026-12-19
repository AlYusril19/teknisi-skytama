<?php

namespace App\Console\Commands;

use App\Services\TutupOtomatis;
use Illuminate\Console\Command;

/**
 * Cadangan tutup otomatis WO & tiket terbengkalai bila tidak ada yang membuka web (pemicu utama: setelah respons web,
 * yang bisa mengirim Telegram). Tanpa token: peringatan lewat lonceng + push saja. Saklar kpi_tutup_otomatis_aktif.
 */
class TutupOtomatisCommand extends Command
{
    protected $signature = 'fsm:tutup-otomatis';

    protected $description = 'Tutup otomatis WO & tiket terbengkalai + peringatan sebelumnya';

    public function handle(): int
    {
        if (! TutupOtomatis::perluCek()) {
            $this->info(TutupOtomatis::aktif() ? 'Baru saja dijalankan, dilewati.' : 'Tutup otomatis tidak aktif.');

            return self::SUCCESS;
        }
        $h = TutupOtomatis::jalankan();
        $this->info("peringatan {$h['ingat']}, WO ditutup {$h['tutup_wo']}, tiket ditutup {$h['tutup_tiket']}");

        return self::SUCCESS;
    }
}

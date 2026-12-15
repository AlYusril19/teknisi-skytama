<?php

namespace App\Console\Commands;

use App\Services\AbsenWajah;
use Illuminate\Console\Command;

/**
 * Absensi tahap A2: hapus file selfie absen yang lebih tua dari pengaturan absen_foto_simpan_hari (bawaan 60 hari)
 * dan data wajah milik akun nonaktif. Catatan absen (jam, lokasi, hasil wajah) tetap ada. Dijadwalkan harian.
 */
class BersihkanAbsenCommand extends Command
{
    protected $signature = 'absen:bersihkan';

    protected $description = 'Hapus selfie absensi lama dan data wajah akun nonaktif';

    public function handle(): int
    {
        $h = AbsenWajah::bersihkan();
        $this->info($h['selfie'] . ' selfie dihapus, ' . $h['wajah'] . ' data wajah akun nonaktif dihapus.');
        $this->info(\App\Services\PengingatAbsen::bersihkan() . ' penanda pengingat lama dihapus.');

        return self::SUCCESS;
    }
}

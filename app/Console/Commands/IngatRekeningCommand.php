<?php

namespace App\Console\Commands;

use App\Models\Reimburse;
use App\Models\RekeningUser;
use App\Models\UserApi;
use App\Services\PusatNotifikasi;
use Illuminate\Console\Command;

/**
 * Pengingat menjelang akhir bulan: teknisi dengan reimburse disetujui bulan ini tapi belum mengisi rekening pencairan.
 * Dijadwalkan sekali per bulan (tanggal 25). Hanya mengirim pemberitahuan, tidak mengubah data.
 */
class IngatRekeningCommand extends Command
{
    protected $signature = 'finance:ingat-rekening {--coba : Hanya tampilkan daftar, tanpa mengirim}';

    protected $description = 'Ingatkan teknisi yang punya reimburse disetujui bulan ini tapi belum mengisi rekening';

    public function handle(): int
    {
        $sudahIsi = RekeningUser::pluck('user_id');
        $userIds = Reimburse::where('status', 'disetujui')->where('diproses_pada', '>=', now()->startOfMonth())
            ->whereNotIn('user_id', $sudahIsi)->distinct()->pluck('user_id')->map(fn ($id) => (int) $id);

        $this->info($userIds->count() . ' user belum mengisi rekening.');
        if ($this->option('coba') || $userIds->isEmpty()) {
            $this->line($userIds->implode(', '));

            return self::SUCCESS;
        }

        $judul = 'Isi rekening pencairan reimburse';
        $isi = 'Reimburse Anda bulan ini sudah disetujui dan akan dicairkan di akhir bulan, tapi rekening pencairan belum diisi.'
            . "\nIsi di Profil > Rekening.";
        foreach ($userIds as $uid) {
            $chatId = trim((string) (UserApi::getUserById($uid)['id_telegram'] ?? ''));
            if ($chatId !== '') {
                sendMessage($isi, $chatId, $uid); // ikut tercatat di pusat notifikasi
            } else {
                PusatNotifikasi::catat([$uid], 'rekening', $judul, $isi, route('teknisi.create') . '?menu=rekening');
            }
        }

        return self::SUCCESS;
    }
}

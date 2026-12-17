<?php

namespace App\Http\Controllers;

use App\Services\KondisiServer;
use Illuminate\Support\Facades\Cache;

/** Status Server: apa yang kurang di server agar web berjalan normal (hanya membaca). */
class StatusServerController extends Controller
{
    public function index()
    {
        if (request()->boolean('segarkan')) {
            Cache::forget('sistem:ukuran-folder');
        }
        $hasil = KondisiServer::periksa();

        return view('admin.status_server', [
            'hasil' => $hasil,
            'jumlah' => KondisiServer::ringkas($hasil),
            'scheduler' => KondisiServer::statusScheduler(),
            'panduan' => self::panduan(),
        ]);
    }

    /** Isi popup Panduan server; bagian khusus teknisi ada di sini. */
    private static function panduan(): array
    {
        return \App\Services\PanduanServer::untukServer([
            'tugas' => [
                'Pemantau gangguan jaringan (fsm:pantau-jaringan, tiap 5 menit) dan pengingat jadwal (tiap 15 menit).',
                'Absensi: jalankan otomatis tiap menit, catatan tiap jam, bersihkan data lama (02:45).',
                'Bersihkan riwayat notifikasi (02:30) dan pengingat rekening finance (tanggal 25, 08:00).',
                'Penanda scheduler hidup tiap menit (dibaca halaman ini).',
            ],
            'antrean' => config('queue.default') === 'sync'
                ? 'Antrean sync: notifikasi dikirim langsung, tidak perlu worker/supervisor.'
                : 'Antrean ' . config('queue.default') . ': jalankan worker php artisan queue:work lewat systemd/supervisor, atau set QUEUE_CONNECTION=sync.',
        ]);
    }

    /** Skrip pemasang scheduler (.sh) yang disusun untuk server ini; dijalankan admin sendiri dengan sudo. */
    public function skripCron()
    {
        return response(\App\Services\PanduanCron::skrip(), 200, [
            'Content-Type' => 'text/x-shellscript; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="pasang-scheduler.sh"',
        ]);
    }
}

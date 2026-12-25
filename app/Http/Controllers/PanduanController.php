<?php

namespace App\Http\Controllers;

use App\Services\HakAkses;
use App\Services\Panduan;

/** Halaman Panduan: semua role yang login, isi disaring sesuai role & izin (config/panduan.php). */
class PanduanController extends Controller
{
    public function index()
    {
        $portal = HakAkses::portal(session('user_role'));
        $topik = Panduan::topik();
        $kelompok = [];
        foreach ($topik as $id => $t) {
            $kelompok[$t['kelompok'] ?? 'mulai'][$id] = $t;
        }
        // urutan kelompok mengikuti config
        $urutan = array_intersect_key(config('panduan.kelompok', []), $kelompok);

        return view('panduan.index', [
            'layout' => match ($portal) {
                'admin' => 'layouts.app_sneat_admin',
                'mitra' => 'layouts.app_sneat_mitra',
                default => 'layouts.app_sneat',
            },
            'topik' => $topik,
            'kelompok' => $kelompok,
            'namaKelompok' => $urutan,
            'faq' => Panduan::faq(),
            'sinonim' => config('panduan.sinonim', []),
            'q' => trim((string) request('q', '')),
        ]);
    }
}

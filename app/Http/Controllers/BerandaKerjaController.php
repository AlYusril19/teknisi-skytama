<?php

namespace App\Http\Controllers;

use App\Services\AntreanKerja;
use App\Services\MenuModul;

/**
 * C6: Beranda Kerja — antrean pekerjaan sesuai izin user. Terbuka untuk semua role berportal admin
 * (tanpa izin khusus). Bila menu per modul menyala (MenuModul), alamat yang sama menampilkan Beranda Modul; isi kartu disaring per izin di AntreanKerja. Dashboard keuangan lama (/admin) tidak berubah.
 */
class BerandaKerjaController extends Controller
{
    public function index()
    {
        if (MenuModul::aktif()) {
            return view('admin.beranda_modul', MenuModul::beranda());
        }
        $kartu = collect(AntreanKerja::kartu());

        return view('admin.beranda_kerja', [
            'grup' => $kartu->groupBy('grup'),
            'totalTunggu' => $kartu->sum('jumlah'),
        ]);
    }
}

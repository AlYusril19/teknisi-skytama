<?php

namespace App\Http\Controllers;

use App\Services\AntreanKerja;

/**
 * C6: Beranda Kerja — antrean pekerjaan sesuai izin user. Terbuka untuk semua role berportal admin
 * (tanpa izin khusus); isi kartu disaring per izin di AntreanKerja. Dashboard keuangan lama (/admin) tidak berubah.
 */
class BerandaKerjaController extends Controller
{
    public function index()
    {
        $kartu = collect(AntreanKerja::kartu());

        return view('admin.beranda_kerja', [
            'grup' => $kartu->groupBy('grup'),
            'totalTunggu' => $kartu->sum('jumlah'),
        ]);
    }
}

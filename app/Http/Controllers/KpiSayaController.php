<?php

namespace App\Http\Controllers;

use App\Models\KpiNilai;
use Illuminate\Http\Request;

/** Pengguna (teknisi / admin) melihat rincian KPI-nya sendiri (draf & terkunci), termasuk alasan koreksi / perubahan porsi. */
class KpiSayaController extends Controller
{
    public function index(Request $request)
    {
        $daftar = collect();
        try {
            $daftar = KpiNilai::with('periode')->where('user_id', session('user_id'))
                ->get()->sortByDesc(fn ($n) => $n->periode->periode)->values();
        } catch (\Throwable $e) {
            // tabel KPI belum dimigrasi: halaman tetap tampil kosong
        }
        $pilih = $daftar->firstWhere('id', (int) $request->query('id')) ?? $daftar->first();

        return view('teknisi.kpi_saya', ['daftar' => $daftar, 'n' => $pilih, 'admin' => $request->routeIs('kpi-saya-admin.*')]);
    }

}

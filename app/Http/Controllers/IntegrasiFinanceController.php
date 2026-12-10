<?php

namespace App\Http\Controllers;

use App\Models\KlienIntegrasi;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan → Integrasi Finance (khusus superadmin): token API finance v1.
 * Token ditampilkan sekali saat dibuat, disimpan ter-hash (Sanctum), dan bisa dicabut.
 */
class IntegrasiFinanceController extends Controller
{
    public function index()
    {
        $klien = KlienIntegrasi::with('tokens')->latest('id')->get();
        $log = DB::table('log_api_finance')->latest('id')->limit(50)->get();
        $namaKlien = $klien->pluck('nama', 'id');

        return view('admin.integrasi_finance_index', compact('klien', 'log', 'namaKlien'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nama' => 'required|string|max:100',
            'ip_diizinkan' => ['nullable', 'string', 'max:500', function ($attr, $nilai, $gagal) {
                foreach (array_filter(preg_split('/[\s,]+/', (string) $nilai)) as $ip) {
                    if (! filter_var($ip, FILTER_VALIDATE_IP)) {
                        $gagal('IP tidak valid: ' . $ip);
                    }
                }
            }],
        ]);
        $klien = KlienIntegrasi::create($data + ['aktif' => true, 'dibuat_oleh' => session('user_id')]);
        $token = $klien->createToken('finance-v1', [KlienIntegrasi::KEMAMPUAN]);
        Audit::catat('integrasi_finance.buat_token', $klien, null, 'Buat token API finance "' . $klien->nama . '"'
            . ($klien->ip_diizinkan ? ' (IP: ' . $klien->ip_diizinkan . ')' : ''));

        // token polos hanya dikirim sekali lewat flash, tidak pernah disimpan
        return redirect()->route('integrasi-finance.index')->with('token_baru', $token->plainTextToken)->with('success', 'Token dibuat. Salin sekarang, token tidak akan ditampilkan lagi.');
    }

    public function cabut(KlienIntegrasi $klien)
    {
        if (! $klien->aktif) {
            return back()->with('error', 'Token ini sudah dicabut.');
        }
        $klien->tokens()->delete();
        $klien->update(['aktif' => false, 'dicabut_oleh' => session('user_id'), 'dicabut_at' => now()]);
        Audit::catat('integrasi_finance.cabut_token', $klien, null, 'Cabut token API finance "' . $klien->nama . '"');

        return back()->with('success', 'Token "' . $klien->nama . '" dicabut. Web finance tidak bisa menarik data lagi dengan token itu.');
    }
}

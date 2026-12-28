<?php

namespace App\Http\Controllers;

use App\Services\PengaturanTagihan;
use App\Services\PersetujuanGaji;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Pengaturan Umum: saklar di luar perhitungan tagihan (tampilan admin, work order & tiket, persetujuan).
 * Dulu bagian dari halaman Pengaturan Tagihan. Izin (`pengaturan_tagihan`), kunci, dan tabel `pengaturan` tidak berubah.
 */
class PengaturanUmumController extends Controller
{
    /** Saklar yang boleh diubah semua pemegang izin halaman ini. */
    private const SAKLAR = ['beranda_kerja_awal', 'menu_modul', 'tema_pengguna', 'tampilan_baru', 'laporan_draf_otomatis_wo', 'laporan_wajib_wo', 'simpan_isian_laporan', 'catat_barang_wo', 'wo_proses_break', 'fsm_wajib_pelanggan_billing'];

    public function index()
    {
        return view('admin.admin_pengaturan_umum', ['nilai' => PengaturanTagihan::semua()]);
    }

    public function update(Request $request)
    {
        try {
            PengaturanTagihan::simpan(self::saklar($request), session('user_id'));
        } catch (\Throwable $e) {
            Log::error('Gagal menyimpan pengaturan umum: ' . $e->getMessage());

            return back()->withInput()->with('error', 'Pengaturan gagal disimpan. Pastikan migrasi sudah dijalankan.');
        }

        return redirect()->route('pengaturan-umum.index')->with('success', 'Pengaturan umum berhasil disimpan.');
    }

    /**
     * Nilai saklar dari form. Kunci yang tidak dikirim tidak ikut, jadi nilainya tidak berubah.
     * Dipakai juga oleh PengaturanTagihanController untuk form lama yang masih terbuka di browser.
     */
    public static function saklar(Request $request): array
    {
        $boleh = self::SAKLAR;
        // persetujuan pembayaran: hanya superadmin, agar admin tidak bisa mematikan pemeriksaan atas dirinya
        if (session('user_role') === 'superadmin') {
            $boleh[] = 'pembayaran_perlu_persetujuan';
            $boleh[] = 'saldo_mitra';
        }
        // persetujuan gaji: hanya yang memutuskan (superadmin / owner)
        if (PersetujuanGaji::pemutus()) {
            $boleh[] = 'gaji_perlu_persetujuan';
        }
        $data = [];
        foreach ($boleh as $kunci) {
            if ($request->has($kunci)) {
                $data[$kunci] = $request->boolean($kunci) ? '1' : '0';
            }
        }

        return $data;
    }
}

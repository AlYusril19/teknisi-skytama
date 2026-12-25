<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\LaporanKerja;
use App\Models\Penagihan;
use App\Models\Penjualan;
use App\Models\SaldoMitra;
use App\Models\UserApi;
use App\Services\PelangganMitra;
use App\Services\PembuatanTagihan;
use App\Services\SaldoMitraLayanan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PenagihanMitraController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $now = Carbon::now();
        // Ambil user_id dari session
        $userId = session('user_id');

        // Jika ada filter bulan dan tahun dari request, gunakan itu
        $bulanDipilih = $request->input('bulan', $now->month); // Default bulan sekarang
        $tahunDipilih = $request->input('tahun', $now->year); // Default tahun sekarang

        // semua pelanggan yang terhubung ke akun mitra ini (kosong = belum dihubungkan admin)
        ['ids' => $customerIds, 'keterangan' => $keteranganPelanggan] = PelangganMitra::untuk($userId);

        $penagihans = Penagihan::with('laporan_kerja.tagihan', 'penjualan', 'pembayaran')
            ->whereYear('tanggal_tagihan', $tahunDipilih)
            ->whereIn('customer_id', $customerIds)
            ->orderByRaw("FIELD(status, 'baru', 'angsur', 'lunas')")
            ->orderBy('tanggal_tagihan', 'desc')
            ->get();
        $saldoMitra = SaldoMitraLayanan::aktif() ? SaldoMitra::whereIn('customer_id', $customerIds)->get() : collect();

        return view('mitra.mitra_penagihan_index', compact('penagihans', 'tahunDipilih', 'saldoMitra', 'keteranganPelanggan'));
    }

    public function indexComingSoon(Request $request)
    {
        // Jika ada filter bulan dan tahun dari request, gunakan itu
        $now = Carbon::now();
        $bulanDipilih = $request->input('bulan', $now->month); // Default bulan sekarang
        $tahunDipilih = $request->input('tahun', $now->year); // Default tahun sekarang

        // Ambil user_id dari session
        $userId = session('user_id');
        // akun yang belum terhubung: daftar kosong (dulu customer_id null = memuat laporan pihak lain, lalu error)
        ['ids' => $customerIds, 'keterangan' => $keteranganPelanggan] = PelangganMitra::untuk($userId);

        $tagihan = LaporanKerja::with('tagihan')
            ->whereYear('tanggal_kegiatan', $tahunDipilih)
            ->whereIn('customer_id', $customerIds)
            ->where('status', 'selesai')
            ->whereNull('penagihan_id')
            ->get();
        // Mengambil data user teknisi dan tag teknisi
        foreach ($tagihan as $lap) {
            $lap->user = UserApi::getUserById($lap->user_id);
            $lap->support = getTeknisi($lap);
        }

        // gudang gagal menjawab: halaman tetap terbuka, pembelian barang diberi keterangan
        $tagihansBarang = [];
        $barangGagal = false;
        foreach ($customerIds as $customerId) {
            try {
                $respons = ApiResponse::get('/api/get-penjualan-mitra/'. $customerId . '?bulan='. $bulanDipilih .'&tahun=' . $tahunDipilih);
                $isi = $respons->json();
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                $respons = $isi = null;
            }
            if (! $respons?->successful() || ! is_array($isi) || ! array_is_list($isi)) {
                $barangGagal = true;
                Log::warning('Pembelian barang mitra gagal dimuat dari Gudang', ['customer_id' => $customerId, 'status' => $respons?->status()]);
                continue;
            }
            $tagihansBarang = array_merge($tagihansBarang, $isi);
        }
        $tagihanBarang = [];
        foreach ($tagihansBarang as $tagihanBaru) {
            if (PembuatanTagihan::milikGudang($tagihanBaru)) {
                continue;
            }
            $existingRecord = Penjualan::where('penjualan_id', $tagihanBaru['id'])->first();
            if (!$existingRecord) {
                $tagihanBarang[] = $tagihanBaru;
            }
        }

        return view('mitra.mitra_penagihan_coming_soon_index', compact([
            // 'penagihans', 
            'tagihan',
            'tahunDipilih',
            'tagihanBarang',
            'barangGagal',
            'keteranganPelanggan',
        ]));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        // hanya tagihan milik pelanggan mitra ini (dulu tanpa cek: mitra lain bisa menebak id)
        $penagihan = Penagihan::with('laporan_kerja.tagihan', 'penjualan', 'pembayaran')
            ->whereIn('customer_id', getCustomerId(session('user_id')))
            ->findOrFail($id);
        $tanggalTagihan = $penagihan->tanggal_tagihan;
        
        return view('mitra.mitra_penagihan_show', compact([
            'penagihan',
            'tanggalTagihan', 
            'id'
        ]));
    }

    public function showBarang(Request $request)
    {
        // hanya tagihan milik pelanggan mitra ini
        abort_unless(Penagihan::whereKey($request->penagihan_id)->whereIn('customer_id', getCustomerId(session('user_id')))->exists(), 404);
        $penjualans = Penjualan::where('penagihan_id', $request->penagihan_id)->get();
        $tagihanBarang = [];
        // detail diambil sekaligus dari Gudang (dulu 1 request HTTP per penjualan), urutan tetap
        $detailGudang = \App\Services\PenjualanGudang::ambilBanyak($penjualans->pluck('penjualan_id'));
        foreach ($penjualans as $penjualan) {
            $tagihanBarang[] = $detailGudang[(int) $penjualan->penjualan_id] ?? ApiResponse::get('/api/get-penjualan-by-id/' . $penjualan->penjualan_id)->json();
        }
        return view('mitra.mitra_penagihan_show_barang', compact('tagihanBarang'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}

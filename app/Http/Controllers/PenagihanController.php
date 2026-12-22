<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\LaporanKerja;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\Penjualan;
use App\Models\Tagihan;
use Carbon\Carbon;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class PenagihanController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // Ambil semua customer dari API
        $customersData = ApiResponse::get('/api/get-customer')->json();

        // Pastikan data adalah array
        if (!is_array($customersData)) {
            $customersData = [];
        }

        // Gunakan collect untuk memudahkan pengolahan
        $customers = collect($customersData);

        // Semua tagihan belum lunas diambil SEKALI lalu dikelompokkan per customer
        // (dulu 1 query + eager load per customer = N+1).
        $tagihanPerCustomer = Penagihan::with('laporan_kerja.tagihan', 'pembayaran', 'penjualan')
            ->whereIn('customer_id', $customers->pluck('id')->filter()->all())
            ->where('status', '<>', 'lunas')
            ->get()
            ->groupBy('customer_id');

        // Ubah setiap customer agar memiliki tagihan terkait
        $customers = $customers->map(function ($customer) use ($tagihanPerCustomer) {
            $tagihans = $tagihanPerCustomer->get($customer['id'], new \Illuminate\Database\Eloquent\Collection());
            $sisaTagihan = 0;
            foreach ($tagihans as $data) {
                $totalTagihan = $data->laporan_kerja?->flatMap->tagihan->sum('total_biaya') + $data->penjualan->sum('total_biaya');
                $totalPembayaran = $data->pembayaran?->filter(function ($pembayaran) {
                    return $pembayaran->status !== 'cancel'; // Ganti 'cancel' dengan nilai status yang sesuai
                })->sum('jumlah_dibayar');
                $sisaTagihan += $totalTagihan - $totalPembayaran;
            }
            $customer['tagihan'] = $tagihans;
            $customer['total_tagihan'] = $sisaTagihan;

            return $customer;
        });

        return view('admin.admin_penagihan_index', compact('customers'));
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
        $userId = session('user_id');
        $now = Carbon::now();
        // Jika ada filter bulan dan tahun dari request, gunakan itu
        $bulanDipilih = $request->input('bulan', $now->month); // Default bulan sekarang
        $tahunDipilih = $request->input('tahun', $now->year); // Default tahun sekarang
        
        $request->validate([
            'customer_id' => 'required',
            'tanggal_tagihan' => 'required|date',
            'tanggal_jatuh_tempo' => 'nullable|date',
            'tanggal_lunas' => 'nullable|date',
            'diskon' => 'nullable',
            'keterangan' => 'nullable'
        ]);
        $customerId = $request->customer_id;

        $tagihan = LaporanKerja::with('tagihan')
            ->whereMonth('tanggal_kegiatan', $bulanDipilih)
            ->whereYear('tanggal_kegiatan', $tahunDipilih)
            ->where('status', 'selesai')
            ->where('customer_id', $request->customer_id)
            ->whereNull('penagihan_id');
        
        $tagihanCount = $tagihan->count();
        if ($tagihanCount > 0) {
            $diskon = $tagihan->sum('diskon') / $tagihanCount;
        } else {
            $diskon = 0;
        }

        $tagihansBarang = ApiResponse::get('/api/get-penjualan-mitra/'. $customerId . '?bulan='. $bulanDipilih .'&tahun=' . $tahunDipilih)->json();

        if ($tagihan->count() > null || $tagihansBarang > null) {
            $Datapenagihan = [
                'customer_id' => $customerId,
                'user_id' => $userId,
                'tanggal_tagihan' => $request->tanggal_tagihan,
                'status' => 'baru',
                'diskon' => $diskon,
                'keterangan' => $request->keterangan
            ];
            $penagihan = Penagihan::create($Datapenagihan);

            if($tagihan->count() > null) {
                $tagihan->update(['penagihan_id' => $penagihan->id]);
            }
            if($tagihansBarang != null) {
                // Iterasi data dan simpan ke database lokal
                foreach ($tagihansBarang as $penjualan) {
                    $penjualanId = $penjualan['id'];
                    $totalBiaya = $penjualan['total_harga'];
                    $tanggalPenjualan = $penjualan['tanggal_penjualan'];

                    // Cek apakah penjualan_id sudah ada di database
                    $existingRecord = Penjualan::where('penjualan_id', $penjualanId)->first();
                    if (!$existingRecord) {
                        // Simpan ke database
                        Penjualan::create([
                            'penjualan_id' => $penjualanId,
                            'penagihan_id' => $penagihan->id,
                            'total_biaya' => $totalBiaya,
                            'tanggal_penjualan' => $tanggalPenjualan,
                        ]);
                    }
                }
            }

            \App\Services\DiskonTagihan::bekukan($penagihan->refresh()); // total invoice dibekukan untuk finance
            return redirect()->route('penagihan-admin.show', $request->customer_id)->with('success', 'Tagihan Berhasil di Generate');
        }
        return redirect()->route('penagihan-admin.show', $request->customer_id)->with('error', 'Tidak ada data tagihan');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id, Request $request)
    {
        $now = Carbon::now();
        $customers = ApiResponse::get('/api/get-customer')->json();

        $customerId = collect($customers)->firstWhere('id', $id);
        abort_unless($customerId, 404); // dulu: error 500 (variabel $customer kosong) bila customer tidak ditemukan di Billing
        $customer = $customerId;
        
        // Jika ada filter bulan dan tahun dari request, gunakan itu
        $bulanDipilih = $request->input('bulan', $now->month); // Default bulan sekarang
        $tahunDipilih = $request->input('tahun', $now->year); // Default tahun sekarang
        
        // Tagihan untuk periode sekarang
        $tagihans = LaporanKerja::with('tagihan')
            ->whereMonth('tanggal_kegiatan', $bulanDipilih)
            ->whereYear('tanggal_kegiatan', $tahunDipilih)
            ->where('status', 'selesai')
            ->where('customer_id', $id)
            ->whereNull('penagihan_id')
            ->get();
        
        $penjualans = ApiResponse::get('/api/get-penjualan-mitra/'. $id . '?bulan='. $bulanDipilih .'&tahun=' . $tahunDipilih)->json();
        $tagihansBarang = [];
        // penjualan yang sudah masuk penagihan dicek sekali (dulu 1 query per penjualan),
        // detail sisanya diambil sekaligus dari Gudang (dulu 1 request HTTP per penjualan)
        $idGudang = collect(is_iterable($penjualans) ? $penjualans : [])->pluck('id');
        $sudahDitagih = Penjualan::whereIn('penjualan_id', $idGudang)->pluck('penjualan_id')->map(fn ($id) => (string) $id)->flip();
        $detailGudang = \App\Services\PenjualanGudang::ambilBanyak($idGudang->reject(fn ($id) => isset($sudahDitagih[(string) $id])));
        foreach ($penjualans as $penjualan) {
            $penjualanId = $penjualan['id'];
            if (! isset($sudahDitagih[(string) $penjualanId])) {
                $tagihansBarang[] = $detailGudang[(int) $penjualanId] ?? ApiResponse::get('/api/get-penjualan-by-id/' . $penjualanId)->json();
            }
        };

        $penagihanTahunan = Penagihan::with('laporan_kerja.tagihan', 'pembayaran', 'penjualan')
            ->whereYear('tanggal_tagihan', $tahunDipilih)
            ->where('customer_id', $id)->get();

        $penagihans = Penagihan::with('laporan_kerja.tagihan', 'pembayaran', 'penjualan')
            ->whereYear('tanggal_tagihan', $tahunDipilih)
            ->where('customer_id', $id)->whereMonth('tanggal_tagihan', $bulanDipilih)->get();

        $listPenagihan = Penagihan::with('laporan_kerja.tagihan', 'pembayaran', 'penjualan')
            ->whereYear('tanggal_tagihan', $tahunDipilih)
            ->where('customer_id', $id)->where('status', '!=', 'lunas')
            ->orderBy('tanggal_tagihan', 'desc')
            ->get();
        foreach ($listPenagihan as $data) {
            $data->totalTagihan = $data->laporan_kerja?->flatMap->tagihan->sum('total_biaya') + $data->penjualan->sum('total_biaya');
            $data->totalPembayaran = $data->pembayaran?->filter(function ($pembayaran) {
                return $pembayaran->status !== 'cancel'; // Ganti 'cancel' dengan nilai status yang sesuai
            })->sum('jumlah_dibayar');
        }

        $pembayaranTahunan = Pembayaran::with('rekening')->whereYear('tanggal_bayar', $tahunDipilih)
            ->where('customer_id', $id)
            ->where('status', '<>', 'cancel')
            ->get();
            
        $pembayaran = Pembayaran::with('rekening')->whereYear('tanggal_bayar', $tahunDipilih)
            ->whereMonth('tanggal_bayar', $bulanDipilih)
            ->where('customer_id', $id)
            ->where('status', '<>', 'cancel')
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('tanggal_bayar', 'desc')
            ->get();

        $rekeningBank = \App\Models\RekeningBank::aktif()->urut()->get();

        $pengajuan = \App\Services\PersetujuanPembayaran::untukTagihan(Penagihan::where('customer_id', $id)->pluck('id'));

        return view('admin.admin_penagihan_show', compact([
            'pengajuan',
            'rekeningBank',
            'customer',
            'tagihans',
            'tagihansBarang',
            'penagihans',
            'penagihanTahunan',
            'tahunDipilih',
            'bulanDipilih',
            'listPenagihan',
            'pembayaranTahunan',
            'pembayaran'
        ]));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Penagihan $penagihan)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Penagihan $penagihan)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $penagihans = Penagihan::with('laporan_kerja', 'pembayaran', 'penjualan')
            ->findOrFail($id);
        $validate = $penagihans->pembayaran?->filter(function ($pembayaran) {
            return $pembayaran->status !== 'cancel'; // Ganti 'cancel' dengan nilai status yang sesuai
        });
        
        if ($validate->isNotEmpty()) {
            return redirect()->back()->with('error', 'Tagihan sudah dibayar');
        }
        // ubah status penagihan_id di laporan Kerja
        foreach ($penagihans->laporan_kerja as $laporanKerja) {
            $laporanKerja->penagihan_id = null;
            $laporanKerja->save();
        }
        $penagihans->delete();
        return redirect()->back()->with('success', 'Data Penagihan berhasil dihapus');
    }
}

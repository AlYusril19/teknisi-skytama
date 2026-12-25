<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\LaporanKerja;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\Penjualan;
use App\Services\PembatalanTagihan;
use App\Services\PembuatanTagihan;
use Carbon\Carbon;
use Illuminate\Contracts\Database\Eloquent\Builder;
use App\Models\SaldoMitra;
use App\Services\SaldoMitraLayanan;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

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
        $now = Carbon::now();
        $data = $request->validate([
            'customer_id' => 'required',
            'bulan' => 'nullable|integer|between:1,12',
            'tahun' => 'nullable|integer|between:2000,2100',
            'tanggal_tagihan' => 'required|date',
            'tanggal_jatuh_tempo' => 'nullable|date',
            'tanggal_lunas' => 'nullable|date',
            'diskon' => 'nullable',
            'keterangan' => 'nullable'
        ]);
        $kembali = redirect()->route('penagihan-admin.show', $request->customer_id);

        try {
            $customer = collect(ApiResponse::get('/api/get-customer')->json())->firstWhere('id', $request->customer_id);
        } catch (\Throwable $e) {
            $customer = null;
        }
        if (! is_array($customer)) {
            return $kembali->with('error', 'Data customer dari web gudang tidak bisa dibaca. Tagihan belum dibuat, coba lagi beberapa saat.');
        }

        try {
            PembuatanTagihan::buat($customer, (int) ($data['bulan'] ?? $now->month), (int) ($data['tahun'] ?? $now->year),
                $data['tanggal_tagihan'], $data['keterangan'] ?? null);
        } catch (InvalidArgumentException $e) {
            return $kembali->with('error', $e->getMessage());
        }

        return $kembali->with('success', 'Tagihan Berhasil di Generate');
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
        
        // barang customer non-mitra ditagih di web gudang; laporan kerjanya tetap ditagih di sini
        $barangDiGudang = PembuatanTagihan::barangDitagihGudang($customer);
        $gudangGagal = false;
        $dilewatiGudang = 0; // sudah dibayar di web gudang
        $penjualans = [];
        if (! $barangDiGudang) {
            try {
                $penjualans = PembuatanTagihan::penjualanGudang($id, $bulanDipilih, $tahunDipilih, $dilewatiGudang);
            } catch (InvalidArgumentException $e) {
                $gudangGagal = true;
            }
        }
        $tagihansBarang = [];
        // penjualan yang sudah masuk penagihan dicek sekali (dulu 1 query per penjualan),
        // detail sisanya diambil sekaligus dari Gudang (dulu 1 request HTTP per penjualan)
        $idGudang = collect($penjualans)->pluck('id');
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

        $pembayaranTahunan = Pembayaran::with('rekening', 'kas')->whereYear('tanggal_bayar', $tahunDipilih)
            ->where('customer_id', $id)
            ->where('status', '<>', 'cancel')
            ->get();
            
        $pembayaran = Pembayaran::with('rekening', 'kas')->whereYear('tanggal_bayar', $tahunDipilih)
            ->whereMonth('tanggal_bayar', $bulanDipilih)
            ->where('customer_id', $id)
            ->where('status', '<>', 'cancel')
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('tanggal_bayar', 'desc')
            ->get();

        $rekeningBank = \App\Models\RekeningBank::aktif()->urut()->get();

        $pengajuan = \App\Services\PersetujuanPembayaran::untukTagihan(Penagihan::where('customer_id', $id)->pluck('id'));

        $saldoMitra = SaldoMitraLayanan::aktif() ? SaldoMitra::where('customer_id', $id)->first() : null;

        return view('admin.admin_penagihan_show', compact([
            'saldoMitra',
            'pengajuan',
            'barangDiGudang',
            'gudangGagal',
            'dilewatiGudang',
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
    /** "Hapus" = batal: tagihan & pembayaran batalnya tetap tersimpan untuk web finance, isinya bisa ditagih ulang. */
    public function destroy(Request $request, string $id)
    {
        $request->validate(['alasan_batal' => 'nullable|string|max:255']);
        try {
            PembatalanTagihan::batalkan(Penagihan::findOrFail($id), $request->input('alasan_batal'));
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', $e->validator->errors()->first());
        }

        return redirect()->back()->with('success', 'Tagihan dibatalkan. Laporan dan barangnya bisa ditagih ulang.');
    }
}

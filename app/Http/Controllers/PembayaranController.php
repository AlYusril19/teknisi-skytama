<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\UserApi;
use App\Services\Audit;
use App\Services\PembayaranTagihan;
use App\Services\PersetujuanPembayaran;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PembayaranController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $pembayarans = Pembayaran::with(array_merge(['rekening'], \App\Models\LaporanKerja::adaKolomMitraLuar() ? ['penagihan.mitraLuar'] : ['penagihan']))->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('tanggal_bayar', 'desc')
            ->get();

        $customers = ApiResponse::get('/api/get-customer')->json();
        
        foreach ($pembayarans as $data) {
            $data->customerName = collect($customers)->firstWhere('id', $data->customer_id);
        }
        
        $pengajuan = PersetujuanPembayaran::menunggu();

        return view('admin.admin_pembayaran_index', compact(['pembayarans', 'pengajuan']));
    }

    public function indexShow(string $id)
    {
        $penagihan = Penagihan::with('laporan_kerja.tagihan', 'penjualan')->findOrFail($id);
        $tanggalTagihan = $penagihan->tanggal_tagihan;
        
        return view('mitra.mitra_penagihan_show', compact([
            'penagihan',
            'tanggalTagihan', 
            'id'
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
        $userName = session('user_name');
        $request->validate([
            'metode' => 'nullable|in:' . implode(',', array_keys(Pembayaran::METODE)),
            'bank_id' => ['nullable', \Illuminate\Validation\Rule::exists('rekening_bank', 'id')],
            'penagihan_id' => 'required',
            'tanggal_bayar' => 'required|date',
            'jumlah_dibayar' => 'required|numeric|min:1',
            'bukti_bayar' => 'nullable'
        ] + Pembayaran::aturanPengirim(), Pembayaran::pesanPengirim());
        $metode = $request->input('metode') ?: null;
        $penagihan = Penagihan::with('laporan_kerja.tagihan', 'penjualan')->findOrFail($request->penagihan_id);
        $pembayaran = Pembayaran::where('penagihan_id', $request->penagihan_id)
            ->where('status', '<>', 'cancel')
            ->get();
        
        $custName = $this->namaPembayar($penagihan);

        $tagihanBarang = $penagihan->laporan_kerja->flatMap->tagihan->sum('total_biaya');
        $tagihanTeknisi = $penagihan->penjualan->sum('total_biaya');
        $totalTagihan = $tagihanBarang + $tagihanTeknisi;

        // jika ada angsuran tagihan dikurangi angsuran
        if ($pembayaran->count() > 0) {
            foreach ($pembayaran as $data) {
                $totalTagihan -= $data->jumlah_dibayar;
            }
        }

        if ($request->jumlah_dibayar > $totalTagihan) { // pembayaran melebihi tagihan
            return redirect()->back()->with('error', 'pembayaran melebihi tagihan');
        }

        $transfer = $metode === 'transfer';
        $pengirim = Pembayaran::isianPengirim($request->all());
        $pembayaran = Pembayaran::create([
            'penagihan_id' => $penagihan->id,
            'customer_id' => $penagihan->customer_id,
            'tanggal_bayar' => $request->tanggal_bayar,
            'jumlah_dibayar' => $request->jumlah_dibayar,
            'status' => 'manual',
            'metode' => $metode,
            'bank_id' => $transfer ? ($request->input('bank_id') ?: null) : null,
            'nomor_referensi' => $pengirim['nomor_referensi'],
            // bank / rekening / jam transfer hanya bermakna untuk transfer
            'bank_pengirim' => $transfer ? $pengirim['bank_pengirim'] : null,
            'rekening_pengirim' => $transfer ? $pengirim['rekening_pengirim'] : null,
            'waktu_transfer' => $transfer ? $pengirim['waktu_transfer'] : null,
        ] + PembayaranTagihan::kolomDicatatAdmin());
        // status tagihan dari total pembayaran sah (dulu: dihitung dari nominal input, ikut menghitung yang masih pending)
        PembayaranTagihan::perbaruiStatus($penagihan);
        Audit::catat('pembayaran.catat_manual', $pembayaran, null, 'Catat pembayaran manual ' . formatRupiah($pembayaran->jumlah_dibayar)
            . ' inv ' . $penagihan->nomorInvoice() . ' (' . $custName . ')');
        
        $message = "Admin <b>" . $userName . "</b> Telah melakukan pembayaran manual pelanggan <b>".$custName."</b>\nDengan nominal: " . formatRupiah($request->jumlah_dibayar);
        PembayaranTagihan::kabari(fn () => sendMessageAdmin($message));
        return redirect()->back()->with('success', 'tagihan sukses dibayar');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id, Request $request)
    {
        $penagihan = Penagihan::with('laporan_kerja.tagihan', 'penjualan')->findOrFail($id);
        $tanggalTagihan = $penagihan->tanggal_tagihan;
        
        $data = [
            'penagihan' => $penagihan,
            'tanggalTagihan' => $tanggalTagihan
        ];

        return response()->json($data);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Pembayaran $pembayaran)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $pembayaran = Pembayaran::findOrFail($id);

        if ($request->input('action') === 'cancel') {
            if ($pembayaran->status === 'cancel') {
                return redirect()->back()->with('error', 'Pembayaran ini sudah dibatalkan.');
            }
            $request->validate(['alasan_batal' => 'nullable|string|max:255']);
            if (PersetujuanPembayaran::aktif()) {
                return $this->batalLewatPersetujuan($pembayaran, $request->input('alasan_batal'));
            }
            PembayaranTagihan::batalkan($pembayaran, $request->input('alasan_batal'));

            return redirect()->back()->with('success', 'Tagihan dibatalkan');
        }

        if ($request->input('action') === 'accept') {
            if ($pembayaran->status !== 'pending') {
                return redirect()->back()->with('error', 'Pembayaran ini tidak sedang menunggu konfirmasi.');
            }
            $data = $request->validate(Pembayaran::aturanPengirim(), Pembayaran::pesanPengirim());
            PembayaranTagihan::konfirmasi($pembayaran, $data);

            PembayaranTagihan::kabari(function () use ($pembayaran) {
                $mitraId = getMitraId($pembayaran->customer_id)->first();
                $chatIdMitra = $mitraId ? (UserApi::getUserById($mitraId)['id_telegram'] ?? null) : null;
                if ($chatIdMitra) {
                    $message = "Tagihan anda telah disetujui oleh Admin " . session('user_name') . "\nTerimakasih";
                    sendMessage($message, $chatIdMitra);
                }
            });

            return redirect()->back()->with('success', 'Tagihan di setujui');
        }

        return redirect()->back()->with('error', 'request failure');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        // "hapus" = batal: baris tetap ada (untuk finance & riwayat), tidak lagi menimpa status pembayaran lain
        $pembayaran = Pembayaran::with('penagihan.laporan_kerja.tagihan', 'penagihan.penjualan', 'penagihan.pembayaran')->findOrFail($id);
        if ($pembayaran->status === 'cancel') {
            return redirect()->back()->with('error', 'Pembayaran ini sudah dibatalkan.');
        }
        $request->validate(['alasan_batal' => 'nullable|string|max:255']);

        if (PersetujuanPembayaran::aktif()) {
            return $this->batalLewatPersetujuan($pembayaran, $request->input('alasan_batal'));
        }

        $penagihan = $pembayaran->penagihan;
        $lunas = $penagihan && $penagihan->totalNominal() == $penagihan->totalDikonfirmasi();
        if (($pembayaran->status === 'lunas' || $lunas) && session('user_role') != 'superadmin') {
            return redirect()->back()->with('error', 'Tagihan lunas dan Anda tidak diizinkan');
        }

        PembayaranTagihan::batalkan($pembayaran, $request->input('alasan_batal'));

        return redirect()->back()->with('success', 'Pembayaran dibatalkan (data tetap tersimpan)');
    }

    /** Saklar persetujuan aktif: langsung batal, atau diajukan ke superadmin bila tagihan sudah lunas. */
    private function batalLewatPersetujuan(Pembayaran $pembayaran, ?string $alasan)
    {
        try {
            return redirect()->back()->with('success', PersetujuanPembayaran::batal($pembayaran, $alasan));
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->back()->with('error', $e->validator->errors()->first());
        }
    }

    /**
     * Nama untuk audit & Telegram: akun mitra, lalu nama pelanggan, lalu nomor pelanggan.
     * Hanya keterangan: data Gudang yang kosong / gagal tidak boleh menghalangi pencatatan pembayaran.
     */
    private function namaPembayar(Penagihan $penagihan): string
    {
        $nama = null;
        try {
            $pelanggan = collect(ApiResponse::get('/api/get-customer')->json())->firstWhere('id', $penagihan->customer_id);
            $mitraId = $pelanggan['mitra_id'] ?? null;
            $nama = ($mitraId ? (UserApi::getUserById($mitraId)['name'] ?? null) : null) ?: ($pelanggan['nama'] ?? null);
        } catch (\Throwable $e) {
            Log::warning('Nama mitra untuk pembayaran inv ' . $penagihan->nomorInvoice() . ' tidak didapat: ' . $e->getMessage());
        }

        return $nama ?: 'Pelanggan #' . $penagihan->customer_id;
    }
}

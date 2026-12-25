<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\UserApi;
use App\Services\Audit;
use App\Services\CaraBayar;
use App\Services\PembayaranTagihan;
use App\Services\PeriksaBarangGudang;
use App\Services\PersetujuanPembayaran;
use App\Services\SaldoMitraLayanan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PembayaranController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $pembayarans = Pembayaran::with(array_merge(['rekening', 'kas'], \App\Models\LaporanKerja::adaKolomMitraLuar() ? ['penagihan.mitraLuar'] : ['penagihan']))->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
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
        $penagihan = Penagihan::withTrashed()->with('laporan_kerja.tagihan', 'penjualan')->findOrFail($id);
        $tanggalTagihan = $penagihan->tanggal_tagihan;
        
        $barangGudang = $penagihan->trashed() ? null : PeriksaBarangGudang::periksa($penagihan);

        return view('mitra.mitra_penagihan_show', compact([
            'penagihan',
            'tanggalTagihan', 
            'id',
            'barangGudang'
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
            'penagihan_id' => 'required',
            'kunci_kirim' => 'nullable|uuid',
            'tanggal_bayar' => 'required|date|before_or_equal:today',
            'jumlah_dibayar' => 'required|numeric|min:1',
            'bukti_bayar' => 'required_if:metode,transfer|nullable|file|mimes:jpg,jpeg,png,webp,gif,heic,heif|max:5120',
            'kelebihan_ke' => 'nullable|in:saldo,kembali',
        ] + CaraBayar::aturan() + Pembayaran::aturanPengirim(), CaraBayar::pesan() + Pembayaran::pesanPengirim() + [
            'bukti_bayar.required_if' => 'Unggah bukti transfer.',
            'bukti_bayar.uploaded' => 'Bukti bayar gagal diunggah. Coba foto yang lebih kecil.',
            'bukti_bayar.max' => 'Ukuran bukti bayar maksimal 5 MB.',
            'bukti_bayar.mimes' => 'Bukti bayar harus berupa gambar (jpg, png, webp, heic).',
        ]);
        $metode = $request->input('metode');
        $penagihan = Penagihan::findOrFail($request->penagihan_id);
        $custName = $this->namaPembayar($penagihan);

        $transfer = $metode === 'transfer';
        $pengirim = Pembayaran::isianPengirim($request->all());
        $isi = [
            'tanggal_bayar' => $request->tanggal_bayar,
            'jumlah_dibayar' => $request->jumlah_dibayar,
            'status' => 'manual',
            'nomor_referensi' => $pengirim['nomor_referensi'],
            // bank / rekening / jam transfer hanya bermakna untuk transfer
            'bank_pengirim' => $transfer ? $pengirim['bank_pengirim'] : null,
            'rekening_pengirim' => $transfer ? $pengirim['rekening_pengirim'] : null,
            'waktu_transfer' => $transfer ? $pengirim['waktu_transfer'] : null,
        ] + CaraBayar::tujuan($metode, $request->input('bank_id'), $request->input('kas_id')) + PembayaranTagihan::kolomDicatatAdmin();
        try {
            $pembayaran = PembayaranTagihan::simpan($penagihan, $isi, $request->input('kunci_kirim'),
                $transfer ? $request->file('bukti_bayar') : null, lebihKeSaldo: $request->filled('kelebihan_ke'));
        } catch (ValidationException $e) {
            return redirect()->back()->withInput($request->except('kunci_kirim', 'bukti_bayar'))->with('error', $e->validator->errors()->first());
        }
        if (! $pembayaran->wasRecentlyCreated) {
            return redirect()->back()->with('success', 'Pembayaran ini sudah tercatat sebelumnya, tidak dicatat dua kali.');
        }
        Audit::catat('pembayaran.catat_manual', $pembayaran, null, 'Catat pembayaran manual ' . formatRupiah($pembayaran->diterima())
            . ' inv ' . $penagihan->nomorInvoice() . ' (' . $custName . ')');
        
        $message = "Admin <b>" . $userName . "</b> Telah melakukan pembayaran manual pelanggan <b>".$custName."</b>\nDengan nominal: " . formatRupiah($request->jumlah_dibayar);
        PembayaranTagihan::kabari(fn () => sendMessageAdmin($message));
        return self::setelahLebih($pembayaran, $request, 'tagihan sukses dibayar');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id, Request $request)
    {
        $penagihan = Penagihan::withTrashed()->with('laporan_kerja.tagihan', 'penjualan')->findOrFail($id);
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
            return $this->batalLangsung($pembayaran, $request->input('alasan_batal'), 'Tagihan dibatalkan');
        }

        if ($request->input('action') === 'accept') {
            if ($pembayaran->status !== 'pending') {
                return redirect()->back()->with('error', 'Pembayaran ini tidak sedang menunggu konfirmasi.');
            }
            // rekening / kas yang belum diisi mitra dilengkapi di sini; kelengkapannya dicek di layanan
            $data = $request->validate([
                'metode' => 'nullable|in:' . implode(',', array_keys(Pembayaran::METODE)),
                'bank_id' => ['nullable', Rule::exists('rekening_bank', 'id')->where('aktif', true)],
                'kas_id' => ['nullable', Rule::exists('kas_tunai', 'id')->where('aktif', true)],
                'jumlah_diterima' => 'nullable|integer|min:1',
                'kelebihan_ke' => 'nullable|in:saldo,kembali',
            ] + Pembayaran::aturanPengirim(), CaraBayar::pesan() + Pembayaran::pesanPengirim());
            try {
                PembayaranTagihan::konfirmasi($pembayaran, $data);
            } catch (ValidationException $e) {
                return redirect()->back()->with('error', $e->validator->errors()->first());
            }

            PembayaranTagihan::kabari(function () use ($pembayaran) {
                $mitraId = getMitraId($pembayaran->customer_id)->first();
                $chatIdMitra = $mitraId ? (UserApi::getUserById($mitraId)['id_telegram'] ?? null) : null;
                if ($chatIdMitra) {
                    $message = "Tagihan anda telah disetujui oleh Admin " . session('user_name') . "\nTerimakasih";
                    sendMessage($message, $chatIdMitra);
                }
            });

            return self::setelahLebih($pembayaran->refresh(), $request, 'Tagihan di setujui');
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

        return $this->batalLangsung($pembayaran, $request->input('alasan_batal'), 'Pembayaran dibatalkan (data tetap tersimpan)');
    }

    /** Kelebihan masuk saldo; bila diminta ditransfer kembali, lanjut ke form pengajuannya. */
    public static function setelahLebih(Pembayaran $pembayaran, Request $request, string $pesan)
    {
        if ($pembayaran->kelebihan <= 0) {
            return redirect()->back()->with('success', $pesan);
        }
        $pesan .= '. Kelebihan ' . formatRupiah($pembayaran->kelebihan) . ' masuk saldo mitra.';
        if ($request->input('kelebihan_ke') !== 'kembali') {
            return redirect()->back()->with('success', $pesan);
        }

        return redirect()->route('saldo-mitra.show', ['saldo' => SaldoMitraLayanan::milik($pembayaran->penagihan)->id, 'kembali' => $pembayaran->id])
            ->with('success', $pesan . ' Lengkapi rekening tujuannya untuk mengajukan transfer kembali.');
    }

    /** Saklar persetujuan mati: batal langsung berlaku. */
    private function batalLangsung(Pembayaran $pembayaran, ?string $alasan, string $pesan)
    {
        try {
            PembayaranTagihan::batalkan($pembayaran, $alasan);
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', $e->validator->errors()->first());
        }

        return redirect()->back()->with('success', $pesan);
    }

    /** Saklar persetujuan aktif: langsung batal, atau diajukan ke superadmin bila tagihan sudah lunas. */
    private function batalLewatPersetujuan(Pembayaran $pembayaran, ?string $alasan)
    {
        try {
            return redirect()->back()->with('success', PersetujuanPembayaran::batal($pembayaran, $alasan));
        } catch (ValidationException $e) {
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

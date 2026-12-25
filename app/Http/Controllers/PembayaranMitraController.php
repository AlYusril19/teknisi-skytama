<?php

namespace App\Http\Controllers;

use App\Models\Galeri;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\RekeningBank;
use App\Services\Audit;
use App\Services\BerkasBukti;
use App\Services\PembayaranTagihan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;

class PembayaranMitraController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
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
        $adaRekening = RekeningBank::aktif()->exists();
        $request->validate([
            'penagihan_id' => 'required',
            'kunci_kirim' => 'nullable|uuid',
            'jumlah_dibayar' => 'required|numeric',
            'tanggal_bayar' => 'required|date|before_or_equal:today',
            // rekening tujuan wajib bila admin sudah mengisinya; kas uang tunai dipilih admin saat konfirmasi
            'metode' => 'required|in:' . implode(',', array_keys(Pembayaran::METODE)),
            'bank_id' => [
                Rule::requiredIf(fn () => $adaRekening && $request->input('metode') === 'transfer'),
                'nullable',
                Rule::exists('rekening_bank', 'id')->where('aktif', true),
            ],
            'nama_pengirim' => 'nullable|string|max:100',
            'catatan' => 'nullable|string|max:255',
            'foto' => 'required|file|mimes:jpg,jpeg,png,webp,gif,heic,heif|max:5120',
        ] + Pembayaran::aturanPengirim(), Pembayaran::pesanPengirim() + [
            'metode.required' => 'Pilih cara pembayaran.',
            'bank_id.required' => 'Pilih rekening tujuan transfer.',
            'bank_id.exists' => 'Rekening tujuan tidak tersedia, pilih rekening lain.',
            'foto.required' => 'Unggah bukti pembayaran.',
            'foto.max' => 'Ukuran bukti pembayaran maksimal 5 MB.',
            'foto.mimes' => 'Bukti pembayaran harus berupa gambar (jpg, png, webp, heic).',
        ]);

        if ($request->jumlah_dibayar <= 0) {
            return redirect()->back()->withInput()->with('error', 'pembayaran tidak boleh <= 0');
        }

        // hanya tagihan milik pelanggan mitra ini
        $penagihan = Penagihan::whereIn('customer_id', getCustomerId(session('user_id')))->findOrFail($request->penagihan_id);

        $metode = $request->input('metode');
        $rekening = $metode === 'transfer' && $request->filled('bank_id') ? RekeningBank::find($request->bank_id) : null;

        $pengirim = Pembayaran::isianPengirim($request->all());
        $transfer = $metode === 'transfer';

        $pembayaran = [
            'tanggal_bayar' => $request->tanggal_bayar,
            'jumlah_dibayar' => $request->jumlah_dibayar,
            'status' => 'pending',
            'metode' => $metode,
            'bank_id' => $rekening?->id,
            'nama_pengirim' => $metode === 'transfer' ? ($request->input('nama_pengirim') ?: null) : null,
            'catatan' => $request->catatan,
            // isian opsional untuk pencocokan mutasi bank
            'nomor_referensi' => $pengirim['nomor_referensi'],
            'bank_pengirim' => $transfer ? $pengirim['bank_pengirim'] : null,
            'rekening_pengirim' => $transfer ? $pengirim['rekening_pengirim'] : null,
            'waktu_transfer' => $transfer ? $pengirim['waktu_transfer'] : null,
        ];
        try {
            $dibuat = PembayaranTagihan::simpan($penagihan, $pembayaran, $request->input('kunci_kirim'), $request->file('foto'));
        } catch (ValidationException $e) {
            return redirect()->back()->withInput($request->except('kunci_kirim', 'foto'))->with('error', $e->validator->errors()->first());
        }
        if (! $dibuat->wasRecentlyCreated) {
            return redirect()->back()->with('success', 'pembayaran ini sudah terkirim sebelumnya, menunggu konfirmasi dari admin');
        }
        Audit::catat('pembayaran.kirim_mitra', $dibuat, null, 'Mitra mengirim pembayaran ' . formatRupiah($dibuat->jumlah_dibayar) . ' inv ' . $penagihan->nomorInvoice());
        $message = "Mitra <b>" . e($userName) . "</b> Telah melakukan pembayaran dengan nominal: " . formatRupiah($request->jumlah_dibayar)
            . ($metode === 'tunai' ? "\nMetode: Tunai" : '')
            . ($rekening ? "\nTransfer ke: " . e($rekening->label()) : '')
            . ($pembayaran['nama_pengirim'] ? "\nPengirim: " . e($pembayaran['nama_pengirim']) : '');
        PembayaranTagihan::kabari(fn () => sendMessageAdmin($message));
        $photoUrl = Storage::disk(BerkasBukti::DISK)->path($dibuat->bukti_bayar);
        PembayaranTagihan::kabari(fn () => sendPhotoAdmin($photoUrl, "bukti bayar"));
        return redirect()->back()->with('success', 'pembayaran berhasil, menunggu konfirmasi dari admin');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        // hanya tagihan milik pelanggan mitra ini (dulu tanpa cek: mitra lain bisa menebak id)
        $penagihan = Penagihan::with('laporan_kerja.tagihan', 'penjualan')
            ->whereIn('customer_id', getCustomerId(session('user_id')))
            ->findOrFail($id);
        $tagihan = $penagihan->laporan_kerja->flatMap->tagihan->sum('total_biaya');
        $tagihanBarang = $penagihan->penjualan->sum('total_biaya');
        $totalTagihan = $tagihan + $tagihanBarang;

        $pembayaran = Pembayaran::where('penagihan_id', $id)
            ->where('status', '!=', 'cancel')
            ->get();
        $totalBayar = $pembayaran->sum('jumlah_dibayar');

        $listPembayaran = Pembayaran::with('rekening')->where('penagihan_id', $id)->orderByDesc('id')->get();
        $rekening = RekeningBank::aktif()->urut()->get();

        return view('mitra.mitra_form_pembayaran', compact([
            'id',
            'penagihan',
            'totalTagihan',
            'pembayaran',
            'totalBayar',
            'listPembayaran',
            'rekening',
        ]));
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
        $userId = session('user_id');
        $userName = session('user_name');
        $pembayaran = Pembayaran::findOrFail($id);

        if (! getCustomerId($userId)->contains($pembayaran->customer_id)) {
            return redirect()->back()->with('error', 'Anda tidak diizinkan');
        }
        if ($pembayaran->tanggal_konfirmasi != null || $pembayaran->status !== 'pending') {
            return redirect()->back()->with('error', 'pembayaran gagal dibatalkan (telah di konfirmasi atau dibatalkan)');
        }
        // dulu dihapus permanen beserta bukti bayarnya; kini dibatalkan dan tetap tersimpan
        try {
            PembayaranTagihan::batalkan($pembayaran, 'Dibatalkan mitra', 'pembayaran.batal_mitra', true);
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', $e->validator->errors()->first());
        }
        $message = "Mitra " . $userName . " Membatalkan pembayaran";
        PembayaranTagihan::kabari(fn () => sendMessageAdmin($message));
        return redirect()->back()->with('success', 'pembayaran berhasil dibatalkan');
    }
}

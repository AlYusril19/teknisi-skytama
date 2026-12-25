<?php

namespace App\Http\Controllers;

use App\Models\LaporanKerja;
use App\Models\MitraLuar;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\RekeningBank;
use App\Services\Audit;
use App\Services\CaraBayar;
use App\Services\MitraLuarTagihan;
use App\Services\PembatalanTagihan;
use App\Services\PembayaranTagihan;
use App\Services\PersetujuanPembayaran;
use App\Services\PengaturanTagihan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Histori tagihan mitra tidak terdaftar (terpisah dari daftar Penagihan mitra terdaftar).
 * Tagihan terbit per laporan saat Accept; pembayaran dicatat admin ke tabel pembayaran yang sama
 * (status "manual"), sehingga ikut terbaca untuk pencocokan mutasi bank.
 */
class MitraLuarController extends Controller
{
    private const RELASI = ['laporan_kerja.tagihan', 'pembayaran', 'penjualan', 'mitraLuar'];

    public function index(Request $request)
    {
        $tahun = (int) $request->input('tahun', now()->year);
        $status = in_array($request->input('status'), ['belum', 'lunas', 'semua'], true) ? $request->input('status') : 'belum';
        $cari = trim((string) $request->input('q'));

        $dasar = Penagihan::with(self::RELASI)->whereNull('customer_id')->whereNotNull('mitra_luar_id')
            ->whereYear('tanggal_tagihan', $tahun)
            ->when($cari !== '', fn ($q) => $q->whereHas('mitraLuar', fn ($m) => $m->where('nama', 'like', '%' . $cari . '%')->orWhere('telepon', 'like', '%' . $cari . '%')));

        // ringkasan setahun (mengikuti pencarian, tidak mengikuti filter status)
        $semuaTahun = (clone $dasar)->get();
        $ringkas = [
            'total' => $semuaTahun->sum(fn ($p) => $p->totalNominal()),
            'dibayar' => $semuaTahun->sum(fn ($p) => $p->totalDibayar()),
            'jumlah' => $semuaTahun->count(),
            'belumLunas' => $semuaTahun->where('status', '!=', 'lunas')->count(),
        ];
        $ringkas['sisa'] = max(0, $ringkas['total'] - $ringkas['dibayar']);

        $penagihan = $dasar
            ->when($status === 'belum', fn ($q) => $q->where('status', '!=', 'lunas'))
            ->when($status === 'lunas', fn ($q) => $q->where('status', 'lunas'))
            ->orderByDesc('tanggal_tagihan')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        // laporan sudah disetujui tapi tagihannya belum terbit (terbit gagal / tagihan dihapus untuk dirapikan)
        $tanpaTagihan = LaporanKerja::with('mitraLuar', 'tagihan')->where('status', 'selesai')
            ->whereNull('customer_id')->whereNotNull('mitra_luar_id')->whereNull('penagihan_id')
            ->orderByDesc('tanggal_kegiatan')->limit(50)->get();

        $daftarMitra = MitraLuar::withCount('penagihan')->orderBy('nama')->get();

        return view('admin.mitra_luar_index', compact('penagihan', 'ringkas', 'tahun', 'status', 'cari', 'tanpaTagihan', 'daftarMitra'));
    }

    public function show(int $penagihan)
    {
        $penagihan = $this->penagihan($penagihan, true);
        $penagihan->load(['laporan_kerja.teknisi', 'pembayaran' => fn ($q) => $q->with('rekening')->orderByDesc('id')]);

        return view('admin.mitra_luar_show', [
            'penagihan' => $penagihan,
            'rekening' => RekeningBank::aktif()->urut()->get(),
            'tautanInvoice' => MitraLuarTagihan::tautanInvoice($penagihan),
            'tautanWhatsApp' => MitraLuarTagihan::tautanWhatsApp($penagihan),
            'pengajuan' => PersetujuanPembayaran::untukTagihan([$penagihan->id]),
            'nomorWa' => MitraLuarTagihan::nomorWa($penagihan->mitraLuar->telepon ?? null),
        ]);
    }

    /** Invoice untuk mitra: publik lewat tautan bertanda tangan (route di luar login). */
    public function invoice(int $penagihan)
    {
        $penagihan = $this->penagihan($penagihan);
        $penagihan->load([
            'laporan_kerja' => fn ($q) => $q->with('tagihan')->orderBy('tanggal_kegiatan'),
            'pembayaran' => fn ($q) => $q->where('status', '!=', 'cancel')->orderBy('tanggal_bayar'),
        ]);

        return view('mitra_luar_invoice', [
            'penagihan' => $penagihan,
            'rekening' => RekeningBank::aktif()->urut()->get(),
            'usaha' => PengaturanTagihan::get('invoice_nama_usaha') ?: 'Skytama',
            'kontak' => PengaturanTagihan::get('invoice_kontak'),
            'logo' => PengaturanTagihan::logoUrl(),
        ]);
    }

    public function bayar(Request $request, int $penagihan)
    {
        $penagihan = $this->penagihan($penagihan);
        $data = $request->validate([
            'jumlah_dibayar' => 'required|numeric|min:1',
            'kelebihan_ke' => 'nullable|in:saldo,kembali',
            'kunci_kirim' => 'nullable|uuid',
            'tanggal_bayar' => 'required|date|before_or_equal:today',
            'nama_pengirim' => 'nullable|string|max:100',
            'catatan' => 'nullable|string|max:255',
            'bukti' => 'required_if:metode,transfer|nullable|file|mimes:jpg,jpeg,png,webp,gif,heic,heif|max:5120',
        ] + CaraBayar::aturan() + Pembayaran::aturanPengirim(), CaraBayar::pesan() + Pembayaran::pesanPengirim() + [
            'bukti.required_if' => 'Unggah bukti transfer.',
            'bukti.uploaded' => 'Bukti bayar gagal diunggah. Coba foto yang lebih kecil.',
            'bukti.max' => 'Ukuran bukti bayar maksimal 5 MB.',
            'bukti.mimes' => 'Bukti bayar harus berupa gambar (jpg, png, webp, heic).',
        ]);

        $transfer = $data['metode'] === 'transfer';
        $pengirim = Pembayaran::isianPengirim($data);
        $isi = PembayaranTagihan::kolomDicatatAdmin() + CaraBayar::tujuan($data['metode'], $data['bank_id'] ?? null, $data['kas_id'] ?? null) + [
            'tanggal_bayar' => $data['tanggal_bayar'],
            'nomor_referensi' => $pengirim['nomor_referensi'],
            'bank_pengirim' => $transfer ? $pengirim['bank_pengirim'] : null,
            'rekening_pengirim' => $transfer ? $pengirim['rekening_pengirim'] : null,
            'waktu_transfer' => $transfer ? $pengirim['waktu_transfer'] : null,
            'jumlah_dibayar' => $data['jumlah_dibayar'],
            'status' => 'manual',
            'nama_pengirim' => $transfer ? ($data['nama_pengirim'] ?? null) : null,
            'catatan' => $data['catatan'] ?? null,
        ];
        try {
            $pembayaran = PembayaranTagihan::simpan($penagihan, $isi, $data['kunci_kirim'] ?? null, $request->file('bukti'),
                'Pembayaran melebihi sisa tagihan (:sisa).', ! empty($data['kelebihan_ke']));
        } catch (ValidationException $e) {
            return back()->withInput($request->except('kunci_kirim', 'bukti'))->with('error', $e->validator->errors()->first());
        }
        if (! $pembayaran->wasRecentlyCreated) {
            return redirect()->route('mitra-luar.show', $penagihan->id)->with('success', 'Pembayaran ini sudah tercatat sebelumnya, tidak dicatat dua kali.');
        }
        Audit::catat('mitra_luar.bayar', $pembayaran, null, 'Catat pembayaran ' . formatRupiah($pembayaran->diterima()) . ' tagihan ' . $penagihan->nomorInvoice()
            . ' (' . ($penagihan->mitraLuar->nama ?? '-') . ')');

        $pesan = 'Pembayaran ' . formatRupiah($pembayaran->diterima()) . ' tercatat';
        if ($pembayaran->kelebihan > 0) {
            return PembayaranController::setelahLebih($pembayaran, $request, $pesan);
        }

        return redirect()->route('mitra-luar.show', $penagihan->id)->with('success', $pesan . '.');
    }

    public function batalBayar(Request $request, int $pembayaran)
    {
        $pembayaran = Pembayaran::findOrFail($pembayaran);
        $penagihan = $this->penagihan($pembayaran->penagihan_id);
        if ($pembayaran->status === 'cancel') {
            return back()->with('error', 'Pembayaran ini sudah dibatalkan.');
        }
        $request->validate(['alasan_batal' => 'nullable|string|max:255']);
        if (PersetujuanPembayaran::aktif()) {
            try {
                return back()->with('success', PersetujuanPembayaran::batal($pembayaran, $request->input('alasan_batal'), 'mitra_luar.batal_bayar'));
            } catch (ValidationException $e) {
                return back()->with('error', $e->validator->errors()->first());
            }
        }
        try {
            PembayaranTagihan::batalkan($pembayaran, $request->input('alasan_batal'), 'mitra_luar.batal_bayar');
        } catch (ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }

        return back()->with('success', 'Pembayaran dibatalkan.');
    }

    /** Batalkan tagihan yang belum dibayar: laporannya kembali ke "belum terbit" dan bisa diterbitkan ulang. */
    public function hapus(Request $request, int $penagihan)
    {
        $penagihan = $this->penagihan($penagihan);
        $request->validate(['alasan_batal' => 'nullable|string|max:255']);
        try {
            PembatalanTagihan::batalkan($penagihan, $request->input('alasan_batal'));
        } catch (ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }

        return redirect()->route('mitra-luar.index')->with('success', 'Tagihan ' . $penagihan->nomorInvoice() . ' dibatalkan. Laporannya bisa diterbitkan ulang.');
    }

    public function terbitkan(int $laporan)
    {
        $laporan = LaporanKerja::findOrFail($laporan);
        abort_unless($laporan->isMitraLuar(), 404);
        if ($laporan->status !== 'selesai') {
            return back()->with('error', 'Laporan belum disetujui.');
        }
        if ($laporan->penagihan_id) {
            return redirect()->route('mitra-luar.show', $laporan->penagihan_id);
        }
        $penagihan = MitraLuarTagihan::terbitkan($laporan, session('user_id'));

        return redirect()->route('mitra-luar.show', $penagihan->id)->with('success', 'Tagihan ' . $penagihan->nomorInvoice() . ' terbit.');
    }

    public function ubahMitra(Request $request, MitraLuar $mitraLuar)
    {
        $data = $request->validate([
            'nama' => 'required|string|max:100',
            'telepon' => 'nullable|string|max:30',
            'alamat' => 'nullable|string|max:255',
            'catatan' => 'nullable|string|max:255',
        ]);
        $data['telepon'] = MitraLuar::rapikanTelepon($data['telepon'] ?? null);
        $sebelum = $mitraLuar->only(array_keys($data));
        $mitraLuar->update($data);
        Audit::catat('mitra_luar.ubah', $mitraLuar, null, 'Ubah data mitra tidak terdaftar ' . $mitraLuar->nama, $sebelum, $mitraLuar->only(array_keys($data)));

        return back()->with('success', 'Data mitra ' . $mitraLuar->nama . ' disimpan.');
    }

    /** Penagihan mitra tidak terdaftar saja; penagihan mitra terdaftar = 404 di halaman ini. */
    private function penagihan($id, bool $termasukBatal = false): Penagihan
    {
        return Penagihan::with(self::RELASI)->when($termasukBatal, fn ($q) => $q->withTrashed())->whereNull('customer_id')->whereNotNull('mitra_luar_id')->findOrFail($id);
    }
}

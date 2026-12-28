<?php

namespace App\Http\Controllers;

use App\Models\JenisPekerjaan;
use App\Models\LaporanKerja;
use App\Models\MitraLuar;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Billing\BillingClient;
use App\Services\Billing\BillingTidakTersedia;
use App\Services\DisiplinWorkOrder;
use App\Services\PengajuanWo;
use App\Services\WoAktifPelanggan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * WO yang diajukan teknisi sendiri dan langsung dikerjakan (App\Services\PengajuanWo).
 * Teknisi: form, pencarian pelanggan, simpan. Admin: setujui / tolak dari halaman WO atau approval laporan.
 */
class PengajuanWoController extends Controller
{
    public function __construct(private BillingClient $billing)
    {
    }

    // ================================================================ teknisi

    public function create()
    {
        if (! PengajuanWo::aktif()) {
            return redirect()->route('tugas.index')->with('error', 'Pengajuan work order belum diaktifkan admin.');
        }

        return view('teknisi.tugas_ajukan', [
            'jenis' => JenisPekerjaan::aktif()->orderBy('urutan')->get(),
            'billingSiap' => $this->billing->siap(),
            'mitra' => collect($this->daftarMitra())->filter(fn ($c) => pelangganDipilih($c))->sortBy('nama')->values(),
            'mitraLuar' => LaporanKerja::adaKolomMitraLuar() ? MitraLuar::orderBy('nama')->get(['id', 'nama', 'alamat']) : collect(),
            'rekan' => User::aktif()->whereIn('role', ['staff', 'magang'])->where('id', '!=', session('user_id'))->orderBy('name')->get(['id', 'name', 'role']),
        ]);
    }

    /** Pencarian pelanggan Billing untuk form ini: minimal 3 huruf, tanpa nomor telepon. */
    public function cari(Request $request)
    {
        abort_unless(PengajuanWo::aktif(), 404);
        $data = $request->validate(['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:50']);
        $q = trim((string) ($data['q'] ?? ''));
        if (mb_strlen($q) < 3) {
            return response()->json(['ok' => true, 'data' => [], 'halaman' => 1, 'terakhir' => 1, 'total' => 0]);
        }
        $halaman = (int) ($data['page'] ?? 1);
        try {
            $hasil = $this->billing->cariPelanggan($q, $halaman, null, 15);
        } catch (BillingTidakTersedia $e) {
            return response()->json(['ok' => false, 'pesan' => $e->getMessage(), 'data' => []], 503);
        }

        return response()->json([
            'ok' => true,
            'data' => collect($hasil['data'])->map(fn ($p) => ['id' => $p['id'] ?? null, 'kode' => $p['customer_code'] ?? null, 'nama' => $p['name'] ?? null,
                'alias' => $p['alias'] ?? null, 'desa' => $p['village'] ?? null, 'status' => $p['status'] ?? null])->values(),
            'halaman' => (int) ($hasil['meta']['current_page'] ?? $halaman),
            'terakhir' => (int) ($hasil['meta']['last_page'] ?? $halaman),
            'total' => (int) ($hasil['meta']['total'] ?? 0),
        ]);
    }

    /** WO berjalan, masa garansi, dan alamat pelanggan yang dipilih, supaya teknisi tidak membuat WO kedua atau mengetik alamat. */
    public function cek(Request $request)
    {
        abort_unless(PengajuanWo::aktif(), 404);
        $data = $request->validate(['id' => 'nullable|integer|min:1', 'kode' => 'required|string|max:40', 'desa' => 'nullable|string|max:150']);
        $wo = WoAktifPelanggan::cari($data['id'] ?? null, $data['kode'], $data['desa'] ?? null);
        $g = DisiplinWorkOrder::cariGaransi($data['id'] ?? null, $data['kode']);
        try {
            $p = $this->billing->pelanggan($data['kode']);
        } catch (BillingTidakTersedia $e) {
            $p = null;
        }

        return response()->json([
            // null = tidak bisa dibaca sekarang; '' = pelanggan belum punya alamat di Billing
            'alamat' => $p ? (filled($p['address'] ?? null) ? WorkOrder::alamatPelanggan(BillingClient::snapshot($p)) : '') : null,
            'desa' => $p['village'] ?? null,
            'wo' => $wo->map(fn ($w) => ['nomor' => $w->nomor, 'desa' => $w->cakupan === 'desa', 'status' => WorkOrder::STATUS[$w->status] ?? $w->status,
                'teknisi' => $w->penugasan->map(fn ($t) => $t->user?->name)->filter()->implode(', '), 'url' => route('tugas.show', $w->id)])->values(),
            'garansi' => $g ? ['nomor' => $g->nomor, 'selesai' => $g->selesai_at->format('d-m-Y')] : null,
        ]);
    }

    public function store(Request $request)
    {
        if (! PengajuanWo::aktif()) {
            return redirect()->route('tugas.index')->with('error', 'Pengajuan work order belum diaktifkan admin.');
        }
        $data = $request->validate([
            'jenis_pekerjaan_id' => ['required', Rule::exists('jenis_pekerjaan', 'id')->where('aktif', true)],
            'sasaran' => ['required', Rule::in(['billing', 'mitra', 'tanpa'])],
            'pelanggan_kode' => 'nullable|required_if:sasaran,billing|string|max:40',
            'mitra' => ['nullable', 'required_if:sasaran,mitra', 'regex:/^(c|l)\d+$/'],
            'alamat' => 'nullable|required_if:sasaran,tanpa|string|max:255',
            'deskripsi' => 'required|string|min:10|max:2000',
            'mulai' => 'required|date',
            'rekan' => 'nullable|array|max:20',
            'rekan.*' => 'integer',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'akurasi' => 'nullable|numeric|min:0',
        ], [
            'jenis_pekerjaan_id.required' => 'Pilih jenis pekerjaan.',
            'pelanggan_kode.required_if' => 'Cari lalu pilih pelanggan dari daftar.',
            'mitra.required_if' => 'Pilih mitra dari daftar.',
            'alamat.required_if' => 'Tulis lokasi pekerjaan.',
            'deskripsi.required' => 'Tulis apa yang dikerjakan.',
            'deskripsi.min' => 'Tulis keterangan pekerjaan lebih jelas (minimal 10 huruf).',
        ], ['mulai' => 'jam mulai']);

        $alamat = trim((string) ($data['alamat'] ?? ''));
        $pelanggan = null;
        if ($data['sasaran'] === 'billing') {
            try {
                $p = $this->billing->pelanggan($data['pelanggan_kode']);
            } catch (BillingTidakTersedia $e) {
                return back()->withInput()->with('error', $e->getMessage() . ' Coba lagi beberapa saat, atau hubungi admin untuk dibuatkan work order.');
            }
            if (! $p) {
                return back()->withInput()->with('error', 'Pelanggan tidak ditemukan di Billing. Pilih dari hasil pencarian.');
            }
            $pelanggan = ['billing_customer_id' => $p['id'], 'manual' => false, 'snapshot' => BillingClient::snapshot($p)];
            if ($ada = PengajuanWo::woBerjalan($pelanggan)) {
                $ikut = $ada->ditugaskanKe(session('user_id'));

                return redirect()->route('tugas.show', $ada->id)->with('error', 'Pelanggan ini sudah punya work order berjalan (' . $ada->nomor . '), jadi tidak dibuat baru. '
                    . ($ikut ? 'Lanjutkan dari sini.' : 'Tekan ' . ($ada->status === 'baru' ? 'Ambil' : 'Gabung') . ' untuk mengerjakannya.'));
            }
        } elseif ($data['sasaran'] === 'mitra') {
            $id = (int) substr($data['mitra'], 1);
            $luar = $data['mitra'][0] === 'l' && LaporanKerja::adaKolomMitraLuar() ? MitraLuar::find($id) : null;
            $customer = $data['mitra'][0] === 'c' ? collect($this->daftarMitra())->first(fn ($c) => (int) ($c['id'] ?? 0) === $id && pelangganDipilih($c)) : null;
            if (! $luar && ! $customer) {
                return back()->withInput()->with('error', 'Mitra tidak ditemukan di daftar. Minta admin mendaftarkannya lebih dulu.');
            }
            $alamat = $alamat !== '' ? $alamat : trim((string) $luar?->alamat);
            if ($alamat === '') {
                return back()->withInput()->withErrors(['alamat' => 'Tulis lokasi pekerjaan. Mitra ini belum punya alamat tersimpan.']);
            }
            $pelanggan = PengajuanWo::pelangganMitra($customer, $luar, $alamat);
        }

        try {
            $wo = PengajuanWo::ajukan([
                'jenis' => JenisPekerjaan::find($data['jenis_pekerjaan_id']), 'pelanggan' => $pelanggan, 'alamat' => $alamat,
                'deskripsi' => trim($data['deskripsi']), 'mulai' => Carbon::parse($data['mulai']), 'rekan' => array_map('intval', $data['rekan'] ?? []),
            ], (int) session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        if (! \App\Models\WorkOrderLog::where('work_order_id', $wo->id)->where('aksi', 'mulai')->whereNotNull('lat')->exists()) {
            try {
                if ($p = DisiplinWorkOrder::periksaLokasi($wo, 'mulai', $data['lat'] ?? null, $data['lng'] ?? null, $data['akurasi'] ?? null)) {
                    session()->flash('warning', $p);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Lokasi WO ajuan gagal dicatat: ' . $e->getMessage());
            }
        }

        return redirect()->route('tugas.show', $wo->id)->with('success', $wo->nomor . ' tercatat dan pekerjaan sudah dimulai. Tekan Selesai setelah beres, lalu lengkapi laporannya.');
    }

    /** Customer (mitra) dari Gudang; gagal = kosong. */
    private function daftarMitra(): array
    {
        try {
            return array_values(array_filter((array) \ApiResponse::get('/api/get-customer')->json(), fn ($c) => is_array($c) && isset($c['id'], $c['nama'])));
        } catch (\Throwable $e) {
            return [];
        }
    }

    // ================================================================ admin (izin laporan.approve / work_order di route)

    public function setujui(Request $request, WorkOrder $workOrder)
    {
        $data = $request->validate(['jenis_wo' => ['nullable', Rule::exists('jenis_pekerjaan', 'id')->where('aktif', true)]]);
        try {
            PengajuanWo::setujui($workOrder, isset($data['jenis_wo']) ? (int) $data['jenis_wo'] : null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'WO ajuan ' . $workOrder->nomor . ' disetujui.' . ($workOrder->laporan_kerja_id ? ' Laporannya tetap diperiksa di menu persetujuan laporan.' : ''));
    }

    public function tolak(Request $request, WorkOrder $workOrder)
    {
        $data = $request->validate(['alasan_tolak' => 'required|string|min:5|max:500'],
            ['alasan_tolak.required' => 'Tulis alasan penolakan agar teknisi tahu.', 'alasan_tolak.min' => 'Tulis alasan penolakan lebih jelas.']);
        try {
            PengajuanWo::tolak($workOrder, $data['alasan_tolak']);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'WO ajuan ' . $workOrder->nomor . ' ditolak' . ($workOrder->laporan_kerja_id ? ' dan laporannya ditutup' : '') . '. Teknisi sudah dikabari.');
    }
}

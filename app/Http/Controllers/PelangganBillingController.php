<?php

namespace App\Http\Controllers;

use App\Services\Billing\BillingClient;
use App\Services\Billing\BillingTidakTersedia;
use App\Services\RiwayatPelanggan;
use App\Services\WoAktifPelanggan;
use Illuminate\Http\Request;

/**
 * Pelanggan internet dari Billing (baca saja). Web teknisi tidak menyimpan master pelanggan;
 * work order nanti hanya menyimpan ID Billing + snapshot.
 */
class PelangganBillingController extends Controller
{
    public const STATUS = ['active' => 'Aktif', 'prospect' => 'Prospek', 'inactive' => 'Nonaktif'];

    public function __construct(private BillingClient $billing)
    {
    }

    public function index(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:' . implode(',', array_keys(self::STATUS)),
            'page' => 'nullable|integer|min:1',
        ]);
        $q = trim((string) $request->input('q'));
        $status = $request->input('status');
        $hasil = null;
        $galat = null;

        // tanpa kata kunci = tampilkan semua pelanggan, per halaman
        if ($this->billing->siap()) {
            try {
                $hasil = $this->billing->cariPelanggan($q, (int) $request->input('page', 1), $status, 25);
            } catch (BillingTidakTersedia $e) {
                $galat = $e->getMessage();
            }
        }

        return view('admin.fsm.pelanggan_index', [
            'q' => $q,
            'status' => $status,
            'hasil' => $hasil,
            'galat' => $galat,
            'siap' => $this->billing->siap(),
        ]);
    }

    /** JSON untuk pencarian cepat (dipakai form work order). */
    public function cari(Request $request)
    {
        // q boleh kosong: kotak pencarian langsung menampilkan daftar pelanggan (bisa di-scroll per halaman)
        $request->validate(['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:1000']);
        $halaman = (int) $request->input('page', 1);
        try {
            $hasil = $this->billing->cariPelanggan((string) $request->input('q', ''), $halaman, null, 20);
        } catch (BillingTidakTersedia $e) {
            return response()->json(['ok' => false, 'pesan' => $e->getMessage(), 'data' => []], 503);
        }

        return response()->json([
            'ok' => true,
            'data' => collect($hasil['data'])->map(fn ($p) => [
                'id' => $p['id'] ?? null,
                'kode' => $p['customer_code'] ?? null,
                'nama' => $p['name'] ?? null,
                'alias' => $p['alias'] ?? null,
                'telepon' => $p['phone'] ?? null,
                'desa' => $p['village'] ?? null,
                'alamat' => $p['address'] ?? null,
                'status' => $p['status'] ?? null,
            ])->values(),
            'halaman' => (int) ($hasil['meta']['current_page'] ?? $halaman),
            'terakhir' => (int) ($hasil['meta']['last_page'] ?? $halaman),
            'total' => (int) ($hasil['meta']['total'] ?? 0),
        ]);
    }

    /**
     * C2: work order yang masih berjalan untuk pelanggan ini (atau WO desa-nya).
     * Dipakai form tiket (tawaran gabung) dan form WO (peringatan). Hanya membaca data lokal, tanpa panggil Billing.
     */
    public function woAktif(Request $request)
    {
        $data = $request->validate([
            'id' => 'nullable|integer|min:1',
            'kode' => 'nullable|string|max:40',
            'desa' => 'nullable|string|max:150',
        ]);
        $wo = WoAktifPelanggan::cari($data['id'] ?? null, $data['kode'] ?? null, $data['desa'] ?? null);

        // garansi perbaikan: WO selesai ≤ N hari lalu untuk pelanggan ini (peringatan keluhan berulang)
        $garansi = null;
        try {
            $g = \App\Services\DisiplinWorkOrder::cariGaransi($data['id'] ?? null, $data['kode'] ?? null);
            $garansi = $g ? \App\Services\DisiplinWorkOrder::ringkasGaransi($g) : null;
        } catch (\Throwable $e) {
            $garansi = null;
        }

        return response()->json(['ok' => true, 'data' => $wo->map(fn ($w) => WoAktifPelanggan::ringkas($w))->values(), 'garansi' => $garansi]);
    }

    public function show(string $pelanggan)
    {
        $galat = null;
        $data = null;
        try {
            $data = $this->billing->pelanggan($pelanggan, true);
            if (! $data) {
                abort(404, 'Pelanggan tidak ditemukan di Billing.');
            }
        } catch (BillingTidakTersedia $e) {
            $galat = $e->getMessage();
        }

        // C3: riwayat dari data lokal. Billing mati → pakai id/kode dari URL saja (angka = id Billing).
        $riwayat = $data
            ? RiwayatPelanggan::untuk($data['id'] ?? null, $data['customer_code'] ?? null, $data['village'] ?? null)
            : RiwayatPelanggan::untuk(ctype_digit($pelanggan) ? (int) $pelanggan : null, ctype_digit($pelanggan) ? null : $pelanggan);

        return view('admin.fsm.pelanggan_show', [
            'p' => $data,
            'kode' => $pelanggan,
            'galat' => $galat,
            'riwayat' => $riwayat,
        ]);
    }
}

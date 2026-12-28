<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\WorkOrder;
use App\Services\BarangWorkOrder;
use App\Services\KehadiranLaporan;
use App\Services\PengajuanWo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/** Teknisi mencatat barangnya selama work order dikerjakan (BarangWorkOrder). */
class BarangWorkOrderController extends Controller
{
    public function edit(WorkOrder $workOrder)
    {
        $this->pastikanBoleh($workOrder);
        $kembali = redirect()->route('tugas.show', $workOrder->id);
        if (! BarangWorkOrder::bisaDicatat($workOrder)) {
            return $kembali->with('error', 'Work order sudah tidak berjalan. Catat barangnya lewat laporan kerja.');
        }
        $keluar = $this->daftarGudang('/api/get-barang');
        $masuk = $this->daftarGudang('/api/get-barang-kembali');
        if ($keluar === null || $masuk === null) {
            return $kembali->with('error', 'Daftar barang dari Gudang belum bisa dibuka. Coba lagi sebentar.');
        }

        return view('teknisi.tugas_barang', [
            'wo' => $workOrder,
            'barangs' => $keluar,
            'barangsKembali' => $masuk,
            'barangsSecond' => KehadiranLaporan::barangSecond(),
            'barangAwal' => BarangWorkOrder::milik($workOrder, (int) session('user_id')),
            // partial barang_saya hanya membaca pemilik & jenis kegiatan
            'laporan' => (object) ['user_id' => session('user_id'), 'jenis_kegiatan' => PengajuanWo::mitra($workOrder) ? 'mitra' : ''],
        ]);
    }

    public function update(Request $request, WorkOrder $workOrder)
    {
        $this->pastikanBoleh($workOrder);
        $request->validate([
            'barang_ids' => 'nullable|array',
            'jumlah' => 'nullable|array',
            'jumlah.*' => 'nullable|integer|min:1',
            'barang_kembali_ids' => 'nullable|array',
            'jumlah_kembali' => 'nullable|array',
            'jumlah_kembali.*' => 'nullable|integer|min:1',
        ], [], ['jumlah.*' => 'jumlah barang', 'jumlah_kembali.*' => 'jumlah barang kembali']);

        // hanya untuk nama barang; Gudang bermasalah tidak menggagalkan simpan
        $master = [
            'keluar' => $request->barang_ids ? array_merge(KehadiranLaporan::barangSecond(), $this->daftarGudang('/api/get-barang') ?? []) : [],
            'kembali' => $request->barang_kembali_ids ? $this->daftarGudang('/api/get-barang-kembali') ?? [] : [],
        ];
        $kembali = redirect()->route('tugas.show', $workOrder->id);
        try {
            BarangWorkOrder::simpan($workOrder, (int) session('user_id'), $request, $master);
        } catch (InvalidArgumentException $e) {
            return $kembali->with('error', $e->getMessage());
        }

        return $kembali->with('success', 'Barang tersimpan dan otomatis masuk ke laporan saat pekerjaan selesai.');
    }

    private function pastikanBoleh(WorkOrder $wo): void
    {
        $wo->loadMissing('penugasan', 'pelanggan');
        abort_unless(BarangWorkOrder::aktif() && $wo->ditugaskanKe(session('user_id')), 404);
    }

    /** null = Gudang tidak bisa dibaca. */
    private function daftarGudang(string $endpoint): ?array
    {
        try {
            $res = ApiResponse::get($endpoint);
            $data = $res->successful() ? $res->json() : null;

            return is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            Log::info('Daftar barang untuk WO gagal: ' . $e->getMessage());

            return null;
        }
    }
}

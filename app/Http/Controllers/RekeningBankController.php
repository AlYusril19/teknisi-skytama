<?php

namespace App\Http\Controllers;

use App\Models\RekeningBank;
use App\Services\Audit;
use Illuminate\Http\Request;

/** Kelola rekening bank perusahaan: tujuan transfer yang dipilih mitra saat membayar tagihan. */
class RekeningBankController extends Controller
{
    public function index()
    {
        $rekening = RekeningBank::urut()->withCount('pembayaran')->get();

        return view('admin.rekening_bank_index', compact('rekening'));
    }

    private function aturan(): array
    {
        return [
            'nama_bank' => 'required|string|max:60',
            'kode_bank' => 'nullable|string|max:20|regex:/^[A-Za-z0-9_\-]+$/',
            'nomor_rekening' => 'required|string|max:40|regex:/^[0-9 \-.]+$/',
            'atas_nama' => 'required|string|max:100',
            'cabang' => 'nullable|string|max:100',
            'catatan' => 'nullable|string|max:255',
            'urutan' => 'nullable|integer|min:0|max:999',
            'aktif' => 'nullable|boolean',
        ];
    }

    private function data(Request $request): array
    {
        $data = $request->validate($this->aturan(), [
            'nomor_rekening.regex' => 'Nomor rekening hanya boleh berisi angka (boleh dipisah spasi, titik atau tanda hubung).',
            'kode_bank.regex' => 'Kode bank hanya huruf, angka, garis bawah atau tanda hubung.',
        ]);
        $data['kode_bank'] = isset($data['kode_bank']) ? strtolower($data['kode_bank']) : null;
        $data['urutan'] = (int) ($data['urutan'] ?? 0);
        $data['aktif'] = $request->boolean('aktif');

        return $data;
    }

    public function store(Request $request)
    {
        $rek = RekeningBank::create($this->data($request));
        Audit::catat('rekening_bank.tambah', $rek, null, 'Tambah rekening ' . $rek->label(), null, $rek->only(['nama_bank', 'nomor_rekening', 'atas_nama', 'aktif']));

        return redirect()->route('rekening-bank.index')->with('success', 'Rekening ' . $rek->nama_bank . ' ditambahkan');
    }

    public function update(Request $request, RekeningBank $rekening_bank)
    {
        $sebelum = $rekening_bank->only(['nama_bank', 'kode_bank', 'nomor_rekening', 'atas_nama', 'aktif']);
        $rekening_bank->update($this->data($request));
        Audit::catat('rekening_bank.ubah', $rekening_bank, null, 'Ubah rekening ' . $rekening_bank->label(), $sebelum,
            $rekening_bank->only(['nama_bank', 'kode_bank', 'nomor_rekening', 'atas_nama', 'aktif']));

        return redirect()->route('rekening-bank.index')->with('success', 'Rekening ' . $rekening_bank->nama_bank . ' diperbarui');
    }

    /** Rekening yang sudah dipakai pembayaran / pencairan tidak dihapus (riwayat & mutasi tetap tertaut): cukup dinonaktifkan. */
    public function destroy(RekeningBank $rekening_bank)
    {
        if ($rekening_bank->pembayaran()->withTrashed()->exists() || $rekening_bank->pencairan()->exists() || \App\Models\PencairanSaldo::where('rekening_sumber_id', $rekening_bank->id)->exists()) {
            $rekening_bank->update(['aktif' => false]);
            Audit::catat('rekening_bank.nonaktif', $rekening_bank, null, 'Nonaktifkan rekening ' . $rekening_bank->label());

            return redirect()->route('rekening-bank.index')->with('success', 'Rekening sudah dipakai, jadi dinonaktifkan (tidak dihapus) agar riwayat tetap utuh');
        }
        Audit::catat('rekening_bank.hapus', $rekening_bank, null, 'Hapus rekening ' . $rekening_bank->label());
        $rekening_bank->delete();

        return redirect()->route('rekening-bank.index')->with('success', 'Rekening dihapus');
    }
}

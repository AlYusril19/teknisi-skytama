<?php

namespace App\Http\Controllers;

use App\Models\LaporanKerja;
use App\Models\ShiftKerja;
use Illuminate\Http\Request;

/** Pengaturan shift kerja: dipakai admin saat Accept laporan untuk menentukan jam normal & lembur. */
class ShiftKerjaController extends Controller
{
    /** HH:MM atau HH:MM:SS */
    private const FORMAT_JAM = 'regex:/^([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/';

    public function index()
    {
        $shifts = ShiftKerja::orderBy('urutan')->orderBy('jam_mulai')->get();
        $dipakai = LaporanKerja::whereNotNull('shift_id')->selectRaw('shift_id, count(*) as jumlah')
            ->groupBy('shift_id')->pluck('jumlah', 'shift_id');

        return view('admin.admin_shift_kerja', compact('shifts', 'dipakai'));
    }

    public function store(Request $request)
    {
        ShiftKerja::create($this->data($request));

        return redirect()->route('shift-kerja.index')->with('success', 'Shift berhasil ditambahkan.');
    }

    public function update(Request $request, ShiftKerja $shiftKerja)
    {
        $shiftKerja->update($this->data($request));

        return redirect()->route('shift-kerja.index')->with('success', 'Shift berhasil diperbarui.');
    }

    public function destroy(ShiftKerja $shiftKerja)
    {
        // shift yang sudah dipakai laporan hanya dinonaktifkan agar riwayat tetap terbaca
        if (LaporanKerja::where('shift_id', $shiftKerja->id)->exists()) {
            $shiftKerja->update(['aktif' => false]);

            return redirect()->route('shift-kerja.index')->with('success', 'Shift sudah dipakai laporan, jadi dinonaktifkan (tidak dihapus).');
        }
        $shiftKerja->delete();

        return redirect()->route('shift-kerja.index')->with('success', 'Shift dihapus.');
    }

    private function data(Request $request): array
    {
        $data = $request->validate([
            'nama' => 'required|string|max:50',
            'jam_mulai' => ['required', self::FORMAT_JAM],
            'jam_selesai' => ['required', self::FORMAT_JAM, 'different:jam_mulai'],
            'urutan' => 'nullable|integer|min:0|max:100',
        ], [
            'jam_selesai.different' => 'Jam selesai tidak boleh sama dengan jam mulai.',
        ]);
        $data['urutan'] = (int) ($data['urutan'] ?? 0);
        $data['aktif'] = $request->boolean('aktif');

        return $data;
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\HariLibur;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Kalender libur nasional & cuti bersama untuk perhitungan tagihan. */
class HariLiburController extends Controller
{
    public function index(Request $request)
    {
        $tahun = (int) $request->input('tahun', now()->year);

        $hariLibur = HariLibur::whereYear('tanggal', $tahun)->orderBy('tanggal')->get();
        $daftarTahun = HariLibur::selectRaw('YEAR(tanggal) as tahun')->distinct()->pluck('tahun')
            ->push(now()->year)->push(now()->year + 1)->unique()->sortDesc()->values();

        return view('admin.admin_hari_libur', compact('hariLibur', 'tahun', 'daftarTahun'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'tanggal' => 'required|date|unique:hari_libur,tanggal',
            'tanggal_sampai' => 'nullable|date|after_or_equal:tanggal',
            'nama' => 'required|string|max:150',
            'jenis' => ['required', Rule::in(array_keys(HariLibur::JENIS))],
        ], [
            'tanggal.unique' => 'Tanggal tersebut sudah terdaftar sebagai hari libur.',
        ]);

        // rentang tanggal (mis. cuti bersama beberapa hari); tanggal yang sudah ada dilewati
        $mulai = \Carbon\Carbon::parse($data['tanggal']);
        $sampai = \Carbon\Carbon::parse($data['tanggal_sampai'] ?? $data['tanggal']);
        if ($mulai->diffInDays($sampai) > 31) {
            return back()->withInput()->with('error', 'Rentang tanggal maksimal 31 hari.');
        }

        $dibuat = 0;
        for ($t = $mulai->copy(); $t->lte($sampai); $t->addDay()) {
            $baru = HariLibur::firstOrCreate(
                ['tanggal' => $t->toDateString()],
                ['nama' => $data['nama'], 'jenis' => $data['jenis']]
            );
            $dibuat += $baru->wasRecentlyCreated ? 1 : 0;
        }

        return redirect()->route('hari-libur.index', ['tahun' => $mulai->year])
            ->with('success', $dibuat . ' hari libur ditambahkan.');
    }

    public function update(Request $request, HariLibur $hariLibur)
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date', Rule::unique('hari_libur', 'tanggal')->ignore($hariLibur->id)],
            'nama' => 'required|string|max:150',
            'jenis' => ['required', Rule::in(array_keys(HariLibur::JENIS))],
        ]);
        $hariLibur->update($data);

        return redirect()->route('hari-libur.index', ['tahun' => $hariLibur->tanggal->year])
            ->with('success', 'Hari libur diperbarui.');
    }

    public function destroy(HariLibur $hariLibur)
    {
        $tahun = $hariLibur->tanggal->year;
        $hariLibur->delete();

        return redirect()->route('hari-libur.index', ['tahun' => $tahun])->with('success', 'Hari libur dihapus.');
    }

    /** Dipakai form approval laporan: apakah tanggal ini hari libur. */
    public function cek(Request $request)
    {
        $libur = $request->filled('tanggal') ? HariLibur::pada($request->input('tanggal')) : null;

        return response()->json([
            'libur' => (bool) $libur,
            'nama' => $libur?->nama,
            'jenis' => $libur ? (HariLibur::JENIS[$libur->jenis] ?? $libur->jenis) : null,
        ]);
    }
}

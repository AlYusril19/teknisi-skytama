<?php

namespace App\Http\Controllers;

use App\Models\Kendaraan;
use Illuminate\Http\Request;

class KendaraanController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $kendaraan = Kendaraan::latest()->get();

        return view('kendaraan.index', compact('kendaraan'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('kendaraan.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:100',
            'jenis' => 'required|string|max:50',
            'konsumsi_bbm' => 'required|numeric|min:0.01',
            'harga_bbm' => 'required|numeric|min:0',
            'aktif' => 'nullable|boolean',
            'keterangan' => 'nullable|string',
            'kepemilikan' => 'nullable|in:kantor,pribadi',
            'menit_per_km' => 'nullable|numeric|min:0',
            'penyusutan_per_km' => 'nullable|numeric|min:0',
        ], [
            'nama.required' => 'Nama kendaraan wajib diisi.',
            'jenis.required' => 'Jenis kendaraan wajib diisi.',
            'konsumsi_bbm.required' => 'Konsumsi BBM wajib diisi.',
            'konsumsi_bbm.numeric' => 'Konsumsi BBM harus berupa angka.',
            'konsumsi_bbm.min' => 'Konsumsi BBM harus lebih dari 0.',
            'harga_bbm.required' => 'Harga BBM wajib diisi.',
            'harga_bbm.numeric' => 'Harga BBM harus berupa angka.',
        ]);

        $validated['aktif'] = $request->boolean('aktif');
        $validated['kepemilikan'] = $validated['kepemilikan'] ?? 'kantor';

        Kendaraan::create($validated);

        return redirect()
            ->route('kendaraan.index')
            ->with('success', 'Kendaraan berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        return view('kendaraan.show', compact('kendaraan'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $kendaraan = Kendaraan::findOrFail($id);
        return view('kendaraan.edit', compact('kendaraan'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Kendaraan $kendaraan)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:100',
            'jenis' => 'required|string|max:50',
            'konsumsi_bbm' => 'required|numeric|min:0.01',
            'harga_bbm' => 'required|numeric|min:0',
            'aktif' => 'nullable|boolean',
            'keterangan' => 'nullable|string',
            'kepemilikan' => 'nullable|in:kantor,pribadi',
            'menit_per_km' => 'nullable|numeric|min:0',
            'penyusutan_per_km' => 'nullable|numeric|min:0',
        ]);

        $validated['aktif'] = $request->boolean('aktif');
        $validated['kepemilikan'] = $validated['kepemilikan'] ?? 'kantor';

        $kendaraan->update($validated);

        return redirect()
            ->route('kendaraan.index')
            ->with('success', 'Data kendaraan berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Kendaraan $kendaraan)
    {
        $kendaraan->delete();

        return redirect()
            ->route('kendaraan.index')
            ->with('success', 'Kendaraan berhasil dihapus.');
    }
}

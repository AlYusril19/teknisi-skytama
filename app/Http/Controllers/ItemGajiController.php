<?php

namespace App\Http\Controllers;

use App\Models\ItemGaji;
use App\Services\Audit;
use App\Services\PemilikGaji;
use App\Services\PersetujuanGaji;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ItemGajiController extends Controller
{
    private const ATURAN = [
        'nama' => 'required|string|max:255',
        'jenis' => 'required|in:tambah,potong',
        'jumlah' => 'nullable|integer|min:0|max:' . GajiDetailDefaultController::NOMINAL_MAKS,
        'aktif' => 'required|boolean',
        'dasar_tarif_jam' => 'nullable|boolean',
        'dasar_lembur' => 'nullable|boolean',
        'dasar_libur' => 'nullable|boolean',
        'transport_harian' => 'nullable|boolean',
    ];

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $itemgaji = ItemGaji::withCount('defaultDetails')->orderByDesc('aktif')->get();
        $pemakai = $itemgaji->where('default_details_count', '>', 0)->mapWithKeys(fn ($i) => [$i->id => PemilikGaji::pemakaiItem($i->id)]);
        $pengajuan = PersetujuanGaji::daftar(fn ($q) => $q->where('jenis', 'item'));

        return view('admin.admin_gaji_item_index', compact('itemgaji', 'pemakai', 'pengajuan'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('admin.admin_gaji_item_create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        ItemGaji::create($request->validate(self::ATURAN));
        return redirect()->route('item-gaji.index')->with('success', 'item gaji berhasil ditambahkan');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        return redirect()->route('item-gaji.edit', $id);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $itemgaji = ItemGaji::findOrFail($id);
        $jenisList = ['tambah' => 'Tambah', 'potong' => 'Potong'];
        $dipakai = $itemgaji->defaultDetails()->exists();
        return view('admin.admin_gaji_item_edit', compact([
            'itemgaji',
            'jenisList',
            'dipakai',
        ]));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $itemGaji = ItemGaji::findOrFail($id);
        $data = $request->validate(self::ATURAN + ['alasan' => 'nullable|string|max:255']);
        try {
            $pesan = PersetujuanGaji::ubahItem($itemGaji->id, \Illuminate\Support\Arr::except($data, 'alasan'), $data['alasan'] ?? null);
        } catch (ValidationException $e) {
            return back()->withInput()->with('error', $e->validator->errors()->first());
        }

        return redirect()->route('item-gaji.index')->with('success', $pesan);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        // baris item dikunci supaya tidak ada gaji yang dipasang bersamaan lalu ikut terhapus (foreign key cascade)
        $gagal = DB::transaction(function () use ($id) {
            $itemGaji = ItemGaji::whereKey($id)->lockForUpdate()->firstOrFail();
            $pemakai = PemilikGaji::pemakaiItem($itemGaji->id);
            if ($pemakai) {
                $sisa = count($pemakai) - 5;

                return "Item {$itemGaji->nama} masih dipakai: " . implode(', ', array_slice($pemakai, 0, 5)) . ($sisa > 0 ? " dan {$sisa} lainnya" : '')
                    . '. Buka Gaji Staff, lalu hapus item ini atau kosongkan gaji pada nama tersebut.';
            }
            if ($n = $itemGaji->detailGaji()->count()) {
                return "Item {$itemGaji->nama} masih tercatat di {$n} baris rekap gaji lama (tabel gaji_detail), jadi tidak dihapus agar riwayatnya tidak hilang. Nonaktifkan saja.";
            }
            if (PersetujuanGaji::menungguItem($itemGaji->id)) {
                return "Item {$itemGaji->nama} masih disebut di pengajuan yang menunggu persetujuan. Putuskan atau tarik dulu pengajuannya di Gaji Staff.";
            }
            $itemGaji->delete();
            Audit::catat('gaji.item_hapus', $itemGaji, null, 'Hapus item gaji ' . $itemGaji->nama);

            return null;
        });

        return $gagal ? redirect()->back()->with('error', $gagal) : redirect()->back()->with('success', 'item gaji berhasil dihapus');
    }
}

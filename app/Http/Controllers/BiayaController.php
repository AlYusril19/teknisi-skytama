<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\Biaya;
use App\Models\BiayaJarakKantor;
use App\Services\Audit;
use App\Services\BatasTransport;
use App\Services\DisiplinWorkOrder;
use App\Services\KantorLaporan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BiayaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $cabang = KantorLaporan::cabang(true);
        $biayas = $cabang->isEmpty() ? Biaya::all() : Biaya::with('jarakKantor')->get();
        // mitra yang belum punya jarak dari suatu cabang (id area => jumlah)
        $belum = fn (Biaya $b, $area) => $b->customer_id !== null && ! $b->jarakKantor->contains('area_id', (int) $area);
        $jumlahBelum = $cabang->map(fn ($k) => $biayas->filter(fn ($b) => $belum($b, $k->id))->count());
        $filter = $cabang->has((int) $request->query('belum')) ? (int) $request->query('belum') : null;
        if ($filter) {
            $biayas = $biayas->filter(fn ($b) => $belum($b, $filter));
        }
        $customers = ApiResponse::get('/api/get-customer')->json();
        $biayaDetail = [];

        foreach ($biayas as $biaya) {
            $customer = '';
            $customerId = collect($customers)->firstWhere('id', $biaya->customer_id);
            if ($customerId) {
                $customer = $customerId['nama'];
            }
            $biayaDetail[] = [
                'biaya' => $biaya,
                'customer' => $customer
            ];
        }
        return view('admin.admin_biaya_index', [
            'biayaDetail' => $biayaDetail,
            'cabang' => $cabang,
            'jumlahBelum' => $jumlahBelum,
            'filterBelum' => $filter,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $customers = ApiResponse::get('/api/get-customer')->json();
        return view('admin.admin_biaya_create', compact('customers'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'customer_id' => 'nullable',
            'jam_kerja' => 'nullable',
            'jam_lembur' => 'nullable',
            'kabel' => 'nullable',
            'transport' => 'nullable',
            'jarak_tempuh' => 'nullable',
            'markup_persen' => 'nullable|numeric|min:0|max:1000',
        ] + $this->aturanKantor() + BatasTransport::aturan($request), [], BatasTransport::NAMA + $this->namaKantor());
        $titik = $this->titik($request);
        try {
            DB::beginTransaction();

            // Cek apakah sudah ada laporan dengan customer_id yang sama
            if ($request->customer_id) {
                $existingLaporan = Biaya::where('customer_id', $request->customer_id)
                    ->exists();
                if ($existingLaporan) {
                    return back()->withErrors(['customer_id' => 'Biaya customer ini sudah ada, silahkan lakukan pengeditan.']);
                }
            } else {
                $existingLaporan = Biaya::whereNull('customer_id')
                    ->exists();
                if ($existingLaporan) {
                    return back()->withErrors(['customer_id' => 'Biaya ini sudah ada, lakukan pengeditan.']);
                }
            }

            $biaya = Biaya::create([
                'customer_id' => $request->customer_id,
                'jam_kerja' => $request->jam_kerja,
                'jam_lembur' => $request->jam_lembur,
                'kabel' => $request->kabel,
                'transport' => $request->transport,
                'jarak_tempuh' => $request->jarak_tempuh,
                // kosong = ikut markup global di Pengaturan Tagihan
                'markup_persen' => $request->filled('markup_persen') ? $request->markup_persen : null,
            ] + $this->batasTransport($request) + $titik);
            $this->simpanJarakKantor($request, $biaya);
            DB::commit();
            return redirect()->route('biaya-admin.index')->with('success', 'Biaya berhasil disimpan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $biaya = Biaya::findOrFail($id);
        $customers = ApiResponse::get('/api/get-customer')->json();
        return view('admin.admin_biaya_edit', [
            'biaya' => $biaya,
            'customers' => $customers
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $biaya = Biaya::findOrFail($id);
        $request->validate([
            // 'customer_id' => 'nullable'.$id,
            'jam_kerja' => 'nullable',
            'jam_lembur' => 'nullable',
            'kabel' => 'nullable',
            'transport' => 'nullable',
            'jarak_tempuh' => 'nullable',
            'markup_persen' => 'nullable|numeric|min:0|max:1000',
        ] + $this->aturanKantor() + BatasTransport::aturan($request), [], BatasTransport::NAMA + $this->namaKantor());
        $titik = $this->titik($request);
        $customerId = $biaya->customer_id;
        // dd($customerId);

        try {
            DB::beginTransaction();

            // Cek apakah sudah ada laporan dengan customer_id yang sama
            if ($request->customer_id != null) {
                return back()->withErrors(['customer_id' => 'Silahkan edit biaya sesuai ketentuan.']);
            }

            $biaya->update([
                'customer_id' => $customerId,
                'jam_kerja' => $request->jam_kerja,
                'jam_lembur' => $request->jam_lembur,
                'kabel' => $request->kabel,
                'transport' => $request->transport,
                'jarak_tempuh' => $request->jarak_tempuh,
                // kosong = ikut markup global di Pengaturan Tagihan
                'markup_persen' => $request->filled('markup_persen') ? $request->markup_persen : null,
            ] + $this->batasTransport($request) + $titik);
            $this->simpanJarakKantor($request, $biaya);
            DB::commit();
            return redirect()->route('biaya-admin.index')->with('success', 'Biaya berhasil disimpan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $biaya = Biaya::findOrFail($id);

        $biaya->delete();

        return redirect()->route('biaya-admin.index')->with('success', 'Biaya berhasil dihapus');
    }

    private function aturanKantor(): array
    {
        return ['titik' => 'nullable|string|max:500', 'jarak_kantor' => 'nullable|array', 'jarak_kantor.*' => 'nullable|numeric|min:0|max:' . KantorLaporan::MAKS_KM];
    }

    private function namaKantor(): array
    {
        return ['titik' => 'titik lokasi'] + KantorLaporan::cabang()->mapWithKeys(fn ($k) => ['jarak_kantor.' . $k->id => 'jarak dari ' . $k->nama])->all();
    }

    /** Titik mitra dari isian "lat,lng" / tautan Google Maps; tidak dikirim = tidak diubah, kosong = dihapus. */
    private function titik(Request $request): array
    {
        if (! KantorLaporan::tersedia() || ! $request->has('titik')) {
            return [];
        }
        $titik = DisiplinWorkOrder::bacaTitik($request->input('titik'));
        if (! $titik && $request->filled('titik')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['titik' => 'Titik lokasi tidak terbaca. Isi "lat,lng" (mis. -7.2575,112.7521) atau tempel tautan Google Maps yang memuat angkanya.']);
        }

        return ['lat' => $titik[0] ?? null, 'lng' => $titik[1] ?? null];
    }

    /** Jarak dari tiap kantor cabang; kosong / 0 = belum diisi (dipakai jarak kantor pusat dengan tanda). */
    private function simpanJarakKantor(Request $request, Biaya $biaya): void
    {
        $isian = (array) $request->input('jarak_kantor', []);
        foreach (KantorLaporan::cabang() as $id => $kantor) {
            if (! array_key_exists($id, $isian)) {
                continue;
            }
            $kunci = ['biaya_id' => $biaya->id, 'area_id' => $id];
            $lama = BiayaJarakKantor::where($kunci)->value('jarak_km');
            $baru = (float) $isian[$id] > 0 ? round((float) $isian[$id], 2) : null;
            if (($lama === null ? null : (float) $lama) === $baru) {
                continue;
            }
            $baru === null ? BiayaJarakKantor::where($kunci)->delete() : BiayaJarakKantor::updateOrCreate($kunci, ['jarak_km' => $baru, 'diubah_oleh' => session('user_id')]);
            Audit::catat('biaya.jarak_kantor', $biaya, null, 'Jarak dari ' . $kantor->nama . ' diubah', ['jarak_km' => $lama], ['jarak_km' => $baru]);
        }
    }

    /** Batas KM transport khusus mitra: kosong = ikut Pengaturan Tagihan, 0 = tanpa batas. Form lama tanpa kolom ini tidak mengubah nilainya. */
    private function batasTransport(Request $request): array
    {
        if (! BatasTransport::adaKolom()) {
            return [];
        }

        return collect(BatasTransport::KOLOM)->filter(fn ($k) => $request->has($k))
            ->mapWithKeys(fn ($k) => [$k => $request->filled($k) ? $request->input($k) : null])->all();
    }
}

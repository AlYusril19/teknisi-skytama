<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\GajiDetailDefault;
use App\Models\ItemGaji;
use App\Models\User;
use App\Services\HakAkses;
use App\Services\PemilikGaji;
use App\Services\PersetujuanGaji;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gaji per orang / per role: sumber tarif tagihan, bukan pembayaran gaji.
 * Semua perubahan lewat PersetujuanGaji (langsung berlaku atau diajukan ke superadmin / owner).
 */
class GajiDetailDefaultController extends Controller
{
    /** Batas kolom integer di database. */
    public const NOMINAL_MAKS = 2147483647;

    public function index()
    {
        $semua = GajiDetailDefault::get();
        $perStaff = $semua->whereNotNull('teknisi_id')->groupBy('teknisi_id');
        $perRole = $semua->whereNotNull('role')->groupBy('role');

        [$staff, $gudangGagal] = $this->staffAktif();
        // sama dengan tagihan: baris aktif milik orangnya dulu, bila tidak ada baru gaji role
        $listStaff = collect($staff)->map(function ($s) use ($perStaff, $perRole) {
            $milik = PemilikGaji::ringkas($perStaff->get($s['id'], collect()));
            $role = PemilikGaji::ringkas($perRole->get($s['role'], collect()));
            $status = $milik['aktif'] ? 'custom' : ($role['aktif'] ? 'default' : 'kosong');

            return ['id' => $s['id'], 'name' => $s['name'], 'role' => $s['role'], 'status' => $status,
                'gaji' => $status === 'custom' ? $milik['total'] : $role['total'], 'baris' => $milik['jumlah']];
        })->sortBy([fn ($a, $b) => ($b['status'] === 'custom') <=> ($a['status'] === 'custom'), fn ($a, $b) => $a['id'] <=> $b['id']])->values();

        $userRoles = collect(PemilikGaji::ROLE)->mapWithKeys(fn ($role) => [$role => PemilikGaji::ringkas($perRole->get($role, collect()))]);

        $lain = collect(PemilikGaji::diLuarDaftar($semua, $listStaff->pluck('id')->all()))
            ->map(fn ($p) => $p + PemilikGaji::ringkas((is_int($p['kunci']) ? $perStaff : $perRole)->get($p['kunci'], collect())));

        return view('admin.admin_gaji_default_index', compact('listStaff', 'userRoles', 'lain', 'gudangGagal')
            + ['pengajuan' => PersetujuanGaji::daftar()]);
    }

    /** Form lama "tambah gaji role" digabung ke halaman detail role. */
    public function create()
    {
        return redirect()->route('gaji-default.index');
    }

    public function store(Request $request)
    {
        return $this->jalankan(function () use ($request) {
            $data = $request->validate([
                'role' => ['nullable', 'required_without:teknisi_id', Rule::in([...PemilikGaji::ROLE, ...array_keys(HakAkses::daftarPeran())])],
                'teknisi_id' => 'nullable|integer|min:1',
                'item_gaji_id' => 'required|integer|exists:item_gaji,id',
            ] + $this->aturanNominal(), $this->pesanNominal());
            $role = $data['role'] ?? null;

            return PersetujuanGaji::tambah($role ? null : (int) $data['teknisi_id'], $role, (int) $data['item_gaji_id'],
                (int) $data['jumlah'], (bool) $data['aktif'], $data['alasan'] ?? null);
        });
    }

    /** Rincian gaji satu orang (id) atau satu role (nama role). */
    public function show(string $id)
    {
        [$teknisiId, $role] = $this->pemilik($id);
        $baris = PemilikGaji::baris($teknisiId, $role)->with('itemGaji')
            ->orderByRaw("CASE WHEN jenis = 'tambah' THEN 0 ELSE 1 END")->orderByDesc('jumlah')->get();
        abort_if($role !== null && $baris->isEmpty() && ! in_array($role, PemilikGaji::ROLE, true) && ! HakAkses::peran($role), 404);

        return view('admin.admin_gaji_default_show', [
            'kunci' => $id,
            'role' => $role,
            'staff' => $teknisiId ? PemilikGaji::user($teknisiId) : null,
            'baris' => $baris,
            'ringkas' => PemilikGaji::ringkas($baris),
            'listItemGaji' => ItemGaji::whereNotIn('id', $baris->pluck('item_gaji_id'))->where('aktif', 1)->orderBy('nama')->get(),
            'pengajuan' => PersetujuanGaji::daftar(fn ($q) => $q->where('teknisi_id', $teknisiId)->where('role', $role)->where('jenis', '!=', 'item')),
        ]);
    }

    public function edit(string $id)
    {
        return redirect()->route('gaji-default.index');
    }

    public function update(Request $request, int $id)
    {
        return $this->jalankan(function () use ($request, $id) {
            $data = $request->validate($this->aturanNominal(), $this->pesanNominal());

            return PersetujuanGaji::ubah($id, (int) $data['jumlah'], (bool) $data['aktif'], $data['alasan'] ?? null);
        });
    }

    public function destroy(Request $request, int $id)
    {
        return $this->jalankan(fn () => PersetujuanGaji::hapus($id, $this->alasan($request)));
    }

    /** Hapus semua item gaji milik satu orang / role sekaligus. */
    public function kosongkan(Request $request, string $pemilik)
    {
        return $this->jalankan(fn () => PersetujuanGaji::kosongkan(...[...$this->pemilik($pemilik), $this->alasan($request)]));
    }

    /** @return array{0: ?int, 1: ?string} [teknisi_id, role] */
    private function pemilik(string $kunci): array
    {
        return ctype_digit($kunci) ? [(int) $kunci, null] : [null, $kunci];
    }

    /**
     * Teknisi & helper aktif dari Gudang; bila Gudang gagal dipakai salinan lokal supaya halaman tetap terbuka.
     *
     * @return array{0: array, 1: bool} [daftar, gudang gagal?]
     */
    private function staffAktif(): array
    {
        $hasil = [];
        foreach (['get-teknisi', 'get-helper'] as $endpoint) {
            try {
                $res = ApiResponse::get("/api/{$endpoint}/" . session('user_id'));
                $data = $res->successful() ? $res->json() : null;
            } catch (\Throwable $e) {
                Log::info("Halaman gaji: {$endpoint} gagal: " . $e->getMessage());
                $data = null;
            }
            if (! is_array($data)) {
                return [User::aktif()->whereIn('role', PemilikGaji::ROLE)->get(['id', 'name', 'role'])->toArray(), true];
            }
            $hasil = array_merge($hasil, $data);
        }

        return [$hasil, false];
    }

    private function aturanNominal(): array
    {
        return [
            'jumlah' => 'required|integer|min:0|max:' . self::NOMINAL_MAKS,
            'aktif' => 'required|boolean',
            'alasan' => 'nullable|string|max:255',
        ];
    }

    private function pesanNominal(): array
    {
        return ['jumlah.required' => 'Nominal gaji wajib diisi.', 'jumlah.max' => 'Nominal gaji terlalu besar.'];
    }

    private function alasan(Request $request): ?string
    {
        return $request->validate(['alasan' => 'nullable|string|max:255'])['alasan'] ?? null;
    }

    private function jalankan(callable $aksi)
    {
        try {
            return back()->with('success', $aksi());
        } catch (ValidationException $e) {
            return back()->withInput()->with('error', $e->validator->errors()->first());
        }
    }
}

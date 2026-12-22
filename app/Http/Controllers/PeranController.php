<?php

namespace App\Http\Controllers;

use App\Models\Peran;
use App\Models\PeranUser;
use App\Models\User;
use App\Services\HakAkses;
use App\Services\UserMirror;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Kelola role & hak akses (khusus superadmin).
 * Role yang ditetapkan di sini hanya berlaku di web teknisi; role di gudang tidak diubah.
 */
class PeranController extends Controller
{
    public function index(Request $request)
    {
        $peran = Peran::orderByDesc('sistem')->orderBy('id')->get();
        $override = PeranUser::pluck('peran_kode', 'user_id');

        // daftar user = mirror lokal dari gudang (terisi saat user login / disinkron). Status disegarkan dari gudang sekarang
        // bila sudah > 1 menit, supaya akun yang baru dinonaktifkan langsung hilang dari daftar.
        UserMirror::segarkanStatus(session('api_token'), 60);
        UserMirror::syncMitra(session('api_token')); // akun mitra yang belum pernah login ikut tampil
        $cari = trim((string) $request->input('cari'));
        $users = User::query()
            ->where('email', 'not like', 'stale-%')
            ->when($cari !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%$cari%")->orWhere('email', 'like', "%$cari%")))
            ->orderBy('name')
            ->get()
            ->map(function ($u) use ($override) {
                $u->peran_efektif = $override[$u->id] ?? $u->role;
                $u->ditimpa = isset($override[$u->id]);
                $u->nonaktif = filled($u->status) && ! LoginController::statusAktif($u->status);

                return $u;
            });

        // akun nonaktif tidak bisa login: disembunyikan dari daftar & hitungan, bisa ditampilkan dengan ?nonaktif=1
        $jumlahNonaktif = $users->where('nonaktif', true)->count();
        $tampilNonaktif = $request->boolean('nonaktif');
        $jumlahPerPeran = $users->where('nonaktif', false)->countBy('peran_efektif');
        if (! $tampilNonaktif) {
            $users = $users->where('nonaktif', false)->values();
        }

        return view('admin.admin_peran_index', compact('peran', 'users', 'jumlahPerPeran', 'cari', 'jumlahNonaktif', 'tampilNonaktif'));
    }

    public function create()
    {
        return view('admin.admin_peran_form', ['peran' => new Peran(['portal' => 'admin', 'izin' => []])]);
    }

    public function store(Request $request)
    {
        $data = $this->data($request);
        $data['kode'] = $this->kodeUnik($request->input('kode') ?: $data['nama']);
        $data['sistem'] = false;
        $baru = Peran::create($data);
        HakAkses::resetCache();
        \App\Services\Audit::catat('peran.buat', $baru, null, 'Role ' . $baru->nama . ' dibuat', null, $data);

        return redirect()->route('peran.index')->with('success', 'Role "' . $data['nama'] . '" dibuat dengan kode ' . $data['kode'] . '.');
    }

    public function edit(Peran $peran)
    {
        return view('admin.admin_peran_form', compact('peran'));
    }

    public function update(Request $request, Peran $peran)
    {
        if ($peran->kode === HakAkses::SUPERADMIN) {
            return back()->with('error', 'Role superadmin selalu punya semua akses dan tidak bisa diubah.');
        }
        // portal role bawaan dikunci supaya halaman teknisi / mitra tidak tiba-tiba tertutup
        $data = $this->data($request, $peran->sistem ? $peran->portal : null);
        $peran->fill($data);
        [$sebelum, $sesudah] = \App\Services\Audit::perubahan($peran);
        $peran->save();
        HakAkses::resetCache();
        if ($sesudah) {
            \App\Services\Audit::catat('peran.ubah', $peran, null, 'Role ' . $peran->nama . ' diubah', $sebelum, $sesudah);
        }

        return redirect()->route('peran.index')->with('success', 'Role "' . $peran->nama . '" diperbarui. Berlaku langsung untuk user yang sedang login.');
    }

    public function destroy(Peran $peran)
    {
        if ($peran->sistem) {
            return back()->with('error', 'Role bawaan tidak bisa dihapus. Kosongkan centangnya jika tidak dipakai.');
        }
        if (PeranUser::where('peran_kode', $peran->kode)->exists() || User::where('role', $peran->kode)->exists()) {
            return back()->with('error', 'Role masih dipakai user. Pindahkan user ke role lain dulu.');
        }
        $peran->delete();
        HakAkses::resetCache();
        \App\Services\Audit::catat('peran.hapus', $peran, null, 'Role ' . $peran->nama . ' dihapus', $peran->only(['kode', 'nama', 'portal', 'izin']));

        return back()->with('success', 'Role dihapus.');
    }

    /** Tetapkan role user di web ini. Kosong = kembali ikut role dari gudang. */
    public function aturUser(Request $request, $userId)
    {
        $request->validate(['peran_kode' => ['nullable', Rule::exists('peran', 'kode')]]);
        $user = User::findOrFail($userId);
        $baru = $request->input('peran_kode') ?: null;
        if (! $user->isAktif()) {
            return back()->with('error', 'Akun ' . $user->name . ' nonaktif, role-nya tidak bisa diubah.');
        }

        if ((int) $userId === (int) session('user_id')) {
            return back()->with('error', 'Anda tidak bisa mengubah role Anda sendiri.');
        }

        $override = PeranUser::pluck('peran_kode', 'user_id');
        $lama = $override[$user->id] ?? $user->role;
        $efektifBaru = $baru ?? $user->role;
        if ($lama === HakAkses::SUPERADMIN && $efektifBaru !== HakAkses::SUPERADMIN) {
            $sisa = User::where('id', '!=', $user->id)->get()
                ->filter(fn ($u) => ($override[$u->id] ?? $u->role) === HakAkses::SUPERADMIN)->count();
            if ($sisa === 0) {
                return back()->with('error', 'Minimal harus ada satu superadmin.');
            }
        }

        if ($baru === null || $baru === $user->role) {
            PeranUser::where('user_id', $user->id)->delete(); // sama dengan role gudang: tidak perlu ditimpa
        } else {
            PeranUser::updateOrCreate(['user_id' => $user->id], ['peran_kode' => $baru, 'diubah_oleh' => session('user_id')]);
        }

        \App\Services\Audit::catat('peran.atur_user', 'User', (int) $user->id, 'Role ' . $user->name . ': ' . $lama . ' → ' . $efektifBaru, ['peran' => $lama], ['peran' => $efektifBaru]);

        return back()->with('success', 'Role ' . $user->name . ' sekarang: ' . (HakAkses::peran($efektifBaru)['nama'] ?? $efektifBaru) . '.');
    }

    private function data(Request $request, ?string $portalTerkunci = null): array
    {
        $data = $request->validate([
            'nama' => 'required|string|max:60',
            'portal' => ['required', Rule::in(array_keys(HakAkses::PORTAL))],
            'izin' => 'nullable|array',
            'izin.*' => [Rule::in(HakAkses::semuaKodeIzin())],
            'keterangan' => 'nullable|string|max:255',
        ]);
        if ($portalTerkunci) {
            $data['portal'] = $portalTerkunci;
        }
        // izin menu berlaku untuk portal admin; portal teknisi hanya izin tertentu (NMS), mitra tidak ada
        $data['izin'] = array_values(array_intersect(array_unique($data['izin'] ?? []), HakAkses::izinUntukPortal($data['portal'])));

        return $data;
    }

    private function kodeUnik(string $dasar): string
    {
        $kode = Str::limit(Str::slug($dasar, '_'), 24, '') ?: 'role';
        $hasil = $kode;
        $i = 2;
        while (Peran::where('kode', $hasil)->exists()) {
            $hasil = $kode . '_' . $i++;
        }

        return $hasil;
    }
}

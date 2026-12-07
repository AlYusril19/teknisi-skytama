<?php

namespace App\Http\Controllers;

use App\Models\KpiNilai;
use App\Models\KpiSkema;
use App\Models\KpiSkemaUser;
use App\Models\User;
use App\Services\Audit;
use App\Services\HakAkses;
use App\Services\Kpi\HitungKpi;
use App\Services\Kpi\PengaturanKpi;
use App\Services\Kpi\SkemaKpi;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Skema KPI (izin gaji): tanggung jawab yang dinilai + bobot, aturan nilai, role yang dibebani,
 * dan pengecualian per pengguna (skema lain / tidak dinilai, wajib alasan).
 */
class KpiSkemaController extends Controller
{
    public function index(Request $request)
    {
        SkemaKpi::reset();
        $peta = SkemaKpi::peta();
        $skema = KpiSkema::orderByDesc('aktif')->orderBy('id')->get();
        $pakai = collect($peta)->groupBy(fn ($x) => $x['skema']?->id ?? 0)->map->count();
        $semuaPengguna = User::aktif()->where('role', '!=', 'mitra')->orderBy('name')->get(['id', 'name', 'role']);
        // role yang tidak dibebani KPI (tanpa pengecualian) disembunyikan agar tabel tidak ramai
        $relevan = fn ($u) => ($peta[$u->id]['skema'] ?? null) || ($peta[$u->id]['sumber'] ?? '-') === 'pengguna';
        $semua = $request->boolean('semua');

        return view('admin.kpi.skema_index', [
            'skema' => $skema,
            'pakai' => $pakai,
            'peta' => $peta,
            'pengguna' => $semua ? $semuaPengguna : $semuaPengguna->filter($relevan)->values(),
            'tersembunyi' => $semuaPengguna->reject($relevan)->values(),
            'semua' => $semua,
            'kecuali' => KpiSkemaUser::get()->keyBy('user_id'),
            'peran' => $this->peran(),
        ]);
    }

    public function create()
    {
        return $this->form(new KpiSkema(['aktif' => true, 'komponen' => [], 'nilai' => [], 'peran' => []]));
    }

    public function store(Request $request)
    {
        $data = $this->validasi($request);
        $s = KpiSkema::create($data);
        SkemaKpi::reset();
        Audit::catat('kpi.skema', $s, null, 'Skema KPI dibuat: ' . $s->nama, null, $data);

        return redirect()->route('kpi-skema.index')->with('success', 'Skema ' . $s->nama . ' dibuat. Berlaku saat KPI periode draf dihitung (ulang).');
    }

    public function edit(KpiSkema $kpi_skema)
    {
        return $this->form($kpi_skema);
    }

    public function update(Request $request, KpiSkema $kpi_skema)
    {
        $data = $this->validasi($request, $kpi_skema);
        $sebelum = $kpi_skema->only(array_keys($data));
        $kpi_skema->update($data);
        SkemaKpi::reset();
        Audit::catat('kpi.skema', $kpi_skema, null, 'Skema KPI diubah: ' . $kpi_skema->nama, $sebelum, $data);

        return redirect()->route('kpi-skema.index')->with('success', 'Skema ' . $kpi_skema->nama . ' disimpan. Berlaku saat KPI periode draf dihitung (ulang); periode terkunci tidak berubah.');
    }

    public function destroy(KpiSkema $kpi_skema)
    {
        if (KpiNilai::where('kpi_skema_id', $kpi_skema->id)->exists() || KpiSkemaUser::where('kpi_skema_id', $kpi_skema->id)->exists()) {
            return back()->with('error', 'Skema ' . $kpi_skema->nama . ' sudah dipakai (nilai KPI / pengecualian pengguna). Nonaktifkan saja agar riwayat tetap utuh.');
        }
        $kpi_skema->delete();
        SkemaKpi::reset();
        Audit::catat('kpi.skema', 'KpiSkema', $kpi_skema->id, 'Skema KPI dihapus: ' . $kpi_skema->nama, $kpi_skema->only(['kode', 'nama', 'komponen', 'peran']));

        return back()->with('success', 'Skema dihapus.');
    }

    /** Pengecualian satu pengguna: ikut role (hapus pengecualian), skema lain, atau tidak dinilai. */
    public function pengguna(Request $request, User $user)
    {
        if ($user->role === 'mitra') {
            abort(404);
        }
        if (! $user->isAktif()) {
            return back()->with('error', 'Akun ' . $user->name . ' nonaktif, skema KPI-nya tidak bisa diubah.');
        }
        $data = $request->validate([
            'skema' => ['required', function ($a, $v, $gagal) {
                if (! in_array((string) $v, ['role', 'tidak'], true) && ! (ctype_digit((string) $v) && KpiSkema::whereKey((int) $v)->exists())) {
                    $gagal('Skema tidak ditemukan.');
                }
            }],
            'alasan' => 'nullable|required_unless:skema,role|string|max:500',
        ], ['alasan.required_unless' => 'Alasan wajib diisi saat mengecualikan pengguna dari skema role-nya.']);

        $data['skema'] = (string) $data['skema'];
        $sebelum = optional(KpiSkemaUser::where('user_id', $user->id)->first())->only(['kpi_skema_id', 'alasan']);
        if ($data['skema'] === 'role') {
            KpiSkemaUser::where('user_id', $user->id)->delete();
        } else {
            KpiSkemaUser::updateOrCreate(['user_id' => $user->id], [
                'kpi_skema_id' => $data['skema'] === 'tidak' ? null : (int) $data['skema'],
                'alasan' => trim($data['alasan']),
                'diubah_oleh' => session('user_id'),
            ]);
        }
        SkemaKpi::reset();
        $skema = SkemaKpi::untuk($user->id);
        $teks = $data['skema'] === 'role'
            ? 'kembali mengikuti skema role (' . ($skema->nama ?? 'tidak dinilai') . ')'
            : ($data['skema'] === 'tidak' ? 'tidak dinilai KPI' : 'skema ' . ($skema->nama ?? '#' . $data['skema'] . ' (nonaktif)'));
        Audit::catat('kpi.skema_pengguna', $user, null, 'KPI ' . $user->name . ': ' . $teks . ($data['skema'] === 'role' ? '' : ' · ' . trim($data['alasan'])),
            $sebelum, ['skema' => $data['skema'], 'alasan' => $data['alasan'] ?? null]);
        HitungKpi::kabari($user->id, 'Pengaturan KPI Anda diubah admin: ' . $teks . '.'
            . ($data['skema'] === 'role' ? '' : "\nAlasan: " . trim($data['alasan'])) . "\nBerlaku untuk periode yang belum dikunci saat dihitung (ulang).");

        return back()->with('success', 'KPI ' . $user->name . ': ' . $teks . '.');
    }

    // ------------------------------------------------------------------

    private function form(KpiSkema $s)
    {
        return view('admin.kpi.skema_form', [
            's' => $s,
            'peran' => $this->peran(),
            'dipakaiRole' => KpiSkema::where('aktif', true)->when($s->exists, fn ($q) => $q->whereKeyNot($s->id))->get()
                ->flatMap(fn ($x) => collect((array) $x->peran)->mapWithKeys(fn ($r) => [$r => $x->nama]))->all(),
            'global' => PengaturanKpi::semua(),
            'label' => PengaturanKpi::LABEL,
        ]);
    }

    /** Role yang bisa dibebani KPI (semua kecuali portal mitra). */
    private function peran(): array
    {
        return collect(HakAkses::daftarPeran())->reject(fn ($p) => ($p['portal'] ?? null) === 'mitra' || $p['kode'] === 'mitra')
            ->map(fn ($p) => $p['nama'] ?? $p['kode'])->all();
    }

    private function validasi(Request $request, ?KpiSkema $s = null): array
    {
        $kunciNilai = collect(SkemaKpi::NILAI)->flatten()->all();
        $aturan = [
            'kode' => $s ? 'prohibited' : ['required', 'alpha_dash', 'max:20', Rule::unique('kpi_skema', 'kode')],
            'nama' => 'required|string|max:100',
            'keterangan' => 'nullable|string|max:500',
            'aktif' => 'nullable|boolean',
            'komponen' => 'required|array',
            'peran' => 'nullable|array',
            'peran.*' => ['string', Rule::in(array_keys($this->peran()))],
            'nilai' => 'nullable|array',
        ];
        foreach (array_keys(SkemaKpi::KOMPONEN) as $k) {
            $aturan['komponen.' . $k] = 'nullable|numeric|min:0|max:100';
        }
        foreach ($kunciNilai as $k) {
            $aturan['nilai.' . $k] = 'nullable|numeric|min:0|max:100000000';
        }
        $atribut = ['kode' => 'kode', 'nama' => 'nama skema'];
        foreach (SkemaKpi::KOMPONEN as $k => $c) {
            $atribut['komponen.' . $k] = 'bobot ' . $c['label'];
        }
        foreach ($kunciNilai as $k) {
            $atribut['nilai.' . $k] = PengaturanKpi::LABEL[$k] ?? $k;
        }
        $v = $request->validate($aturan, [], $atribut);

        $komponen = collect($v['komponen'])->only(array_keys(SkemaKpi::KOMPONEN))
            ->filter(fn ($b) => $b !== null && $b !== '' && (float) $b > 0)->map(fn ($b) => round((float) $b, 2))->all();
        if (! $komponen) {
            throw ValidationException::withMessages(['komponen' => 'Pilih minimal satu tanggung jawab (bobot > 0).']);
        }
        if (abs(array_sum($komponen) - 100) > 0.01) {
            throw ValidationException::withMessages(['komponen' => 'Jumlah bobot harus 100 (sekarang ' . (array_sum($komponen) + 0) . ').']);
        }

        $aktif = (bool) ($v['aktif'] ?? false);
        $peran = array_values(array_unique($v['peran'] ?? []));
        if ($aktif && $peran) {
            $bentrok = KpiSkema::where('aktif', true)->when($s, fn ($q) => $q->whereKeyNot($s->id))->get()
                ->filter(fn ($x) => array_intersect($peran, (array) $x->peran))
                ->map(fn ($x) => implode(', ', array_intersect($peran, (array) $x->peran)) . ' (sudah di skema ' . $x->nama . ')');
            if ($bentrok->isNotEmpty()) {
                throw ValidationException::withMessages(['peran' => 'Satu role hanya boleh dibebani satu skema aktif: ' . $bentrok->implode('; ') . '. Untuk orang tertentu gunakan pengecualian pengguna.']);
            }
        }

        $data = [
            'nama' => $v['nama'],
            'keterangan' => $v['keterangan'] ?? null,
            'aktif' => $aktif,
            'komponen' => $komponen,
            'peran' => $peran,
            'nilai' => collect($v['nilai'] ?? [])->only($kunciNilai)->filter(fn ($x) => $x !== null && $x !== '')->map(fn ($x) => $x + 0)->all(),
        ];
        if (! $s) {
            $data['kode'] = strtolower($v['kode']);
        }

        return $data;
    }
}

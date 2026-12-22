<?php

namespace App\Http\Controllers\Nms;

use App\Http\Controllers\Controller;
use App\Nms\BillingNms;
use App\Nms\Models\Pppoe;
use App\Nms\Models\Titik;
use App\Nms\Models\TitikPelanggan;
use App\Nms\Pengumpul;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Kelola titik OLT/PON/ODC/ODP dan pasangan pelanggan PPPoE ke ODP (docs/RANCANGAN-NMS-PETA-PELANGGAN.md). */
class TitikController extends Controller
{
    private function nonaktif()
    {
        if (! Pengumpul::aktif()) {
            return response()->view('nms.nonaktif');
        }

        return Titik::aktif() ? null : response()->view('nms.titik_nonaktif');
    }

    public function index(Request $request, BillingNms $billing)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $f = $request->validate([
            'cari' => ['nullable', 'string', 'max:60'],
            'odp' => ['nullable', 'string', 'max:20'], // belum | semua | id ODP
            'ubah' => ['nullable', 'integer'],
        ]);
        $titik = Titik::withCount('pelanggan')->orderBy('nama')->get();
        $pohon = self::urutPohon($titik);
        $ubah = isset($f['ubah']) ? $titik->firstWhere('id', (int) $f['ubah']) : null;

        // daftar pelanggan: Billing (termasuk yang belum pernah online) + sesi yang terlihat di router
        $pelanggan = [];
        $billingGagal = null;
        try {
            foreach ($billing->petaPppoe() as $u => $b) {
                $pelanggan[$u] = ['username' => $u, 'nama' => $b['nama'], 'kode' => $b['kode'], 'router' => null, 'online' => null, 'state' => $b['state'] ?? null];
            }
        } catch (\Throwable $e) {
            $billingGagal = $e->getMessage();
        }
        foreach (Pppoe::with('perangkat:id,nama')->get() as $p) {
            $u = mb_strtolower($p->username);
            $pelanggan[$u] = ['username' => $u, 'nama' => $pelanggan[$u]['nama'] ?? $p->pelanggan_nama, 'kode' => $pelanggan[$u]['kode'] ?? $p->pelanggan_kode,
                'router' => $p->perangkat?->nama, 'online' => ($pelanggan[$u]['online'] ?? false) || $p->online, 'state' => $pelanggan[$u]['state'] ?? null];
        }
        $pasangan = TitikPelanggan::get()->keyBy('username');
        foreach ($pasangan as $u => $tp) { // sudah dipasang tapi tidak ada di Billing / router
            $pelanggan[$u] ??= ['username' => $u, 'nama' => null, 'kode' => null, 'router' => null, 'online' => null, 'state' => $tp->billing_state];
        }
        $odpFilter = $f['odp'] ?? 'belum';
        $cari = mb_strtolower(trim($f['cari'] ?? ''));
        $daftar = collect($pelanggan)
            ->map(fn ($p) => $p + ['tp' => $pasangan->get($p['username'])])
            ->filter(fn ($p) => match ($odpFilter) {
                'belum' => $p['tp'] === null,
                'semua' => true,
                default => $p['tp'] && (int) $p['tp']->titik_id === (int) $odpFilter,
            })
            ->filter(fn ($p) => $cari === '' || str_contains(mb_strtolower($p['username'] . ' ' . $p['nama'] . ' ' . $p['kode'] . ' ' . $p['router']), $cari))
            ->sortBy(fn ($p) => mb_strtolower($p['nama'] ?: $p['username']))
            ->values();

        return view('nms.titik', [
            'pohon' => $pohon, 'titik' => $titik, 'ubah' => $ubah, 'daftar' => $daftar, 'f' => $f + ['odp' => $odpFilter],
            'billingGagal' => $billingGagal, 'jumlahBelum' => collect($pelanggan)->keys()->diff($pasangan->keys())->count(),
            'odp' => $titik->where('jenis', 'odp')->sortBy('nama'),
        ]);
    }

    /** Urutan tampilan pohon: induk lalu anak-anaknya, dengan kedalaman. @return list<array{0: Titik, 1: int}> */
    public static function urutPohon($titik): array
    {
        $anak = $titik->groupBy(fn ($t) => $t->induk_id && $titik->contains('id', $t->induk_id) ? $t->induk_id : 0);
        $hasil = [];
        $sudah = [];
        $jalan = function ($induk, $dalam) use (&$jalan, &$hasil, &$sudah, $anak) {
            foreach (($anak[$induk] ?? collect())->sortBy(fn ($t) => array_search($t->jenis, array_keys(Titik::JENIS)) . mb_strtolower($t->nama)) as $t) {
                if (isset($sudah[$t->id])) {
                    continue;
                }
                $sudah[$t->id] = true;
                $hasil[] = [$t, $dalam];
                $jalan($t->id, $dalam + 1);
            }
        };
        $jalan(0, 0);
        foreach ($titik as $t) { // sisa (induk melingkar)
            if (! isset($sudah[$t->id])) {
                $hasil[] = [$t, 0];
            }
        }

        return $hasil;
    }

    private function aturan(?Titik $titik = null): array
    {
        return [
            'jenis' => ['required', Rule::in(array_keys(Titik::JENIS))],
            'nama' => ['required', 'string', 'max:80'],
            'induk_id' => ['nullable', 'integer', Rule::exists('nms_titik', 'id')],
            'ip' => ['nullable', 'ip'],
            'kapasitas' => ['nullable', 'integer', 'min:1', 'max:256'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'alamat' => ['nullable', 'string', 'max:160'],
            'keterangan' => ['nullable', 'string', 'max:' . Titik::KETERANGAN_MAKS],
            'aktif' => ['nullable', 'boolean'],
        ];
    }

    /** Cek aturan yang butuh data lain: induk boleh, tidak melingkar, nama unik per jenis. */
    private function periksa(array $d, ?Titik $titik = null): ?string
    {
        if (! empty($d['induk_id'])) {
            $induk = Titik::find($d['induk_id']);
            if (! in_array($induk->jenis, Titik::INDUK_BOLEH[$d['jenis']], true)) {
                return Titik::JENIS[$d['jenis']] . ' tidak bisa berinduk ' . $induk->labelJenis() . '.';
            }
            if ($titik && in_array((int) $induk->id, $titik->idTurunan(), true)) {
                return 'Induk tidak boleh titik ini sendiri atau turunannya.';
            }
        }
        $kembar = Titik::where('jenis', $d['jenis'])->where('nama', $d['nama'])->when($titik, fn ($q) => $q->where('id', '!=', $titik->id))->exists();

        return $kembar ? Titik::JENIS[$d['jenis']] . " dengan nama {$d['nama']} sudah ada." : null;
    }

    private function isi(array $d, Request $request): array
    {
        return [
            'jenis' => $d['jenis'], 'nama' => trim($d['nama']), 'induk_id' => $d['induk_id'] ?? null,
            'ip' => $d['jenis'] === 'olt' ? ($d['ip'] ?? null) : null,
            'kapasitas' => $d['kapasitas'] ?? null, 'lat' => $d['lat'] ?? null, 'lng' => $d['lng'] ?? null,
            'alamat' => $d['alamat'] ?? null, 'keterangan' => $d['keterangan'] ?? null, 'aktif' => $request->boolean('aktif', true),
        ];
    }

    public function simpan(Request $request)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $d = $request->validate($this->aturan());
        if ($err = $this->periksa($d)) {
            return back()->withInput()->with('error', $err);
        }
        $t = Titik::create($this->isi($d, $request));
        Audit::catat('nms.titik.tambah', $t, null, "Tambah titik {$t->namaLengkap()}");

        return back()->with('success', "{$t->namaLengkap()} ditambahkan.");
    }

    public function ubah(Request $request, Titik $titik)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $d = $request->validate($this->aturan($titik));
        if ($err = $this->periksa($d, $titik)) {
            return back()->withInput()->with('error', $err);
        }
        if ($titik->anak()->get()->contains(fn ($a) => ! in_array($d['jenis'], Titik::INDUK_BOLEH[$a->jenis], true))) {
            return back()->withInput()->with('error', 'Jenis tidak bisa diubah: titik di bawahnya tidak boleh berinduk ' . Titik::JENIS[$d['jenis']] . '.');
        }
        if ($d['jenis'] !== 'odp' && $titik->pelanggan()->exists()) {
            return back()->withInput()->with('error', 'Titik ini masih punya pelanggan; hanya ODP yang boleh punya pelanggan.');
        }
        $sebelum = $titik->only(['jenis', 'nama', 'induk_id', 'ip', 'lat', 'lng']);
        $titik->update($this->isi($d, $request));
        Audit::catat('nms.titik.ubah', $titik, null, "Ubah titik {$titik->namaLengkap()}", $sebelum, $titik->only(array_keys($sebelum)));

        return redirect()->route('nms.titik')->with('success', "{$titik->namaLengkap()} disimpan.");
    }

    public function hapus(Titik $titik)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        if ($titik->anak()->exists() || $titik->pelanggan()->exists()) {
            return back()->with('error', "{$titik->namaLengkap()} masih punya titik di bawahnya atau pelanggan. Pindahkan dulu.");
        }
        $nama = $titik->namaLengkap();
        $titik->delete();
        Audit::catat('nms.titik.hapus', 'Titik', $titik->id, "Hapus titik {$nama}");

        return back()->with('success', "{$nama} dihapus.");
    }

    public function pasang(Request $request)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $d = $request->validate([
            'username' => ['required', 'array', 'min:1', 'max:1000'],
            'username.*' => ['required', 'string', 'max:64'],
            'titik_id' => ['required', 'integer', Rule::exists('nms_titik', 'id')->where('jenis', 'odp')],
        ], ['titik_id.exists' => 'Pilih ODP tujuan.', 'username.required' => 'Centang minimal satu pelanggan.']);
        $odp = Titik::findOrFail($d['titik_id']);
        $user = collect($d['username'])->map(fn ($u) => mb_strtolower(trim($u)))->filter()->unique()->values();
        foreach ($user as $u) {
            TitikPelanggan::updateOrCreate(['username' => $u], ['titik_id' => $odp->id]);
        }
        Audit::catat('nms.titik.pasang', $odp, null, "Pasang {$user->count()} pelanggan ke {$odp->namaLengkap()}: " . mb_substr($user->implode(', '), 0, 400));
        $isi = $odp->pelanggan()->count();
        $pesan = "{$user->count()} pelanggan dipasang ke {$odp->namaLengkap()}.";
        if ($odp->kapasitas && $isi > $odp->kapasitas) {
            $pesan .= " Perhatian: ODP berisi {$isi} pelanggan, melebihi kapasitas {$odp->kapasitas} port.";
        }

        return back()->with('success', $pesan);
    }

    public function lepas(Request $request)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $d = $request->validate([
            'username' => ['required', 'array', 'min:1', 'max:1000'],
            'username.*' => ['required', 'string', 'max:64'],
        ], ['username.required' => 'Centang minimal satu pelanggan.']);
        $user = collect($d['username'])->map(fn ($u) => mb_strtolower(trim($u)))->unique();
        $n = TitikPelanggan::whereIn('username', $user)->delete();
        Audit::catat('nms.titik.lepas', 'TitikPelanggan', null, "Lepas {$n} pelanggan dari ODP: " . mb_substr($user->implode(', '), 0, 400));

        return back()->with('success', "{$n} pelanggan dilepas dari ODP.");
    }

    public function posisi(Request $request)
    {
        if (! Titik::aktif()) {
            abort(404);
        }
        $d = $request->validate([
            'posisi' => ['required', 'array', 'max:2000'],
            'posisi.*.x' => ['required', 'numeric', 'between:-100000,100000'],
            'posisi.*.y' => ['required', 'numeric', 'between:-100000,100000'],
        ]);
        $n = 0;
        foreach ($d['posisi'] as $id => $p) {
            $n += Titik::whereKey((int) $id)->update(['x' => round($p['x'], 1), 'y' => round($p['y'], 1)]);
        }

        return response()->json(['disimpan' => $n]);
    }
}

<?php

namespace App\Http\Controllers\Nms;

use App\Http\Controllers\Controller;
use App\Models\Pengaturan;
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

        [$pelanggan, $pasangan, $billingGagal] = $this->semuaPelanggan($billing);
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

    /** Semua pelanggan PPPoE yang dikenal. @return array{0: array<string, array>, 1: \Illuminate\Support\Collection, 2: ?string} [pelanggan per username, pasangan ODP per username, galat Billing] */
    private function semuaPelanggan(BillingNms $billing): array
    {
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

        return [$pelanggan, $pasangan, $billingGagal];
    }

    /** Cari pelanggan untuk dipasang dari panel ODP di peta (JSON). Yang belum punya ODP lebih dulu, maksimal 30. */
    public function cariPelanggan(Request $request, BillingNms $billing)
    {
        abort_unless(Pengumpul::aktif() && Titik::aktif(), 404);
        $cari = mb_strtolower(trim($request->validate(['cari' => ['nullable', 'string', 'max:60']])['cari'] ?? ''));
        [$pelanggan, $pasangan, $billingGagal] = $this->semuaPelanggan($billing);
        $titik = Titik::pluck('nama', 'id');
        $cocok = collect($pelanggan)
            ->filter(fn ($p) => $cari === '' || str_contains(mb_strtolower($p['username'] . ' ' . $p['nama'] . ' ' . $p['kode']), $cari))
            ->map(fn ($p) => ['u' => $p['username'], 'nama' => $p['nama'], 'kode' => $p['kode'], 'online' => $p['online'],
                'titik_id' => ($id = $pasangan->get($p['username'])?->titik_id) ? (int) $id : null, 'odp' => $id ? $titik->get($id) : null])
            ->sortBy(fn ($p) => ($p['titik_id'] ? '1' : '0') . mb_strtolower($p['nama'] ?: $p['u']))
            ->values();

        return response()->json(['pelanggan' => $cocok->take(30), 'jumlah' => $cocok->count(), 'billing_gagal' => $billingGagal !== null]);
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
            'lewat_id' => ['nullable', 'integer', Rule::exists('nms_titik', 'id')],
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
        if (! empty($d['lewat_id']) && (int) $d['lewat_id'] !== (int) ($d['induk_id'] ?? 0) && ($err = $this->periksaLewat($d, $titik))) {
            return $err;
        }
        $kembar = Titik::where('jenis', $d['jenis'])->where('nama', $d['nama'])->when($titik, fn ($q) => $q->where('id', '!=', $titik->id))->exists();

        return $kembar ? Titik::JENIS[$d['jenis']] . " dengan nama {$d['nama']} sudah ada." : null;
    }

    /** Kabel hanya numpang lewat box lain: box ODC/ODP yang bukan titik ini, bukan turunannya, dan tidak saling melewati. */
    private function periksaLewat(array $d, ?Titik $titik): ?string
    {
        $lewat = Titik::find($d['lewat_id']);
        if (! in_array($d['jenis'], Titik::LEWAT, true) || ! in_array($lewat->jenis, Titik::LEWAT, true)) {
            return 'Lewat box hanya untuk ODC / ODP.';
        }
        if (empty($d['induk_id'])) {
            return 'Pilih dulu asal kabelnya (induk) sebelum mengisi lewat box.';
        }
        if ($titik && in_array((int) $lewat->id, $titik->idTurunan(), true)) {
            return 'Kabel tidak bisa lewat titik ini sendiri atau titik di bawahnya.';
        }
        $rantai = Titik::pluck('lewat_id', 'id');
        for ($i = (int) $lewat->id, $n = 0; $titik && $i && $n < 100; $i = (int) ($rantai[$i] ?? 0), $n++) {
            if ($i === (int) $titik->id) {
                return "Kabel {$lewat->namaLengkap()} sudah lewat box ini, jadi tidak bisa saling melewati.";
            }
        }

        return null;
    }

    /** Lewat box hanya berlaku bila ada induk dan box itu bukan induknya sendiri. */
    private static function lewat(string $jenis, $induk, $lewat): ?int
    {
        return $lewat && $induk && (int) $lewat !== (int) $induk && in_array($jenis, Titik::LEWAT, true) ? (int) $lewat : null;
    }

    private function isi(array $d, Request $request): array
    {
        // dikirim oleh form yang mengenal isian ini saja, supaya simpan dari form lain tidak menghapusnya
        $lewat = $request->has('lewat_id') ? ['lewat_id' => self::lewat($d['jenis'], $d['induk_id'] ?? null, $d['lewat_id'] ?? null)] : [];

        return $lewat + [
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
        // x, y hanya dikirim dari peta (titik ditaruh di tempat yang diklik)
        $d = $request->validate($this->aturan() + [
            'x' => ['nullable', 'numeric', 'between:-100000,100000', 'required_with:y'],
            'y' => ['nullable', 'numeric', 'between:-100000,100000', 'required_with:x'],
        ]);
        if ($err = $this->periksa($d)) {
            return $this->gagal($request, $err);
        }
        $t = Titik::create($this->isi($d, $request) + ['x' => $d['x'] ?? null, 'y' => $d['y'] ?? null]);
        Audit::catat('nms.titik.tambah', $t, null, "Tambah titik {$t->namaLengkap()}");

        $pesan = "{$t->namaLengkap()} ditambahkan.";

        return $request->expectsJson() ? response()->json(['pesan' => $pesan, 'id' => $t->id], 201) : back()->with('success', $pesan);
    }

    public function ubah(Request $request, Titik $titik)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $d = $request->validate($this->aturan($titik));
        if ($r = $this->sudahDiubah($request, $titik)) {
            return $r;
        }
        if ($err = $this->periksa($d, $titik)) {
            return $this->gagal($request, $err);
        }
        if ($titik->anak()->get()->contains(fn ($a) => ! in_array($d['jenis'], Titik::INDUK_BOLEH[$a->jenis], true))) {
            return $this->gagal($request, 'Jenis tidak bisa diubah: titik di bawahnya tidak boleh berinduk ' . Titik::JENIS[$d['jenis']] . '.');
        }
        if ($d['jenis'] !== 'odp' && $titik->pelanggan()->exists()) {
            return $this->gagal($request, 'Titik ini masih punya pelanggan; hanya ODP yang boleh punya pelanggan.');
        }
        $sebelum = $titik->only(['jenis', 'nama', 'induk_id', 'lewat_id', 'ip', 'lat', 'lng']);
        $titik->update($this->isi($d, $request));
        Audit::catat('nms.titik.ubah', $titik, null, "Ubah titik {$titik->namaLengkap()}", $sebelum, $titik->only(array_keys($sebelum)));

        $pesan = "{$titik->namaLengkap()} disimpan.";

        return $request->expectsJson() ? response()->json(['pesan' => $pesan, 'rev' => $titik->fresh()->rev()]) : redirect()->route('nms.titik')->with('success', $pesan);
    }

    /** Pindah / lepas induk saja (line yang diseret di peta pelanggan). */
    public function induk(Request $request, Titik $titik)
    {
        abort_unless(Pengumpul::aktif() && Titik::aktif(), 404);
        // dari = induk yang dilihat user saat menarik line; berbeda = sudah dipindah user lain
        $d = $request->validate(['induk_id' => ['present', 'nullable', 'integer', Rule::exists('nms_titik', 'id')], 'dari' => ['nullable', 'integer'],
            'lewat_id' => ['nullable', 'integer', Rule::exists('nms_titik', 'id')]]); // tidak dikirim = line langsung
        if ($request->has('dari') && (int) $d['dari'] !== (int) $titik->induk_id) {
            return $this->gagal($request, "Line {$titik->namaLengkap()} baru saja diubah user lain. Peta sudah diperbarui, silakan cek lagi.", 409);
        }
        if ($err = $this->periksa(['jenis' => $titik->jenis, 'nama' => $titik->nama, 'induk_id' => $d['induk_id'], 'lewat_id' => $d['lewat_id'] ?? null], $titik)) {
            return $this->gagal($request, $err);
        }
        $sebelum = $titik->only(['induk_id', 'lewat_id']);
        $titik->update(['induk_id' => $d['induk_id'], 'lewat_id' => self::lewat($titik->jenis, $d['induk_id'], $d['lewat_id'] ?? null)]);
        $induk = $titik->induk()->first();
        $lewat = $titik->lewat_id ? Titik::find($titik->lewat_id) : null;
        $pesan = $induk ? "{$titik->namaLengkap()} terhubung ke {$induk->namaLengkap()}" . ($lewat ? ", kabelnya lewat box {$lewat->namaLengkap()}." : '.') : "{$titik->namaLengkap()} dilepas dari induknya.";
        Audit::catat('nms.titik.induk', $titik, null, $pesan, $sebelum, $titik->only(['induk_id', 'lewat_id']));

        return response()->json(['pesan' => $pesan, 'rev' => $titik->fresh()->rev()]);
    }

    /** Warna line ke titik ini di peta (null = warna bawaan). */
    public function warna(Request $request, Titik $titik)
    {
        abort_unless(Pengumpul::aktif() && Titik::aktif(), 404);
        // dari = warna yang dilihat user; berbeda = sudah diganti user lain
        $d = $request->validate(['warna' => ['present', 'nullable', 'regex:/^#[0-9a-f]{6}$/i'], 'dari' => ['nullable', 'string', 'max:7']], ['warna.regex' => 'Warna tidak dikenali.']);
        $baru = $d['warna'] ? strtolower($d['warna']) : null;
        if ($request->has('dari') && ($d['dari'] ? strtolower($d['dari']) : null) !== $titik->warna) {
            return $this->gagal($request, "Warna line {$titik->namaLengkap()} baru saja diubah user lain. Peta sudah diperbarui, silakan cek lagi.", 409);
        }
        $sebelum = $titik->only(['warna']);
        $titik->update(['warna' => $baru]);
        $pesan = $baru ? "Warna line {$titik->namaLengkap()} disimpan." : "Line {$titik->namaLengkap()} memakai warna bawaan.";
        Audit::catat('nms.titik.warna', $titik, null, $pesan, $sebelum, $titik->only(['warna']));

        return response()->json(['pesan' => $pesan]);
    }

    /** Simpan warna sebagai patokan bersama; warna yang sudah ada = ganti namanya. */
    public function simpanPatokan(Request $request)
    {
        abort_unless(Pengumpul::aktif() && Titik::aktif(), 404);
        $d = $request->validate(['warna' => ['required', 'regex:/^#[0-9a-f]{6}$/i'], 'nama' => ['required', 'string', 'max:40']],
            ['warna.regex' => 'Warna tidak dikenali.', 'nama.required' => 'Isi nama warnanya dulu, mis. Core 1.', 'nama.max' => 'Nama warna maksimal 40 huruf.']);
        $warna = strtolower($d['warna']);
        $nama = trim($d['nama']);
        $daftar = collect(Titik::patokanWarna());
        if ($daftar->contains(fn ($p) => $p['warna'] !== $warna && mb_strtolower($p['nama']) === mb_strtolower($nama))) {
            return $this->gagal($request, "Nama {$nama} sudah dipakai warna patokan lain.");
        }
        $ada = $daftar->search(fn ($p) => $p['warna'] === $warna);
        if ($ada === false && $daftar->count() >= Titik::PATOKAN_MAKS) {
            return $this->gagal($request, 'Warna patokan sudah ' . Titik::PATOKAN_MAKS . '. Hapus dulu yang tidak dipakai.');
        }
        $this->tulisPatokan($daftar->put($ada === false ? $daftar->count() : $ada, ['warna' => $warna, 'nama' => $nama]), "Warna patokan {$nama} ({$warna}) disimpan.");

        return response()->json(['pesan' => "Warna patokan {$nama} disimpan."]);
    }

    /** Hanya menghapus dari daftar patokan; line yang sudah memakai warnanya tidak berubah. */
    public function hapusPatokan(Request $request)
    {
        abort_unless(Pengumpul::aktif() && Titik::aktif(), 404);
        $d = $request->validate(['warna' => ['required', 'string', 'max:7']]);
        [$hapus, $sisa] = collect(Titik::patokanWarna())->partition(fn ($p) => $p['warna'] === strtolower($d['warna']));
        $nama = $hapus->first()['nama'] ?? null;
        if ($nama !== null) {
            $this->tulisPatokan($sisa, "Warna patokan {$nama} dihapus.");
        }

        return response()->json(['pesan' => $nama === null ? 'Warna patokan itu sudah dihapus.' : "Warna patokan {$nama} dihapus. Line yang memakainya tidak berubah."]);
    }

    private function tulisPatokan($daftar, string $ringkasan): void
    {
        $sebelum = Titik::patokanWarna();
        $baru = $daftar->values()->all();
        Pengaturan::updateOrCreate(['kunci' => Titik::PATOKAN_WARNA], ['nilai' => json_encode($baru, JSON_UNESCAPED_UNICODE), 'diubah_oleh' => session('user_id')]);
        Audit::catat('nms.titik.patokan-warna', 'Pengaturan', null, $ringkasan, ['patokan' => $sebelum], ['patokan' => $baru]);
    }

    /** rev = sidik isi saat form dibuka. Berbeda dengan sekarang: tolak supaya isian user lain tidak tertimpa diam-diam. */
    private function sudahDiubah(Request $request, Titik $titik)
    {
        return $request->filled('rev') && $request->input('rev') !== $titik->rev()
            ? $this->gagal($request, "{$titik->namaLengkap()} baru saja diubah user lain. Cek data terbaru sebelum menyimpan lagi.", 409)
            : null;
    }

    /** dari = ODP asal yang dilihat user (null = belum dipasang). @return list<string> username yang ODP-nya sudah berbeda */
    private function pindahDuluan(Request $request, $user): array
    {
        if (! $request->has('dari')) {
            return [];
        }
        $kini = TitikPelanggan::whereIn('username', $user)->pluck('titik_id', 'username');

        return $user->filter(fn ($u) => (int) ($kini[$u] ?? 0) !== (int) $request->input('dari'))->values()->all();
    }

    /** Aturan tidak terpenuhi: form biasa kembali dengan pesan, peta (JSON) dapat 422. */
    private function gagal(Request $request, string $pesan, int $status = 422)
    {
        return $request->expectsJson() ? response()->json(['message' => $pesan], $status) : back()->withInput()->with('error', $pesan);
    }

    public function hapus(Request $request, Titik $titik)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        if ($r = $this->sudahDiubah($request, $titik)) {
            return $r;
        }
        if ($titik->anak()->exists() || $titik->pelanggan()->exists()) {
            return $this->gagal($request, "{$titik->namaLengkap()} masih punya titik di bawahnya atau pelanggan. Pindahkan dulu.");
        }
        $nama = $titik->namaLengkap();
        $titik->delete();
        // kabel yang tadinya lewat box ini tetap lewat box sebelumnya; tidak ada box sebelumnya = langsung
        $sebelum = Titik::whereIn('jenis', Titik::LEWAT)->find($titik->lewat_id ?: $titik->induk_id);
        Titik::where('lewat_id', $titik->id)->get()->each(fn ($t) => $t->update([
            'lewat_id' => $sebelum && ! in_array($sebelum->id, [$t->id, (int) $t->induk_id], true) ? $sebelum->id : null]));
        Audit::catat('nms.titik.hapus', 'Titik', $titik->id, "Hapus titik {$nama}");

        return $request->expectsJson() ? response()->json(['pesan' => "{$nama} dihapus."]) : back()->with('success', "{$nama} dihapus.");
    }

    public function pasang(Request $request)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $d = $request->validate([
            'username' => ['required', 'array', 'min:1', 'max:1000'],
            'username.*' => ['required', 'string', 'max:64'],
            'dari' => ['nullable', 'integer'],
            'titik_id' => ['required', 'integer', Rule::exists('nms_titik', 'id')->where('jenis', 'odp')],
        ], ['titik_id.exists' => 'Pilih ODP tujuan.', 'username.required' => 'Centang minimal satu pelanggan.']);
        $odp = Titik::findOrFail($d['titik_id']);
        $user = collect($d['username'])->map(fn ($u) => mb_strtolower(trim($u)))->filter()->unique()->values();
        if ($beda = $this->pindahDuluan($request, $user)) {
            return $this->gagal($request, 'ODP pelanggan ' . implode(', ', array_slice($beda, 0, 5)) . ' baru saja diubah user lain. Silakan cek lagi.', 409);
        }
        foreach ($user as $u) {
            TitikPelanggan::updateOrCreate(['username' => $u], ['titik_id' => $odp->id]);
        }
        Audit::catat('nms.titik.pasang', $odp, null, "Pasang {$user->count()} pelanggan ke {$odp->namaLengkap()}: " . mb_substr($user->implode(', '), 0, 400));
        $isi = $odp->pelanggan()->count();
        $pesan = "{$user->count()} pelanggan dipasang ke {$odp->namaLengkap()}.";
        $lebih = $odp->kapasitas && $isi > $odp->kapasitas;
        if ($lebih) {
            $pesan .= " Perhatian: ODP berisi {$isi} pelanggan, melebihi kapasitas {$odp->kapasitas} port.";
        }

        return $request->expectsJson() ? response()->json(['pesan' => $pesan, 'lebih' => (bool) $lebih]) : back()->with('success', $pesan);
    }

    public function lepas(Request $request)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $d = $request->validate([
            'username' => ['required', 'array', 'min:1', 'max:1000'],
            'username.*' => ['required', 'string', 'max:64'],
            'dari' => ['nullable', 'integer'],
        ], ['username.required' => 'Centang minimal satu pelanggan.']);
        $user = collect($d['username'])->map(fn ($u) => mb_strtolower(trim($u)))->unique();
        if ($beda = $this->pindahDuluan($request, $user)) {
            return $this->gagal($request, 'ODP pelanggan ' . implode(', ', array_slice($beda, 0, 5)) . ' baru saja diubah user lain. Silakan cek lagi.', 409);
        }
        $n = TitikPelanggan::whereIn('username', $user)->delete();
        Audit::catat('nms.titik.lepas', 'TitikPelanggan', null, "Lepas {$n} pelanggan dari ODP: " . mb_substr($user->implode(', '), 0, 400));

        $pesan = "{$n} pelanggan dilepas dari ODP.";

        return $request->expectsJson() ? response()->json(['pesan' => $pesan]) : back()->with('success', $pesan);
    }

    public function posisi(Request $request)
    {
        if (! Titik::aktif()) {
            abort(404);
        }
        $d = $request->validate([
            'posisi' => ['required', 'array', 'max:2000'],
            // x & y null = kembali ke tata letak otomatis (Rapikan)
            'posisi.*.x' => ['present', 'nullable', 'numeric', 'between:-100000,100000', 'required_with:posisi.*.y'],
            'posisi.*.y' => ['present', 'nullable', 'numeric', 'between:-100000,100000', 'required_with:posisi.*.x'],
            'dari' => ['nullable', 'array', 'max:2000'],
            'dari.*.x' => ['nullable', 'numeric'],
            'dari.*.y' => ['nullable', 'numeric'],
        ]);
        // dari = posisi yang diharapkan (dipakai Urungkan): bila sudah digeser user lain, tidak ada yang diubah
        $bulat = fn ($v) => $v === null ? null : round((float) $v, 1);
        $kini = $request->has('dari') ? Titik::whereIn('id', array_keys($d['posisi']))->get(['id', 'nama', 'jenis', 'x', 'y'])->keyBy('id') : collect();
        foreach ($d['dari'] ?? [] as $id => $p) {
            if (($t = $kini->get((int) $id)) && [$bulat($t->x), $bulat($t->y)] !== [$bulat($p['x'] ?? null), $bulat($p['y'] ?? null)]) {
                return $this->gagal($request, "{$t->namaLengkap()} sudah digeser user lain, jadi tidak bisa diurungkan.", 409);
            }
        }
        $n = 0;
        foreach ($d['posisi'] as $id => $p) {
            $n += Titik::whereKey((int) $id)->update(['x' => $bulat($p['x']), 'y' => $bulat($p['y'])]);
        }

        return response()->json(['disimpan' => $n]);
    }
}

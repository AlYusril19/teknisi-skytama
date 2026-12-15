<?php

namespace App\Http\Controllers;

use App\Models\AbsenArea;
use App\Models\AbsenCatatan;
use App\Models\AbsenIzin;
use App\Models\AbsenSapaan;
use App\Models\AbsenWajah as WajahModel;
use App\Models\Absensi as AbsensiModel;
use App\Models\User;
use App\Services\AbsenWajah;
use App\Services\Absensi;
use App\Services\CatatanAbsen;
use App\Services\IzinAbsen;
use App\Services\PushWeb;
use App\Services\SapaanAbsen;
use App\Services\Audit;
use App\Services\DivisiMagang;
use App\Services\DisiplinWorkOrder;
use App\Services\HakAkses;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Absensi (panel admin), tiga lingkup dengan controller & tampilan yang sama:
 * - absensi.*               : staf Skytama (tanpa anggota magang), izin absen.setujui / absen.kelola;
 * - magang-absensi.*        : anak magang, dikelola admin magang (izin magang.divisi + disetujui);
 * - pantau-absensi-magang.* : admin Skytama memantau absensi magang, hanya baca (izin absen.pantau_magang).
 * docs/RANCANGAN-ABSENSI.md tahap A1.
 */
class AbsensiController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Absensi::siap(), 404);
        $lingkup = $this->lingkup($request);
        $rp = $this->rp($request);
        $tab = in_array($request->query('tab'), ['hari', 'bulan', 'menunggu', 'izin', 'catatan', 'wajah', 'area', 'sapaan', 'pengaturan'], true) ? $request->query('tab') : 'hari';
        $tanggal = $this->tanggal($request->query('tanggal'));
        $b = (string) $request->query('bulan');
        $bulan = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $b) ? Carbon::createFromFormat('Y-m-d', $b . '-01')->startOfDay() : now()->startOfMonth();
        $pengguna = Absensi::wajibDalam($lingkup);
        $idLingkup = $this->idLingkup($lingkup);

        return view('admin.absensi.index', [
            'rp' => $rp,
            'lingkup' => $lingkup,
            'bacaSaja' => $this->bacaSaja($request),
            'bolehPutus' => $this->bolehPutus($request),
            'bolehArea' => $this->bolehArea($request),
            'bolehAtur' => $lingkup === 'skytama' && HakAkses::punya('absen.kelola'),
            'tab' => $tab,
            'tanggal' => $tanggal,
            'bulan' => $bulan,
            'pengguna' => $pengguna,
            'rekap' => $tab === 'hari' ? Absensi::rekapHari($pengguna, $tanggal) : [],
            'rekapBulan' => $tab === 'bulan' ? Absensi::rekapBulan($pengguna, $bulan) : [],
            'menunggu' => AbsensiModel::whereIn('user_id', $idLingkup)
                ->where(fn ($q) => $q->where('masuk_sah', 'menunggu')->orWhere('pulang_sah', 'menunggu'))
                ->orderBy('tanggal')->limit(200)->get(),
            'area' => AbsenArea::orderByRaw('divisi is null desc')->orderBy('divisi')->orderBy('nama')->get(),
            'nama' => User::pluck('name', 'id'),
            'pengaturan' => Absensi::semua(),
            'aktif' => Absensi::aktif(),
            'wajahSiap' => AbsenWajah::siap(),
            'wajahAktif' => AbsenWajah::aktif(),
            'wajahMenunggu' => $this->wajahLingkup($lingkup, ['menunggu']),
            'wajahTerdaftar' => $tab === 'wajah' ? $this->wajahLingkup($lingkup, ['disetujui']) : collect(),
            'izinSiap' => IzinAbsen::siap(),
            'catatanSiap' => CatatanAbsen::siap(),
            'izinMenunggu' => IzinAbsen::siap() ? $this->saring(AbsenIzin::where('status', 'menunggu')->orderBy('tanggal')->limit(300)->get(), $lingkup) : collect(),
            'izinTerbaru' => $tab === 'izin' && IzinAbsen::siap() ? $this->saring(AbsenIzin::where('status', '!=', 'menunggu')->orderByDesc('updated_at')->limit(100)->get(), $lingkup) : collect(),
            'catatanDiajukan' => CatatanAbsen::siap() ? $this->saring(AbsenCatatan::where('status', 'diajukan')->orderBy('tanggal')->limit(300)->get(), $lingkup) : collect(),
            'catatanBulan' => $tab === 'catatan' && CatatanAbsen::siap() ? $this->saring(AbsenCatatan::whereBetween('tanggal', [$bulan->toDateString(), $bulan->copy()->endOfMonth()->toDateString()])->orderByDesc('tanggal')->limit(500)->get(), $lingkup) : collect(),
            'bolehUrgensi' => $this->bolehUrgensi($request),
            'sapaanSiap' => SapaanAbsen::siap(),
            'sapaan' => $tab === 'sapaan' && SapaanAbsen::siap() ? AbsenSapaan::orderBy('jenis')->orderBy('id')->get()->groupBy('jenis') : collect(),
            'pushSiap' => PushWeb::siap(),
            'cronMati' => $this->cronMati(),
        ]);
    }

    public function putuskan(Request $request, AbsensiModel $absensi, string $jenis)
    {
        abort_unless($this->bolehPutus($request) && DivisiMagang::dalamLingkup($absensi->user_id, $this->lingkup($request)), 404);
        $data = $request->validate([
            'keputusan' => 'required|in:disetujui,ditolak',
            'catatan' => 'nullable|string|max:255|required_if:keputusan,ditolak',
        ], ['catatan.required_if' => 'Tulis alasan penolakan.']);
        if ($absensi->{$jenis . '_sah'} !== 'menunggu') {
            return back()->with('error', 'Absen ' . $jenis . ' ini sudah diputuskan.');
        }
        try {
            Absensi::putuskan($absensi, $jenis, $data['keputusan'], $data['catatan'] ?? null, (int) session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Absen ' . $jenis . ' ' . (User::where('id', $absensi->user_id)->value('name') ?? '') . ' ' . strtolower(AbsensiModel::SAH[$data['keputusan']]) . '.');
    }

    public function putuskanWajah(Request $request, WajahModel $wajah)
    {
        abort_unless($this->bolehPutus($request) && DivisiMagang::dalamLingkup($wajah->user_id, $this->lingkup($request)), 404);
        $data = $request->validate([
            'keputusan' => 'required|in:disetujui,ditolak',
            'catatan' => 'nullable|string|max:255|required_if:keputusan,ditolak',
        ], ['catatan.required_if' => 'Tulis alasan penolakan.']);
        try {
            AbsenWajah::putuskan($wajah, $data['keputusan'], $data['catatan'] ?? null, (int) session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pendaftaran wajah ' . (User::where('id', $wajah->user_id)->value('name') ?? '') . ' ' . ($data['keputusan'] === 'disetujui' ? 'disetujui' : 'ditolak') . '.');
    }

    public function hapusWajah(Request $request, WajahModel $wajah)
    {
        abort_unless($this->bolehPutus($request) && DivisiMagang::dalamLingkup($wajah->user_id, $this->lingkup($request)) && $wajah->status === 'disetujui', 404);
        AbsenWajah::hapus($wajah, (int) session('user_id'));

        return back()->with('success', 'Data wajah ' . (User::where('id', $wajah->user_id)->value('name') ?? '') . ' dihapus. Staf perlu mendaftar ulang.');
    }

    public function putuskanIzin(Request $request, AbsenIzin $izin)
    {
        abort_unless($this->bolehPutus($request) && DivisiMagang::dalamLingkup($izin->user_id, $this->lingkup($request)), 404);
        $data = $request->validate([
            'keputusan' => 'required|in:tanpa,ringan,ditolak',
            'catatan' => 'nullable|string|max:255|required_if:keputusan,ditolak',
        ], ['catatan.required_if' => 'Tulis alasan penolakan.']);
        try {
            IzinAbsen::putuskan($izin, $data['keputusan'] === 'ditolak' ? 'ditolak' : 'disetujui', $data['keputusan'] === 'ditolak' ? null : $data['keputusan'], $data['catatan'] ?? null, (int) session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Izin ' . (User::where('id', $izin->user_id)->value('name') ?? '') . ' ' . ($data['keputusan'] === 'ditolak' ? 'ditolak' : 'disetujui') . '.');
    }

    /** Izin lewat telepon: dicatat admin atas nama staf, langsung disetujui. */
    public function izinTelepon(Request $request)
    {
        abort_unless($this->bolehPutus($request) && IzinAbsen::siap(), 404);
        $data = $request->validate([
            'user_id' => 'required|integer',
            'tanggal' => 'required|date_format:Y-m-d',
            'jenis' => 'required|in:telat,setengah_hari',
            'potongan' => 'required|in:tanpa,ringan',
            'alasan' => 'required|string|max:500',
        ]);
        abort_unless(DivisiMagang::dalamLingkup((int) $data['user_id'], $this->lingkup($request)), 404);
        try {
            IzinAbsen::catatTelepon((int) session('user_id'), (int) $data['user_id'], Carbon::createFromFormat('Y-m-d', $data['tanggal'])->startOfDay(), $data['jenis'], $data['alasan'], $data['potongan']);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route($this->rp($request) . '.index', ['tab' => 'izin'])->with('success', 'Izin lewat telepon dicatat.');
    }

    public function putuskanCatatan(Request $request, AbsenCatatan $catatan)
    {
        abort_unless($this->bolehPutus($request) && DivisiMagang::dalamLingkup($catatan->user_id, $this->lingkup($request)), 404);
        $data = $request->validate([
            'keputusan' => 'required|in:dikecualikan,aktif',
            'catatan' => 'nullable|string|max:255|required_if:keputusan,aktif',
        ], ['catatan.required_if' => 'Tulis alasan bila catatan tetap berlaku.']);
        try {
            CatatanAbsen::putuskan($catatan, $data['keputusan'], $data['catatan'] ?? null, (int) session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Catatan ' . ($data['keputusan'] === 'dikecualikan' ? 'dikecualikan' : 'tetap berlaku') . '.');
    }

    /** Tandai / hapus urgensi (diminta datang lebih awal), boleh setelah kejadian. */
    public function urgensi(Request $request, AbsensiModel $absensi)
    {
        abort_unless($this->bolehUrgensi($request) && DivisiMagang::dalamLingkup($absensi->user_id, $this->lingkup($request)), 404);
        $data = $request->validate(['nyala' => 'required|boolean', 'catatan' => 'nullable|string|max:255']);
        try {
            CatatanAbsen::urgensi($absensi, $request->boolean('nyala'), $data['catatan'] ?? null, (int) session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $request->boolean('nyala') ? 'Absen ditandai urgensi.' : 'Tanda urgensi dihapus.');
    }

    public function simpanArea(Request $request)
    {
        abort_unless($this->bolehArea($request), 404);
        $data = $this->validasiArea($request);
        $area = AbsenArea::create($data + ['divisi' => $this->lingkup($request) === 'magang' ? 'magang' : null, 'diubah_oleh' => session('user_id')]);
        Audit::catat('absensi.area', $area, null, 'Area kerja absensi ditambah: ' . $area->nama . ' (' . $area->radius_m . ' m)');

        return redirect()->route($this->rp($request) . '.index', ['tab' => 'area'])->with('success', 'Area ' . $area->nama . ' ditambahkan.');
    }

    public function ubahArea(Request $request, AbsenArea $area)
    {
        abort_unless($this->bolehArea($request) && $this->areaMilik($request, $area), 404);
        $lama = $area->only(['nama', 'lat', 'lng', 'radius_m', 'aktif']);
        $area->fill($this->validasiArea($request) + ['diubah_oleh' => session('user_id')])->save();
        Audit::catat('absensi.area', $area, null, 'Area kerja absensi diubah: ' . $area->nama, $lama, $area->only(array_keys($lama)));

        return redirect()->route($this->rp($request) . '.index', ['tab' => 'area'])->with('success', 'Area ' . $area->nama . ' disimpan.');
    }

    public function hapusArea(Request $request, AbsenArea $area)
    {
        abort_unless($this->bolehArea($request) && $this->areaMilik($request, $area), 404);
        $area->delete();
        Audit::catat('absensi.area', $area, null, 'Area kerja absensi dihapus: ' . $area->nama, $area->only(['nama', 'lat', 'lng', 'radius_m']), null);

        return redirect()->route($this->rp($request) . '.index', ['tab' => 'area'])->with('success', 'Area ' . $area->nama . ' dihapus. Catatan absen lama tetap tersimpan.');
    }

    public function simpanPengaturan(Request $request)
    {
        $data = $request->validate([
            'absen_aktif' => 'nullable|boolean',
            'absen_toleransi_menit' => 'required|integer|min:0|max:240',
            'absen_awal_min' => 'required|integer|min:1|max:240',
            'absen_buka_menit' => 'required|integer|min:15|max:720',
            'absen_batas_pulang_jam' => 'required|integer|min:1|max:24',
            'absen_akurasi_maks_m' => 'required|integer|min:10|max:5000',
            'absen_tanpa_jadwal' => 'nullable|boolean',
            'absen_wajah_aktif' => 'nullable|boolean',
            'absen_wajah_ambang' => 'nullable|numeric|min:0.3|max:0.8',
            'absen_wajah_berlaku_hari' => 'nullable|integer|min:7|max:730',
            'absen_wajah_ingat_hari' => 'nullable|integer|min:1|max:60',
            'absen_foto_simpan_hari' => 'nullable|integer|min:7|max:3650',
            'absen_maks_izin_telat' => 'nullable|integer|min:0|max:31',
            'absen_ingat_menit' => 'nullable|integer|min:0|max:240',
            'absen_tegur_aktif' => 'nullable|boolean',
            'absen_arahkan' => 'nullable|boolean',
            'absen_sapaan_pagi_menit' => 'nullable|integer|min:5|max:720',
        ]);
        foreach (['absen_wajah_ambang', 'absen_wajah_berlaku_hari', 'absen_wajah_ingat_hari', 'absen_foto_simpan_hari', 'absen_maks_izin_telat', 'absen_ingat_menit', 'absen_sapaan_pagi_menit'] as $kunci) {
            $data[$kunci] ??= Absensi::get($kunci); // form lama tanpa isian wajah: pertahankan nilai sekarang
        }
        $data['absen_aktif'] = $request->boolean('absen_aktif') ? '1' : '0';
        $data['absen_tanpa_jadwal'] = $request->boolean('absen_tanpa_jadwal') ? '1' : '0';
        $data['absen_tegur_aktif'] = $request->has('absen_tegur_aktif') ? ($request->boolean('absen_tegur_aktif') ? '1' : '0') : Absensi::get('absen_tegur_aktif');
        $data['absen_arahkan'] = $request->has('absen_arahkan') ? ($request->boolean('absen_arahkan') ? '1' : '0') : Absensi::get('absen_arahkan');
        $data['absen_wajah_aktif'] = $request->boolean('absen_wajah_aktif') && AbsenWajah::siap() ? '1' : '0';
        $data['absen_wajah_ambang'] = number_format((float) $data['absen_wajah_ambang'], 2, '.', '');
        if ($data['absen_aktif'] === '1' && AbsenArea::where('aktif', true)->doesntExist()) {
            return back()->withInput()->with('error', 'Tambahkan minimal satu area kerja sebelum menyalakan absensi.');
        }
        $lama = Absensi::semua();
        Absensi::simpan(array_map('strval', $data), session('user_id'));
        Audit::catat('absensi.pengaturan', 'Pengaturan', null, 'Pengaturan absensi diubah' . ($lama['absen_aktif'] !== $data['absen_aktif'] ? ' (absensi ' . ($data['absen_aktif'] === '1' ? 'DINYALAKAN' : 'dimatikan') . ')' : ''),
            array_intersect_key($lama, $data), $data);

        return redirect()->route('absensi.index', ['tab' => 'pengaturan'])->with('success', 'Pengaturan absensi disimpan.');
    }

    /** Bank sapaan: tambah kalimat, atau (tanpa teks) simpan saklar per jenis. */
    public function simpanSapaan(Request $request)
    {
        abort_unless(SapaanAbsen::siap(), 404);
        if ($request->has('saklar')) {
            $data = [];
            foreach (array_keys(AbsenSapaan::JENIS) as $jenis) {
                $data['absen_sapaan_' . $jenis] = in_array($jenis, (array) $request->input('nyala', []), true) ? '1' : '0';
            }
            $lama = Absensi::semua();
            Absensi::simpan($data, session('user_id'));
            Audit::catat('absensi.sapaan', 'Pengaturan', null, 'Saklar sapaan absensi diubah', array_intersect_key($lama, $data), $data);

            return redirect()->route('absensi.index', ['tab' => 'sapaan'])->with('success', 'Saklar sapaan disimpan.');
        }
        $d = $request->validate(['jenis' => 'required|in:' . implode(',', array_keys(AbsenSapaan::JENIS)), 'teks' => 'required|string|max:300']);
        AbsenSapaan::create($d + ['aktif' => true, 'diubah_oleh' => session('user_id')]);

        return redirect()->route('absensi.index', ['tab' => 'sapaan'])->with('success', 'Kalimat sapaan ditambahkan.');
    }

    public function ubahSapaan(Request $request, AbsenSapaan $sapaan)
    {
        $d = $request->validate(['teks' => 'required|string|max:300', 'aktif' => 'nullable|boolean']);
        $sapaan->forceFill(['teks' => $d['teks'], 'aktif' => $request->boolean('aktif'), 'diubah_oleh' => session('user_id')])->save();

        return redirect()->route('absensi.index', ['tab' => 'sapaan'])->with('success', 'Kalimat sapaan disimpan.');
    }

    public function hapusSapaan(AbsenSapaan $sapaan)
    {
        $sapaan->delete();

        return redirect()->route('absensi.index', ['tab' => 'sapaan'])->with('success', 'Kalimat sapaan dihapus.');
    }

    /** Absensi menyala tapi scheduler (cron) tidak berdetak 5 menit terakhir: pengingat tidak jalan. */
    private function cronMati(): bool
    {
        try {
            if (! Absensi::aktif() || in_array(config('cache.default'), ['array', 'null'], true)) {
                return false;
            }
            $detak = \Illuminate\Support\Facades\Cache::get(\App\Services\KondisiServer::KUNCI_DETAK);

            return ! $detak || time() - (int) $detak > 300;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Foto selfie: pemiliknya, atau admin yang berwenang atas divisi orang itu. */
    public function foto(AbsensiModel $absensi, string $jenis)
    {
        abort_unless($this->bolehLihatFoto($absensi->user_id, $absensi->divisi), 403);
        $path = $absensi->{$jenis . '_foto'};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    /** Foto cek pendaftaran wajah (ada sampai diputuskan admin). */
    public function fotoWajah(WajahModel $wajah)
    {
        abort_unless($this->bolehLihatFoto($wajah->user_id, $wajah->divisi), 403);
        abort_unless($wajah->foto && Storage::disk('local')->exists($wajah->foto), 404);

        return Storage::disk('local')->response($wajah->foto, null, ['Cache-Control' => 'private, max-age=600']);
    }

    private function bolehLihatFoto(int $pemilik, ?string $divisi): bool
    {
        $magang = $divisi === 'magang' || DivisiMagang::adalahAnggota($pemilik);

        return $pemilik === (int) session('user_id')
            || (! $magang && HakAkses::punyaSalahSatu(['absen.setujui', 'absen.kelola']))
            || ($magang && (HakAkses::punya('absen.pantau_magang') || (HakAkses::punya(DivisiMagang::IZIN_KELOLA) && DivisiMagang::bolehKelola())));
    }

    private function bolehUrgensi(Request $request): bool
    {
        if ($this->bacaSaja($request)) {
            return false;
        }

        return $this->lingkup($request) === 'magang' ? DivisiMagang::bolehKelola() : HakAkses::punya('absen.urgensi');
    }

    /** Saring koleksi ber-user_id ke lingkup halaman (skytama / magang). */
    private function saring($baris, string $lingkup)
    {
        $ids = $baris->pluck('user_id')->map(fn ($x) => (int) $x)->unique()->values()->all();
        $ids = DivisiMagang::siap() ? DivisiMagang::saring($ids, $lingkup) : ($lingkup === 'magang' ? [] : $ids);

        return $baris->filter(fn ($x) => in_array((int) $x->user_id, $ids, true))->values();
    }

    private function wajahLingkup(string $lingkup, array $status)
    {
        if (! AbsenWajah::siap()) {
            return collect();
        }
        $semua = WajahModel::whereIn('status', $status)->orderBy('created_at')->limit(500)->get();
        $ids = $semua->pluck('user_id')->map(fn ($x) => (int) $x)->unique()->values()->all();
        $ids = DivisiMagang::siap() ? DivisiMagang::saring($ids, $lingkup) : ($lingkup === 'magang' ? [] : $ids);

        return $semua->filter(fn ($w) => in_array((int) $w->user_id, $ids, true))->values();
    }

    // ------------------------------------------------------------------

    private function validasiArea(Request $request): array
    {
        $data = $request->validate([
            'nama' => 'required|string|max:100',
            'titik' => 'required|string|max:500',
            'radius_m' => 'required|integer|min:10|max:5000',
            'aktif' => 'nullable|boolean',
        ], [], ['titik' => 'titik lokasi', 'radius_m' => 'radius']);
        $titik = DisiplinWorkOrder::bacaTitik($data['titik']);
        if (! $titik) {
            throw \Illuminate\Validation\ValidationException::withMessages(['titik' => 'Titik lokasi tidak terbaca. Isi "lat,lng" (mis. -7.2575,112.7521) atau tempel tautan Google Maps.']);
        }

        return ['nama' => $data['nama'], 'lat' => $titik[0], 'lng' => $titik[1], 'radius_m' => (int) $data['radius_m'], 'aktif' => $request->boolean('aktif', true)];
    }

    private function areaMilik(Request $request, AbsenArea $area): bool
    {
        return $this->lingkup($request) === 'magang' ? $area->divisi === 'magang' : $area->divisi !== 'magang';
    }

    private function lingkup(Request $request): string
    {
        return $request->routeIs('magang-absensi.*', 'pantau-absensi-magang.*') ? 'magang' : 'skytama';
    }

    private function rp(Request $request): string
    {
        if ($request->routeIs('pantau-absensi-magang.*')) {
            return 'pantau-absensi-magang';
        }

        return $this->lingkup($request) === 'magang' ? 'magang-absensi' : 'absensi';
    }

    private function bacaSaja(Request $request): bool
    {
        return $request->routeIs('pantau-absensi-magang.*');
    }

    private function bolehPutus(Request $request): bool
    {
        if ($this->bacaSaja($request)) {
            return false;
        }

        return $this->lingkup($request) === 'magang' ? DivisiMagang::bolehKelola() : HakAkses::punya('absen.setujui');
    }

    private function bolehArea(Request $request): bool
    {
        if ($this->bacaSaja($request)) {
            return false;
        }

        return $this->lingkup($request) === 'magang' ? DivisiMagang::bolehKelola() : HakAkses::punya('absen.kelola');
    }

    private function idLingkup(string $lingkup): array
    {
        $ids = AbsensiModel::distinct()->pluck('user_id')->map(fn ($x) => (int) $x)->all();

        return DivisiMagang::siap() ? DivisiMagang::saring($ids, $lingkup) : ($lingkup === 'magang' ? [] : $ids);
    }

    private function tanggal(?string $s): Carbon
    {
        try {
            return $s && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? Carbon::createFromFormat('Y-m-d', $s)->startOfDay() : today();
        } catch (\Throwable $e) {
            return today();
        }
    }
}

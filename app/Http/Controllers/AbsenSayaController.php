<?php

namespace App\Http\Controllers;

use App\Models\AbsenCatatan;
use App\Models\AbsenIzin;
use App\Models\Absensi as AbsensiModel;
use App\Services\AbsenWajah;
use App\Services\ArahAbsen;
use App\Services\HakAkses;
use App\Services\Absensi;
use App\Services\CatatanAbsen;
use App\Services\IzinAbsen;
use App\Services\PushWeb;
use App\Services\SapaanAbsen;
use App\Services\DivisiMagang;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Absen Saya (portal teknisi & admin): absen masuk / pulang dengan selfie + lokasi, riwayat sebulan.
 * Hanya tersedia bila saklar absensi aktif. docs/RANCANGAN-ABSENSI.md tahap A1.
 */
class AbsenSayaController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Absensi::aktif(), 404);
        $uid = (int) session('user_id');
        $admin = $request->routeIs('absen-saya-admin.*');
        $bulan = now()->startOfMonth();
        $riwayat = AbsensiModel::where('user_id', $uid)->where('tanggal', '>=', now()->subDays(31)->toDateString())->orderByDesc('tanggal')->get();
        $wajib = Absensi::wajib($uid);
        $divisi = Absensi::divisi($uid);
        $keadaan = $wajib ? Absensi::keadaan($uid) : null;
        // ?ulang=masuk|pulang: staf mengulang absen yang masih menunggu persetujuan (mis. wajah tidak cocok)
        $sedangUlang = $keadaan && $keadaan['ulang'] && $request->query('ulang') === $keadaan['ulang'];
        if ($sedangUlang) {
            $keadaan['aksi'] = $keadaan['ulang'];
        }

        return view('teknisi.absen_saya', [
            'admin' => $admin,
            'r' => $admin ? 'absen-saya-admin' : 'absen-saya',
            'wajib' => $wajib,
            'keadaan' => $keadaan,
            'sedangUlang' => $sedangUlang,
            'riwayat' => $riwayat,
            'ringkas' => $wajib ? (Absensi::rekapBulan(collect([(object) ['id' => $uid]]), $bulan)[$uid] ?? null) : null,
            'bulan' => $bulan,
            'area' => Absensi::areaUntuk($divisi),
            'toleransi' => Absensi::angka('absen_toleransi_menit'),
            'magang' => $divisi === 'magang' && DivisiMagang::siap(),
            'wajahAktif' => AbsenWajah::aktif(),
            'wajah' => AbsenWajah::aktif() ? AbsenWajah::statusPengguna($uid) : null,
            'izinSiap' => IzinAbsen::siap(),
            'pilihanIzin' => $wajib && IzinAbsen::siap() ? IzinAbsen::pilihanTanggal($uid) : [],
            'izinSaya' => IzinAbsen::siap() ? AbsenIzin::where('user_id', $uid)->where('tanggal', '>=', now()->subDays(31)->toDateString())->orderByDesc('tanggal')->orderByDesc('id')->limit(20)->get() : collect(),
            'sisaIzinTelat' => IzinAbsen::siap() ? max(0, Absensi::angka('absen_maks_izin_telat') - IzinAbsen::jumlahBulan($uid, now())) : 0,
            'catatanSaya' => CatatanAbsen::siap() ? AbsenCatatan::where('user_id', $uid)->where('tanggal', '>=', now()->subDays(45)->toDateString())->orderByDesc('tanggal')->get() : collect(),
            'sapaan' => SapaanAbsen::untuk($uid),
            'pushSiap' => PushWeb::siap(),
            'pushKunci' => PushWeb::kunciPublik(),
            'arahAbsen' => $wajib ? rescue(fn () => ArahAbsen::perlu($uid), null, false) : null,
            'tujuanAbsen' => session(ArahAbsen::SESI_TUJUAN),
        ]);
    }

    /** "Lewati dulu": jangan arahkan ke Absen Saya lagi untuk shift ini, lalu buka halaman yang tadi dituju. */
    public function lewati(Request $request)
    {
        $uid = (int) session('user_id');
        session([ArahAbsen::SESI_LEWATI => rescue(fn () => ArahAbsen::tanggal($uid), null, false) ?? today()->toDateString()]);
        $tujuan = session()->pull(ArahAbsen::SESI_TUJUAN);

        return redirect($tujuan ?: (HakAkses::halamanAwal(session('user_role')) ?: '/'));
    }

    /** Simpan langganan notifikasi push perangkat ini (tahap A4). */
    public function langganPush(Request $request)
    {
        abort_unless(PushWeb::tabelSiap(), 404);
        $d = $request->validate([
            'endpoint' => 'required|string|max:2000|starts_with:https://',
            'keys.p256dh' => 'required|string|max:255',
            'keys.auth' => 'required|string|max:255',
        ]);
        PushWeb::simpan((int) session('user_id'), ['endpoint' => $d['endpoint'], 'p256dh' => $d['keys']['p256dh'], 'auth' => $d['keys']['auth']], $request->userAgent());

        return response()->json(['ok' => true]);
    }

    public function hentiPush(Request $request)
    {
        abort_unless(PushWeb::tabelSiap(), 404);
        $d = $request->validate(['endpoint' => 'required|string|max:2000']);
        PushWeb::hapus((int) session('user_id'), $d['endpoint']);

        return response()->json(['ok' => true]);
    }

    /** Kirim notifikasi uji ke semua perangkat milik sendiri. */
    public function ujiPush(Request $request)
    {
        abort_unless(PushWeb::siap(), 404);
        $uid = (int) session('user_id');
        $n = PushWeb::kirim([$uid], 'Uji notifikasi absensi', 'Notifikasi pengingat absen sudah aktif di perangkat ini.', IzinAbsen::urlStaf($uid));

        return response()->json(['ok' => $n > 0, 'perangkat' => $n]);
    }

    public function kirim(Request $request, string $jenis)
    {
        abort_unless(Absensi::aktif(), 404);
        $uid = (int) session('user_id');
        if (! Absensi::wajib($uid)) {
            return back()->with('error', 'Anda belum terdaftar di Jadwal Kerja. Hubungi admin.');
        }
        $data = $request->validate([
            'foto' => 'required|image|max:10240',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'akurasi' => 'nullable|numeric|min:0|max:100000',
            'cara' => 'required|in:kamera,unggah',
            'catatan' => 'nullable|string|max:255',
            'wajah' => 'nullable|string|max:20000',
            'kedip' => 'nullable|boolean',
        ], [], ['foto' => 'selfie']);
        try {
            $a = Absensi::catat($uid, $jenis, $request->file('foto'), $data);
            ArahAbsen::lupakan($uid);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($a->{$jenis . '_sah'} === 'menunggu') {
            $pesan = 'Absen ' . $jenis . ' tercatat ' . $a->{$jenis . '_at'}->format('H:i') . ', menunggu persetujuan admin (' . $a->{$jenis . '_alasan'} . ').';

            return redirect()->route($request->routeIs('absen-saya-admin.*') ? 'absen-saya-admin.index' : 'absen-saya.index')->with('warning', $pesan);
        }
        $pesan = 'Absen ' . $jenis . ' tercatat ' . $a->{$jenis . '_at'}->format('H:i');
        if ($jenis === 'masuk') {
            $pesan .= ' — ' . AbsensiModel::STATUS[$a->status] . ($a->status === 'telat' || $a->status === 'tidak_hadir' ? ' ' . $a->menit_telat . ' menit' : '') . '.';
        } else {
            $pesan .= $a->menit_pulang_cepat > 0 ? ' — ' . $a->menit_pulang_cepat . ' menit sebelum shift selesai.' : '. Terima kasih, selamat beristirahat.';
        }

        return redirect()->route($request->routeIs('absen-saya-admin.*') ? 'absen-saya-admin.index' : 'absen-saya.index')->with('success', $pesan);
    }

    /** Izin telat / setengah hari (tahap A3), diajukan sebelum shift mulai. */
    public function ajukanIzin(Request $request)
    {
        abort_unless(Absensi::aktif() && IzinAbsen::siap(), 404);
        $data = $request->validate([
            'tanggal' => 'required|date_format:Y-m-d',
            'jenis' => 'required|in:telat,setengah_hari',
            'jam_tiba' => 'nullable|date_format:H:i|required_if:jenis,telat',
            'alasan' => 'required|string|max:500',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
        ], ['jam_tiba.required_if' => 'Isi perkiraan jam tiba.']);
        try {
            $izin = IzinAbsen::ajukan((int) session('user_id'), $data);
            ArahAbsen::lupakan((int) session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', AbsenIzin::JENIS[$izin->jenis] . ' ' . $izin->tanggal->format('d-m-Y') . ' terkirim, menunggu persetujuan admin.');
    }

    public function batalIzin(AbsenIzin $izin)
    {
        abort_unless(IzinAbsen::siap(), 404);
        try {
            IzinAbsen::batal($izin, (int) session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Izin dibatalkan.');
    }

    /** Ajukan alasan atas catatan disiplin absen. */
    public function ajukanCatatan(Request $request, AbsenCatatan $catatan)
    {
        abort_unless(CatatanAbsen::siap(), 404);
        $data = $request->validate(['alasan' => 'required|string|max:1000']);
        try {
            CatatanAbsen::ajukan($catatan, (int) session('user_id'), $data['alasan']);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Alasan terkirim ke admin.');
    }

    /** Halaman pendaftaran wajah (tahap A2). */
    public function wajah(Request $request)
    {
        abort_unless(AbsenWajah::aktif(), 404);
        $uid = (int) session('user_id');
        $admin = $request->routeIs('absen-saya-admin.*');

        return view('teknisi.absen_wajah', [
            'admin' => $admin,
            'r' => $admin ? 'absen-saya-admin' : 'absen-saya',
            'wajah' => AbsenWajah::statusPengguna($uid),
            'berlakuHari' => Absensi::angka('absen_wajah_berlaku_hari'),
            'magang' => Absensi::divisi($uid) === 'magang' && DivisiMagang::siap(),
        ]);
    }

    public function daftarWajah(Request $request)
    {
        abort_unless(AbsenWajah::aktif(), 404);
        $data = $request->validate([
            'setuju' => 'accepted',
            'ciri' => 'required|string|max:60000',
            'kedip' => 'accepted',
            'foto' => 'required|image|max:10240',
        ], [
            'setuju.accepted' => 'Centang persetujuan pemakaian data wajah.',
            'kedip.accepted' => 'Cek kedip belum berhasil. Ulangi perekaman.',
        ]);
        if (! AbsenWajah::statusPengguna((int) session('user_id'))['boleh_daftar']) {
            return back()->with('error', 'Wajah Anda sudah terdaftar atau sedang menunggu persetujuan. Rekam ulang dibuka saat masa daftar ulang atau bila ditolak admin.');
        }
        $sampel = AbsenWajah::bacaCiri($data['ciri'], AbsenWajah::SAMPEL_MAKS);
        try {
            AbsenWajah::daftar((int) session('user_id'), $sampel, $request->file('foto'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route($request->routeIs('absen-saya-admin.*') ? 'absen-saya-admin.wajah' : 'absen-saya.wajah')
            ->with('success', 'Wajah terekam. Menunggu persetujuan admin; sementara itu absen tetap bisa dilakukan.');
    }
}

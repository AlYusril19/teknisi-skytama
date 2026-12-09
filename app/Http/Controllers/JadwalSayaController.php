<?php

namespace App\Http\Controllers;

use App\Models\PengajuanIzin;
use App\Models\User;
use App\Services\Audit;
use App\Services\JadwalKerja;
use App\Services\PrioritasWorkOrder;
use App\Services\RosterJadwal;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Jadwal Saya (portal teknisi & admin): kalender jadwal sendiri + tim, dan pengajuan cuti / izin / sakit.
 * Hanya untuk pengguna yang sudah terdaftar di Jadwal Kerja (punya jadwal tetap / per tanggal).
 */
class JadwalSayaController extends Controller
{
    public function index(Request $request)
    {
        $uid = (int) session('user_id');
        $admin = $request->routeIs('jadwal-saya-admin.*');
        $terdaftar = JadwalKerja::punyaJadwal($uid);
        $b = (string) $request->query('bulan');
        $bulan = preg_match('/^\d{4}-\d{2}$/', $b) ? Carbon::createFromFormat('Y-m-d', $b . '-01')->startOfDay() : now()->startOfMonth();
        // rekan sekalender: satu divisi saja (anak magang dengan sesama magang, staf Skytama dengan sesama staf)
        $magang = \App\Services\DivisiMagang::adalahAnggota($uid);
        $anggota = User::aktif()->whereIn('id', \App\Services\DivisiMagang::saring(JadwalKerja::anggota(), $magang ? 'magang' : 'skytama'))->orderBy('name')->get(['id', 'name']);

        return view('teknisi.jadwal_saya', [
            'admin' => $admin,
            'r' => $admin ? 'jadwal-saya-admin' : 'jadwal-saya',
            'uid' => $uid,
            'terdaftar' => $terdaftar,
            'bulan' => $bulan,
            'anggota' => $anggota,
            'kalender' => $terdaftar ? $this->samarkan(RosterJadwal::kalender($bulan, $anggota->pluck('id')->all()), $uid) : [],
            'pengajuan' => PengajuanIzin::where('user_id', $uid)->orderByDesc('id')->limit(30)->get(),
            'label' => $terdaftar ? JadwalKerja::label($uid) : '',
            'adminMagang' => $magang ? \App\Services\DivisiMagang::pengelolaAktif()->pluck('name')->implode(', ') : null,
            'aturanHakCuti' => \App\Models\HakCuti::adaTabel(),
            'hakCuti' => \App\Models\HakCuti::untuk($uid),
            'sisaCuti' => \App\Models\HakCuti::sisa($uid, now()->year),
        ]);
    }

    /** Status cuti / izin / sakit & catatan orang lain tidak diperlihatkan ke rekan: cukup "Tidak masuk". */
    private function samarkan(array $kal, int $uid): array
    {
        foreach ($kal as $tgl => $isi) {
            foreach ($isi as $id => $x) {
                if ($id !== $uid) {
                    $kal[$tgl][$id]['catatan'] = null;
                    if ($x['status'] !== 'kerja') {
                        $kal[$tgl][$id]['label'] = $x['sumber'] === 'hari_libur' ? 'Libur nasional' : 'Tidak masuk';
                        $kal[$tgl][$id]['status'] = 'off';
                    }
                }
            }
        }

        return $kal;
    }

    public function ajukan(Request $request)
    {
        $uid = (int) session('user_id');
        if (! JadwalKerja::punyaJadwal($uid)) {
            return back()->with('error', 'Anda belum terdaftar di Jadwal Kerja. Hubungi admin.');
        }
        // sakit boleh "bukti menyusul": diajukan dulu, surat dokter diunggah sebelum tenggat
        $menyusul = PengajuanIzin::adaKolomMenyusul() && $request->boolean('bukti_menyusul')
            && in_array($request->input('jenis'), PengajuanIzin::BOLEH_MENYUSUL, true) && ! $request->hasFile('bukti');
        $data = $request->validate([
            'jenis' => ['required', Rule::in(array_keys(PengajuanIzin::JENIS))],
            'mulai' => 'required|date|after_or_equal:' . today()->subDays(7)->toDateString(),
            'selesai' => 'required|date|after_or_equal:mulai|before_or_equal:' . today()->addYear()->toDateString(),
            'alasan' => 'required|string|max:500',
            'bukti' => [Rule::requiredIf(! $menyusul && in_array($request->input('jenis'), PengajuanIzin::WAJIB_BUKTI, true)), 'nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf'],
        ], ['bukti.required' => 'Izin dan sakit wajib melampirkan bukti (foto / PDF surat). Untuk sakit, centang "Bukti menyusul" bila surat dokter belum ada.'], ['mulai' => 'tanggal mulai', 'selesai' => 'tanggal selesai']);
        if (Carbon::parse($data['mulai'])->diffInDays(Carbon::parse($data['selesai'])) > 30) {
            return back()->withInput()->with('error', 'Satu pengajuan paling lama 31 hari.');
        }
        // cuti hanya untuk pemegang hak cuti, maksimal sisa jatah tahunan (izin & sakit tidak dibatasi)
        if ($data['jenis'] === 'cuti' && ($tolak = \App\Models\HakCuti::cekPengajuan($uid, Carbon::parse($data['mulai']), Carbon::parse($data['selesai'])))) {
            return back()->withInput()->with('error', $tolak);
        }
        $bentrok = PengajuanIzin::where('user_id', $uid)->whereIn('status', ['menunggu', 'disetujui'])
            ->whereDate('mulai', '<=', $data['selesai'])->whereDate('selesai', '>=', $data['mulai'])->exists();
        if ($bentrok) {
            return back()->withInput()->with('error', 'Sudah ada pengajuan (menunggu / disetujui) yang tumpang tindih dengan tanggal itu.');
        }
        $path = $request->hasFile('bukti') ? $request->file('bukti')->store('pengajuan_izin', 'local') : null;
        try {
            $p = PengajuanIzin::create([
                'user_id' => $uid, 'user_nama' => (string) session('user_name'), 'jenis' => $data['jenis'],
                'mulai' => $data['mulai'], 'selesai' => $data['selesai'], 'alasan' => $data['alasan'], 'bukti' => $path, 'status' => 'menunggu',
            ] + ($menyusul ? ['bukti_tenggat' => PengajuanIzin::tenggatBaru($data['mulai'])->toDateString()] : []));
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
        Audit::catat('jadwal_kerja.pengajuan', $p, null, PengajuanIzin::JENIS[$p->jenis] . ' ' . $p->user_nama . ' ' . $p->mulai->format('d-m') . ' s/d ' . $p->selesai->format('d-m-Y'));
        $magang = \App\Services\DivisiMagang::adalahAnggota($uid);
        try {
            // anggota magang: dikabarkan ke admin magang (Divisi Magang), bukan admin Skytama
            $kirim = $magang
                ? fn ($pesan) => \App\Services\DivisiMagang::kabariPengelola($pesan, route('magang-jadwal.index', ['tab' => 'pengajuan']))
                : fn ($pesan) => PrioritasWorkOrder::kirimKeAdmin($pesan . "\nSetujui / tolak: " . route('jadwal-kerja.index', ['tab' => 'pengajuan']));
            $kirim('📝 Pengajuan ' . strtoupper(PengajuanIzin::JENIS[$p->jenis]) . ' dari ' . $p->user_nama . ($magang ? ' (magang)' : '') . "\n"
                . $p->mulai->translatedFormat('D d-m-Y') . ($p->jumlahHari() > 1 ? ' s/d ' . $p->selesai->translatedFormat('D d-m-Y') . ' (' . $p->jumlahHari() . ' hari)' : '')
                . "\nAlasan: " . $p->alasan . ($p->bukti ? "\nBukti terlampir." : '')
                . ($p->bukti_tenggat ? "\nBukti menyusul, paling lambat " . $p->bukti_tenggat->translatedFormat('D d-m-Y') . '.' : ''));
        } catch (\Throwable $e) {
            Log::info('Notifikasi pengajuan izin gagal: ' . $e->getMessage());
        }

        return back()->with('success', 'Pengajuan ' . PengajuanIzin::JENIS[$p->jenis] . ' terkirim; menunggu persetujuan ' . ($magang ? 'admin magang.' : 'admin.')
            . ($p->bukti_tenggat ? ' Unggah bukti paling lambat ' . $p->bukti_tenggat->translatedFormat('l, d M Y') . '.' : ''));
    }

    /** Unggah bukti yang dijanjikan menyusul (pemilik pengajuan, paling lambat hari tenggat). */
    public function unggahBukti(Request $request, PengajuanIzin $pengajuan)
    {
        abort_unless((int) $pengajuan->user_id === (int) session('user_id'), 403);
        if (! $pengajuan->bolehUnggahBukti()) {
            return back()->with('error', $pengajuan->buktiLewatBatas()
                ? 'Batas unggah bukti (' . $pengajuan->bukti_tenggat->translatedFormat('d M Y') . ') sudah lewat. Hubungi admin.'
                : 'Pengajuan ini tidak menunggu bukti.');
        }
        $request->validate(['bukti' => 'required|file|max:5120|mimes:jpg,jpeg,png,webp,pdf'], ['bukti.required' => 'Pilih foto / PDF surat terlebih dahulu.']);
        $path = $request->file('bukti')->store('pengajuan_izin', 'local');
        $pengajuan->update(['bukti' => $path, 'bukti_diunggah_at' => now()]);
        Audit::catat('jadwal_kerja.pengajuan_bukti', $pengajuan, null, 'Bukti menyusul ' . PengajuanIzin::JENIS[$pengajuan->jenis] . ' ' . $pengajuan->user_nama . ' diunggah');
        try {
            $pesan = '📎 Bukti ' . strtoupper(PengajuanIzin::JENIS[$pengajuan->jenis]) . ' dari ' . $pengajuan->user_nama . ' sudah diunggah ('
                . $pengajuan->mulai->translatedFormat('d-m-Y') . ').';
            if (\App\Services\DivisiMagang::adalahAnggota($pengajuan->user_id)) {
                \App\Services\DivisiMagang::kabariPengelola($pesan, route('magang-jadwal.index', ['tab' => 'pengajuan']));
            } else {
                PrioritasWorkOrder::kirimKeAdmin($pesan . "\nLihat: " . route('jadwal-kerja.index', ['tab' => 'pengajuan']));
            }
        } catch (\Throwable $e) {
            Log::info('Notifikasi bukti pengajuan gagal: ' . $e->getMessage());
        }

        return back()->with('success', 'Bukti terkirim. Terima kasih.');
    }

    public function batal(PengajuanIzin $pengajuan)
    {
        abort_unless((int) $pengajuan->user_id === (int) session('user_id'), 403);
        if ($pengajuan->status !== 'menunggu') {
            return back()->with('error', 'Hanya pengajuan yang masih menunggu yang bisa dibatalkan.');
        }
        $pengajuan->update(['status' => 'dibatalkan']);
        Audit::catat('jadwal_kerja.pengajuan_batal', $pengajuan, null, 'Pengajuan ' . $pengajuan->user_nama . ' dibatalkan sendiri');

        return back()->with('success', 'Pengajuan dibatalkan.');
    }

    public function bukti(PengajuanIzin $pengajuan)
    {
        $magang = \App\Services\DivisiMagang::adalahAnggota($pengajuan->user_id);
        abort_unless((int) $pengajuan->user_id === (int) session('user_id')
            || ($magang ? \App\Services\DivisiMagang::bolehKelola() : punyaIzin('shift')), 403);
        abort_unless($pengajuan->bukti && Storage::disk('local')->exists($pengajuan->bukti), 404);

        return Storage::disk('local')->response($pengajuan->bukti);
    }
}

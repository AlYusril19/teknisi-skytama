<?php

namespace App\Http\Controllers;

use App\Models\JadwalKerjaPola;
use App\Models\JadwalKerjaTanggal;
use App\Models\PengajuanIzin;
use App\Models\ShiftKerja;
use App\Models\User;
use App\Services\Audit;
use App\Services\DivisiMagang;
use App\Services\JadwalKerja;
use App\Services\PantauJaringan;
use App\Services\RosterJadwal;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Jadwal kerja per pengguna (izin shift): jadwal tetap mingguan + tukar shift / libur / cuti per tanggal.
 * Dipakai KPI operator (telat & terlewat dihitung di jam kerja masing-masing) dan notifikasi gangguan.
 * Nanti web absensi bisa mengisi jam hadir per tanggal (sumber = absensi) lewat JadwalKerja::catatHadir.
 *
 * Dua lingkup dengan controller & tampilan yang sama: Skytama (rute jadwal-kerja.*, tanpa anggota magang)
 * dan Divisi Magang (rute magang-jadwal.*, hanya anggota magang, dikelola admin magang).
 */
class JadwalKerjaController extends Controller
{
    public function index(Request $request)
    {
        JadwalKerja::reset();
        $lingkup = $this->lingkup($request);
        $dalam = fn ($ids) => DivisiMagang::saring($ids, $lingkup);
        $piket = $lingkup === 'magang' ? [] : $dalam(PantauJaringan::operatorPiket());
        $punya = JadwalKerjaPola::distinct()->pluck('user_id')->merge(JadwalKerjaTanggal::distinct()->pluck('user_id'))->map(fn ($x) => (int) $x)->unique()->all();
        $semua = $request->boolean('semua');
        $pengguna = User::aktif()->whereIn('id', $dalam(User::where('role', '!=', 'mitra')->pluck('id')))->orderBy('name')->get(['id', 'name', 'role'])
            ->filter(fn ($u) => $semua || $lingkup === 'magang' || in_array($u->id, $piket, true) || in_array($u->id, $punya, true))
            ->sortBy(fn ($u) => (in_array($u->id, $piket, true) ? 0 : 1) . $u->name)->values();
        $dari = now()->subDays(7)->startOfDay();
        $bulan = $this->bulan($request);
        $anggota = User::aktif()->whereIn('id', $dalam(JadwalKerja::anggota()))->orderBy('name')->get(['id', 'name']);
        RosterJadwal::resetShift();

        return view('admin.admin_jadwal_kerja', [
            'pengguna' => $pengguna,
            'semuaPengguna' => User::aktif()->whereIn('id', $dalam(User::where('role', '!=', 'mitra')->pluck('id')))->orderBy('name')->get(['id', 'name', 'role']),
            'semua' => $semua,
            'piket' => $piket,
            'pola' => JadwalKerjaPola::get()->groupBy('user_id')->map(fn ($x) => $x->keyBy('hari')),
            'shift' => ShiftKerja::orderByDesc('aktif')->orderBy('urutan')->orderBy('jam_mulai')->get(),
            'tanggal' => JadwalKerjaTanggal::with('shift')->whereIn('user_id', $dalam(User::pluck('id')))->where('tanggal', '>=', $dari->toDateString())->orderBy('tanggal')->orderBy('user_id')->limit(300)->get(),
            'bertugas' => JadwalKerja::bertugas($pengguna->pluck('id')->all()),
            'nama' => User::pluck('name', 'id'),
            'tab' => in_array($request->query('tab'), ['kalender', 'tetap', 'batch', 'pengajuan', 'hak_cuti', 'tanggal'], true) ? $request->query('tab') : 'kalender',
            'bulan' => $bulan,
            'anggota' => $anggota,
            'kalender' => RosterJadwal::kalender($bulan, $anggota->pluck('id')->all()),
            'pengajuan' => PengajuanIzin::whereIn('user_id', $dalam(PengajuanIzin::distinct()->pluck('user_id')))->orderByRaw("status = 'menunggu' desc")->orderByDesc('id')->limit(100)->get(),
            'rp' => $this->rp($request),
            'magang' => $lingkup === 'magang',
            'hakCuti' => \App\Models\HakCuti::adaTabel() ? \App\Models\HakCuti::get()->keyBy('user_id') : null,
        ]);
    }

    /** Beri / ubah / cabut hak cuti satu pengguna. Cabut tidak membatalkan pengajuan yang sudah ada. */
    public function hakCuti(Request $request, User $user)
    {
        abort_unless(\App\Models\HakCuti::adaTabel(), 404);
        abort_if($user->role === 'mitra' || ! DivisiMagang::dalamLingkup($user->id, $this->lingkup($request)), 404);
        $data = $request->validate([
            'berhak' => 'nullable|boolean',
            'jatah_hari' => ['required_if:berhak,1', 'nullable', 'integer', 'min:1', 'max:' . \App\Models\HakCuti::JATAH_MAKS],
            'catatan' => 'nullable|string|max:255',
        ], [], ['jatah_hari' => 'jatah cuti']);
        $lama = \App\Models\HakCuti::untuk($user->id);
        $tujuan = redirect()->route($this->rp($request) . '.index', ['tab' => 'hak_cuti']);
        if (! $request->boolean('berhak')) {
            if (! $lama) {
                return $tujuan->with('success', $user->name . ' memang belum punya hak cuti.');
            }
            $lama->delete();
            \App\Services\Audit::catat('jadwal_kerja.hak_cuti', 'User', (int) $user->id, 'Hak cuti ' . $user->name . ' dicabut', ['jatah_hari' => $lama->jatah_hari], null);

            return $tujuan->with('success', 'Hak cuti ' . $user->name . ' dicabut. Pengajuan cuti yang sudah ada tidak berubah.');
        }
        $hak = \App\Models\HakCuti::updateOrCreate(['user_id' => $user->id], [
            'jatah_hari' => (int) $data['jatah_hari'], 'catatan' => $data['catatan'] ?? null, 'diubah_oleh' => session('user_id'),
        ]);
        \App\Services\Audit::catat('jadwal_kerja.hak_cuti', 'User', (int) $user->id,
            'Hak cuti ' . $user->name . ': ' . ($lama ? $lama->jatah_hari . ' → ' : '') . $hak->jatah_hari . ' hari/tahun',
            $lama ? ['jatah_hari' => $lama->jatah_hari] : null, ['jatah_hari' => $hak->jatah_hari]);

        return $tujuan->with('success', 'Hak cuti ' . $user->name . ': ' . $hak->jatah_hari . ' hari per tahun.');
    }

    /** Simpan jadwal tetap mingguan satu pengguna. Semua kosong = kembali ke jam kantor bawaan. */
    public function pola(Request $request, User $user)
    {
        abort_if($user->role === 'mitra' || ! DivisiMagang::dalamLingkup($user->id, $this->lingkup($request)), 404);
        if (! $user->isAktif()) {
            return back()->with('error', 'Akun ' . $user->name . ' nonaktif, jadwalnya tidak bisa diubah.');
        }
        $data = $request->validate([
            'hari' => 'nullable|array',
            'hari.*' => ['nullable', 'integer', Rule::exists('shift_kerja', 'id')],
        ]);
        $baru = collect($data['hari'] ?? [])->filter()->mapWithKeys(fn ($v, $k) => [(int) $k => (int) $v])
            ->filter(fn ($v, $k) => $k >= 1 && $k <= 7)->sortKeys()->all();
        $sebelum = JadwalKerjaPola::where('user_id', $user->id)->orderBy('hari')->pluck('shift_kerja_id', 'hari')->all();
        DB::transaction(function () use ($user, $baru) {
            JadwalKerjaPola::where('user_id', $user->id)->delete();
            foreach ($baru as $hari => $shiftId) {
                JadwalKerjaPola::create(['user_id' => $user->id, 'hari' => $hari, 'shift_kerja_id' => $shiftId, 'diubah_oleh' => session('user_id')]);
            }
        });
        JadwalKerja::reset();
        Audit::catat('jadwal_kerja.pola', $user, null, 'Jadwal kerja ' . $user->name . ': ' . JadwalKerja::label($user->id), $sebelum, $baru);

        return back()->with('success', 'Jadwal tetap ' . $user->name . ' disimpan: ' . JadwalKerja::label($user->id) . '.');
    }

    /** Tukar shift / libur / cuti pada satu tanggal (menimpa jadwal tetap). */
    public function simpanTanggal(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', User::ruleAktif()],
            'tanggal' => 'required|date',
            'status' => ['required', Rule::in(array_keys(JadwalKerjaTanggal::STATUS))],
            'shift_kerja_id' => ['nullable', 'integer', Rule::exists('shift_kerja', 'id')],
            'jam_mulai' => 'nullable|date_format:H:i|required_with:jam_selesai',
            'jam_selesai' => 'nullable|date_format:H:i|required_with:jam_mulai',
            'catatan' => 'nullable|string|max:255',
        ], [], ['user_id' => 'pengguna', 'shift_kerja_id' => 'shift']);
        abort_unless(DivisiMagang::dalamLingkup($data['user_id'], $this->lingkup($request)), 403);
        $tgl = Carbon::parse($data['tanggal'])->startOfDay();
        $ada = JadwalKerjaTanggal::where('user_id', $data['user_id'])->whereDate('tanggal', $tgl->toDateString())->first();
        if ($ada && $ada->sumber === 'absensi') {
            return back()->withInput()->with('error', 'Tanggal ini sudah berisi jam hadir dari absensi dan tidak bisa ditimpa.');
        }
        $mulai = $selesai = null;
        if ($data['status'] === 'kerja' && ! empty($data['jam_mulai'])) {
            $mulai = $tgl->copy()->setTimeFromTimeString($data['jam_mulai']);
            $selesai = $tgl->copy()->setTimeFromTimeString($data['jam_selesai']);
            if ($selesai->lte($mulai)) {
                $selesai->addDay(); // melewati tengah malam
            }
        }
        $isi = [
            'status' => $data['status'],
            'shift_kerja_id' => $data['status'] === 'kerja' ? ($data['shift_kerja_id'] ?? null) : null,
            'mulai_at' => $mulai, 'selesai_at' => $selesai, 'sumber' => 'admin',
            'catatan' => $data['catatan'] ?? null, 'diubah_oleh' => session('user_id'),
        ];
        $baris = $ada ? tap($ada)->update($isi) : JadwalKerjaTanggal::create($isi + ['user_id' => $data['user_id'], 'tanggal' => $tgl->toDateString()]);
        JadwalKerja::reset();
        $nama = User::whereKey($data['user_id'])->value('name');
        Audit::catat('jadwal_kerja.tanggal', $baris, null, 'Jadwal ' . $nama . ' ' . $tgl->format('d-m-Y') . ': ' . JadwalKerjaTanggal::STATUS[$data['status']]
            . ($data['catatan'] ?? null ? ' · ' . $data['catatan'] : ''), $ada?->only(['status', 'shift_kerja_id', 'mulai_at', 'selesai_at']), $isi);

        return back()->with('success', 'Jadwal ' . $nama . ' tanggal ' . $tgl->format('d-m-Y') . ' disimpan.');
    }

    public function hapusTanggal(Request $request, JadwalKerjaTanggal $jadwalTanggal)
    {
        abort_unless(DivisiMagang::dalamLingkup($jadwalTanggal->user_id, $this->lingkup($request)), 403);
        if ($jadwalTanggal->sumber === 'absensi') {
            return back()->with('error', 'Jam hadir dari absensi tidak bisa dihapus di sini.');
        }
        $jadwalTanggal->delete();
        JadwalKerja::reset();
        Audit::catat('jadwal_kerja.tanggal_hapus', 'JadwalKerjaTanggal', $jadwalTanggal->id, 'Jadwal per tanggal dihapus: user #' . $jadwalTanggal->user_id . ' ' . $jadwalTanggal->tanggal->format('d-m-Y'));

        return back()->with('success', 'Jadwal per tanggal dihapus; kembali ke jadwal tetap.');
    }
    /** Kalender: atur satu tanggal untuk banyak orang sekaligus. */
    public function hari(Request $request)
    {
        $data = $request->validate(['tanggal' => 'required|date', 'nilai' => 'required|array', 'nilai.*' => 'nullable|string|max:20', 'catatan' => 'nullable|string|max:255', 'kabari' => 'nullable|boolean']);
        $tgl = Carbon::parse($data['tanggal'])->startOfDay();
        $ubah = $kunci = 0;
        $aktif = DivisiMagang::saring(User::aktif()->whereIn('id', array_keys($data['nilai']))->pluck('id'), $this->lingkup($request)); // akun nonaktif & di luar lingkup dilewati
        try {
            DB::transaction(function () use ($data, $tgl, $aktif, &$ubah, &$kunci) {
                foreach ($data['nilai'] as $uid => $nilai) {
                    if ($nilai === null || $nilai === '' || ! JadwalKerja::punyaJadwal((int) $uid) || ! in_array((int) $uid, $aktif, true)) {
                        continue;
                    }
                    $r = RosterJadwal::atur((int) $uid, $tgl, $nilai, $data['catatan'] ?? null);
                    $r === 'ubah' ? $ubah++ : ($r === 'kunci' ? $kunci++ : null);
                }
            });
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
        $info = $this->kabari($request->boolean('kabari'));
        Audit::catat('jadwal_kerja.hari', 'JadwalKerjaTanggal', null, 'Kalender ' . $tgl->format('d-m-Y') . ': ' . $ubah . ' orang diubah');

        return redirect()->route($this->rp($request) . '.index', ['bulan' => $tgl->format('Y-m')])
            ->with('success', 'Jadwal ' . $tgl->translatedFormat('l, d-m-Y') . ' disimpan: ' . $ubah . ' perubahan' . ($kunci ? ', ' . $kunci . ' terkunci (absensi / pengajuan) dilewati' : '') . '. ' . $info);
    }

    /** Kalender mode isi cepat: pilih staf + jadwal, lalu klik tanggal-tanggal di kalender. */
    public function pilih(Request $request)
    {
        $data = $request->validate([
            'user_id' => 'required|array|min:1', 'user_id.*' => ['integer', User::ruleAktif()],
            'tanggal' => 'required|array|min:1|max:93', 'tanggal.*' => 'date_format:Y-m-d',
            'nilai' => 'required|string|max:20', 'catatan' => 'nullable|string|max:255', 'kabari' => 'nullable|boolean',
        ], ['tanggal.required' => 'Klik dulu tanggal-tanggal di kalender.', 'user_id.required' => 'Pilih minimal satu staf.'], ['user_id' => 'staf', 'nilai' => 'jadwal']);
        abort_unless($this->semuaDalam($request, $data['user_id']), 403);
        try {
            $h = RosterJadwal::isiTanggal($data['user_id'], $data['tanggal'], $data['nilai'], $data['catatan'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
        $info = $this->kabari($request->boolean('kabari'));
        sort($data['tanggal']);
        Audit::catat('jadwal_kerja.isi_cepat', 'JadwalKerjaTanggal', null, 'Isi cepat ' . count($data['tanggal']) . ' tanggal (' . $data['tanggal'][0] . ' …) × ' . count($data['user_id'])
            . ' orang → ' . RosterJadwal::label(RosterJadwal::normal($data['nilai'])) . ': ' . $h['ubah'] . ' perubahan');

        return redirect()->route($this->rp($request) . '.index', ['bulan' => substr($data['tanggal'][0], 0, 7)])
            ->with('success', 'Disimpan: ' . count($data['user_id']) . ' staf × ' . count($data['tanggal']) . ' tanggal → ' . RosterJadwal::label(RosterJadwal::normal($data['nilai']))
                . ' (' . $h['ubah'] . ' perubahan' . ($h['kunci'] ? ', ' . $h['kunci'] . ' terkunci dilewati' : '') . '). ' . $info);
    }

    /** Batch: rentang tanggal × hari terpilih × beberapa orang. */
    public function batch(Request $request)
    {
        $data = $request->validate([
            'user_id' => 'required|array|min:1', 'user_id.*' => ['integer', User::ruleAktif()],
            'dari' => 'required|date', 'sampai' => 'required|date|after_or_equal:dari',
            'hari' => 'nullable|array', 'hari.*' => 'integer|between:1,7',
            'nilai' => 'required|string|max:20', 'catatan' => 'nullable|string|max:255',
        ], [], ['user_id' => 'staf', 'dari' => 'tanggal mulai', 'sampai' => 'tanggal selesai', 'nilai' => 'jadwal']);
        abort_unless($this->semuaDalam($request, $data['user_id']), 403);
        try {
            $h = RosterJadwal::batch($data['user_id'], Carbon::parse($data['dari']), Carbon::parse($data['sampai']), $data['hari'] ?? [], $data['nilai'], $data['catatan'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $info = $this->kabari($request->boolean('kabari'));
        Audit::catat('jadwal_kerja.batch', 'JadwalKerjaTanggal', null, 'Batch ' . $data['dari'] . ' s/d ' . $data['sampai'] . ' → ' . RosterJadwal::label(RosterJadwal::normal($data['nilai']))
            . ' untuk ' . count($data['user_id']) . ' orang: ' . $h['ubah'] . ' perubahan');

        return redirect()->route($this->rp($request) . '.index', ['tab' => 'batch', 'bulan' => Carbon::parse($data['dari'])->format('Y-m')])
            ->with('success', 'Batch disimpan: ' . $h['ubah'] . ' tanggal diubah' . ($h['kunci'] ? ', ' . $h['kunci'] . ' terkunci (absensi / pengajuan) dilewati' : '') . '. ' . $info);
    }

    /** Unduh templat / jadwal satu bulan sebagai CSV (dibuka di Excel). */
    public function ekspor(Request $request)
    {
        $bulan = $this->bulan($request);
        $uids = $request->boolean('semua')
            ? User::aktif()->where('role', '!=', 'mitra')->pluck('id')->all()
            : User::aktif()->whereIn('id', array_unique(array_merge(JadwalKerja::anggota(), PantauJaringan::operatorPiket())))->pluck('id')->all();
        $isi = RosterJadwal::eksporCsv($bulan, DivisiMagang::saring($uids, $this->lingkup($request)));

        return response($isi, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="jadwal-' . ($this->lingkup($request) === 'magang' ? 'magang' : 'kerja') . '-' . $bulan->format('Y-m') . '.csv"',
        ]);
    }

    public function impor(Request $request)
    {
        $request->validate(['berkas' => 'required|file|max:2048|mimes:csv,txt', 'bulan' => 'required|date_format:Y-m'], [], ['berkas' => 'berkas CSV']);
        $bulan = Carbon::createFromFormat('Y-m-d', $request->input('bulan') . '-01')->startOfDay();
        try {
            $h = RosterJadwal::imporCsv($request->file('berkas'), $bulan, DivisiMagang::saring(User::pluck('id'), $this->lingkup($request)));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
        $info = $this->kabari($request->boolean('kabari'));
        Audit::catat('jadwal_kerja.impor', 'JadwalKerjaTanggal', null, 'Impor CSV jadwal ' . $bulan->format('m-Y') . ': ' . $h['ubah'] . ' perubahan, ' . count($h['galat']) . ' galat');
        $pesan = 'Impor ' . $bulan->translatedFormat('F Y') . ': ' . $h['ubah'] . ' tanggal diubah' . ($h['kunci'] ? ', ' . $h['kunci'] . ' terkunci dilewati' : '') . '.';

        return redirect()->route($this->rp($request) . '.index', ['bulan' => $bulan->format('Y-m')])
            ->with($h['galat'] ? 'error' : 'success', $pesan . ' ' . $info . ($h['galat'] ? ' Galat: ' . implode(' | ', array_slice($h['galat'], 0, 8)) : ''));
    }

    public function setujuiPengajuan(Request $request, PengajuanIzin $pengajuan)
    {
        abort_unless(DivisiMagang::dalamLingkup($pengajuan->user_id, $this->lingkup($request)), 403);
        $data = $request->validate(['catatan' => 'nullable|string|max:500']);
        try {
            $n = RosterJadwal::setujui($pengajuan, $data['catatan'] ?? null, $request->boolean('kabari'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pengajuan ' . $pengajuan->user_nama . ' disetujui; ' . $n . ' hari tercatat di jadwal.' . ($request->boolean('kabari') ? ' Staf dikabari lewat Telegram.' : ' Tanpa notifikasi Telegram.'));
    }

    /** Batas hari unggah bukti menyusul (pengajuan sakit). Berlaku untuk pengajuan baru; tenggat yang sudah tercatat tidak berubah. */
    public function batasBukti(Request $request)
    {
        $data = $request->validate(['hari' => 'required|integer|min:1|max:30'], [], ['hari' => 'batas hari']);
        $lama = PengajuanIzin::batasHariMenyusul();
        \App\Models\Pengaturan::updateOrCreate(['kunci' => PengajuanIzin::KUNCI_BATAS_MENYUSUL], ['nilai' => (string) $data['hari'], 'diubah_oleh' => session('user_id')]);
        \App\Services\Audit::catat('jadwal_kerja.batas_bukti', null, null, 'Batas bukti menyusul ' . $lama . ' → ' . $data['hari'] . ' hari');

        return redirect()->route('jadwal-kerja.index', ['tab' => 'pengajuan'])->with('success', 'Batas unggah bukti menyusul: ' . $data['hari'] . ' hari (berlaku untuk pengajuan baru).');
    }

    public function tolakPengajuan(Request $request, PengajuanIzin $pengajuan)
    {
        abort_unless(DivisiMagang::dalamLingkup($pengajuan->user_id, $this->lingkup($request)), 403);
        $data = $request->validate(['catatan' => 'required|string|max:500'], [], ['catatan' => 'alasan penolakan']);
        try {
            RosterJadwal::tolak($pengajuan, $data['catatan'], $request->boolean('kabari'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pengajuan ' . $pengajuan->user_nama . ' ditolak.' . ($request->boolean('kabari') ? ' Staf dikabari lewat Telegram.' : ' Tanpa notifikasi Telegram.'));
    }

    /** 'magang' bila dibuka dari menu Divisi Magang, selain itu 'skytama'. */
    private function lingkup(Request $request): string
    {
        return $request->routeIs('magang-jadwal.*') ? 'magang' : 'skytama';
    }

    private function rp(Request $request): string
    {
        return $this->lingkup($request) === 'magang' ? 'magang-jadwal' : 'jadwal-kerja';
    }

    private function semuaDalam(Request $request, array $ids): bool
    {
        return count(DivisiMagang::saring($ids, $this->lingkup($request))) === count($ids);
    }

    private function bulan(Request $request): Carbon
    {
        $b = (string) $request->input('bulan');

        return preg_match('/^\d{4}-\d{2}$/', $b) ? Carbon::createFromFormat('Y-m-d', $b . '-01')->startOfDay() : now()->startOfMonth();
    }

    /** Notifikasi Telegram hanya bila admin mencentang "kirim notifikasi". Mengembalikan keterangan untuk pesan sukses. */
    private function kabari(bool $kirim): string
    {
        \App\Services\JadwalKantor::kabariDiubah();
        try {
            $n = RosterJadwal::kabariPerubahan($kirim);
        } catch (\Throwable $e) {
            \Log::info('Notifikasi perubahan jadwal gagal: ' . $e->getMessage());
            $n = 0;
        }
        if (! $kirim) {
            return 'Notifikasi Telegram tidak dikirim.';
        }

        return $n ? 'Notifikasi Telegram dikirim ke ' . $n . ' staf yang jadwalnya berubah.' : 'Tidak ada perubahan jadwal lama yang perlu dikabarkan (isian baru tidak dikabari).';
    }
}

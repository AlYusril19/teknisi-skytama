<?php

namespace App\Http\Controllers;

use App\Models\AbsenArea;
use App\Models\Absensi;
use App\Models\JadwalKantorIzin;
use App\Models\ShiftKerja;
use App\Services\Audit;
use App\Services\DivisiMagang;
use App\Services\JadwalKantor;
use App\Services\JadwalKerja;
use App\Services\KantorLaporan;
use App\Services\PicMagang;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Jadwal anak magang per kantor (App\Services\JadwalKantor), dua pintu dengan tampilan yang sama:
 * - pic-jadwal.*           : PIC magang di portal teknisi, hanya kantornya sendiri;
 * - magang-jadwal.kantor*  : admin magang, semua kantor.
 */
class JadwalKantorController extends Controller
{
    public function index(Request $request)
    {
        [$kantor, $pic] = $this->pelaku($request);
        JadwalKerja::reset();
        $tanggal = $this->tanggal($request->query('tanggal'));
        $anak = JadwalKantor::anak();
        $rumah = PicMagang::kantorAnggota();
        $absen = Absensi::whereIn('user_id', $anak->keys())->whereDate('tanggal', $tanggal->toDateString())->whereNotNull('masuk_at')->pluck('user_id')->map(fn ($x) => (int) $x)->all();
        $shift = ShiftKerja::daftarAktif();

        return view('teknisi.jadwal_kantor', [
            'pic' => $pic, 'kantor' => $kantor, 'rp' => $pic ? 'pic-jadwal.' : 'magang-jadwal.kantor.', 'indeks' => $pic ? 'pic-jadwal.index' : 'magang-jadwal.kantor',
            'kuasa' => ! $pic || $kantor->jenisKantor() === 'pusat',
            'daftarKantor' => KantorLaporan::daftar(),
            'tanggal' => $tanggal,
            'saya' => (int) session('user_id'),
            'anak' => $anak,
            'keadaan' => $anak->map(fn ($u) => JadwalKantor::keadaan((int) $u->id, $tanggal, $rumah, in_array((int) $u->id, $absen, true))),
            'shift' => $shift,
            'nama' => \App\Models\User::pluck('name', 'id'),
            'izinMasuk' => JadwalKantor::izinMasuk($pic ? $kantor : null),
            'izinSaya' => ! $pic ? collect() : JadwalKantorIzin::with('shift')->where('ke_area_id', $kantor->id)->where(fn ($q) => $q->where('status', 'menunggu')->orWhere('diputus_at', '>=', now()->subDays(14)))
                ->orderByRaw("status = 'menunggu' desc")->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function simpan(Request $request)
    {
        [$kantor, $pic] = $this->pelaku($request);
        $data = $request->validate([
            'user_id' => 'required|array|min:1', 'user_id.*' => 'integer',
            'dari' => 'required|date_format:Y-m-d|after_or_equal:today', 'sampai' => 'nullable|date_format:Y-m-d|after_or_equal:dari',
            'hari' => 'nullable|array', 'hari.*' => 'integer|between:1,7',
            'nilai' => ['required', Rule::in(ShiftKerja::daftarAktif()->map(fn ($s) => 'shift:' . $s->id)->push('libur')->all())],
            'kantor_id' => [$pic ? 'nullable' : 'required', 'integer', Rule::in(KantorLaporan::daftar()->keys()->all())],
            'alasan' => 'nullable|string|max:255',
        ], ['user_id.required' => 'Centang dulu anak magangnya.', 'dari.after_or_equal' => 'Tanggal yang sudah lewat tidak bisa dijadwalkan.', 'sampai.after_or_equal' => 'Sampai tanggal harus sama atau setelah tanggal mulai.'],
            ['nilai' => 'shift', 'dari' => 'tanggal', 'sampai' => 'sampai tanggal', 'kantor_id' => 'kantor']);
        $dari = Carbon::parse($data['dari'])->startOfDay();
        $sampai = Carbon::parse($data['sampai'] ?? $data['dari'])->startOfDay();
        if ($dari->diffInDays($sampai) >= JadwalKantor::MAKS_HARI) {
            return back()->withInput()->with('error', 'Paling lama ' . JadwalKantor::MAKS_HARI . ' hari sekali isi.');
        }
        $hari = array_map('intval', $data['hari'] ?? []);
        $tanggal = collect(CarbonPeriod::create($dari, $sampai))->filter(fn ($d) => ! $hari || in_array($d->dayOfWeekIso, $hari, true))->map(fn ($d) => Carbon::parse($d->toDateString()))->values()->all();
        $kantor = $pic ? $kantor : KantorLaporan::daftar()->get((int) $data['kantor_id']);
        try {
            $h = JadwalKantor::jadwalkan($data['user_id'], $tanggal, $data['nilai'], $kantor, ! $pic || $kantor->jenisKantor() === 'pusat', $pic, $data['alasan'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $pesan = array_filter([
            $h['ubah'] ? $h['ubah'] . ' jadwal disimpan untuk ' . $kantor->nama . ($h['ambil'] ? ' (' . $h['ambil'] . ' diambil alih dari kantor lain)' : '') . '.' : null,
            $h['izin'] ? $h['izin'] . ' jadwal dipegang kantor lain: permintaan izin sudah dikirim, belum berubah sebelum disetujui.' : null,
            $h['lewati'] ? 'Dilewati: ' . implode(', ', array_slice($h['lewati'], 0, 6)) . (count($h['lewati']) > 6 ? ' dan ' . (count($h['lewati']) - 6) . ' lainnya' : '') . '.' : null,
        ]);

        return redirect()->route($pic ? 'pic-jadwal.index' : 'magang-jadwal.kantor', ['tanggal' => $dari->toDateString()])
            ->with($h['ubah'] || $h['izin'] ? 'success' : 'error', $pesan ? implode(' ', $pesan) : 'Tidak ada jadwal yang berubah.');
    }

    public function putuskan(Request $request, JadwalKantorIzin $izin)
    {
        [$kantor, $pic] = $this->pelaku($request);
        abort_unless(! $pic || $izin->dari_area_id === $kantor->id, 404);
        $data = $request->validate(['keputusan' => 'required|in:setujui,tolak', 'catatan' => 'nullable|string|max:255|required_if:keputusan,tolak'], ['catatan.required_if' => 'Tulis alasan penolakan.']);
        try {
            $pesan = JadwalKantor::putuskan($izin, $data['keputusan'] === 'setujui', $data['catatan'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $pesan);
    }

    /** PIC membatalkan permintaan kantornya yang belum diputuskan. */
    public function batal(Request $request, JadwalKantorIzin $izin)
    {
        [$kantor, $pic] = $this->pelaku($request);
        abort_unless($pic && $izin->ke_area_id === $kantor->id, 404);
        if (! JadwalKantorIzin::whereKey($izin->id)->where('status', 'menunggu')->update(['status' => 'dibatalkan', 'diputus_oleh' => session('user_id'), 'diputus_at' => now()])) {
            return back()->with('error', 'Permintaan ini sudah diputuskan.');
        }
        Audit::catat('jadwal_kantor.izin_batal', $izin, null, 'Permintaan jadwal magang dibatalkan');

        return back()->with('success', 'Permintaan dibatalkan.');
    }

    /** @return array{0: ?AbsenArea, 1: bool} kantor yang dipegang (null = admin magang, semua kantor), apakah PIC */
    private function pelaku(Request $request): array
    {
        abort_unless(JadwalKantor::tersedia(), 404);
        if ($request->routeIs('pic-jadwal.*')) {
            $kantor = PicMagang::kantorDipegang((int) session('user_id'));
            abort_unless($kantor, 404);

            return [$kantor, true];
        }
        abort_unless(DivisiMagang::bolehKelola(), 403);

        return [null, false];
    }

    private function tanggal($s): Carbon
    {
        return is_string($s) && preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $s) ? Carbon::parse($s)->startOfDay() : today();
    }
}

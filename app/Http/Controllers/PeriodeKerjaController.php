<?php

namespace App\Http\Controllers;

use App\Models\AturanPeriode;
use App\Services\PeriodeKerja;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Pengaturan periode kerja: admin mengajukan, superadmin / owner memutuskan. Aturan: App\Services\PeriodeKerja. */
class PeriodeKerjaController extends Controller
{
    public function index()
    {
        $kini = now();
        $sekarang = [];
        foreach (['Dashboard admin' => PeriodeKerja::ADMIN, 'Dashboard teknisi' => PeriodeKerja::TEKNISI] as $nama => $bawaan) {
            $b = PeriodeKerja::memuat($kini, $bawaan);
            $sekarang[$nama] = ['teks' => PeriodeKerja::teks(PeriodeKerja::mulai($b, $bawaan)), 'bulan' => $b] + PeriodeKerja::rentang($b, $bawaan);
        }
        $ada = PeriodeKerja::tersedia();

        return view('admin.periode_kerja', [
            'sekarang' => $sekarang,
            'tersedia' => $ada,
            'menunggu' => $ada ? AturanPeriode::where('status', 'menunggu')->oldest('id')->get() : collect(),
            'riwayat' => $ada ? AturanPeriode::where('status', '!=', 'menunggu')->latest('id')->limit(20)->get() : collect(),
            'bulan' => collect(range(-12, 12))->map(fn ($i) => $kini->copy()->startOfMonth()->addMonths($i)),
            'bulanBawaan' => PeriodeKerja::memuat($kini, PeriodeKerja::ADMIN),
            'pemutus' => PeriodeKerja::pemutus(),
        ]);
    }

    /** Pratinjau tanggal periode untuk pilihan di form (JSON). */
    public function contoh(Request $request)
    {
        [$mulai, $berlaku] = $this->pilihan($request);

        return response()->json(array_map(fn ($c) => [
            'nama' => $c[0]->locale('id')->translatedFormat('F Y'),
            'rentang' => $c[1]->locale('id')->translatedFormat('j M') . ' – ' . $c[2]->locale('id')->translatedFormat('j M Y'),
            'hari' => $c[3],
        ], PeriodeKerja::contoh($mulai, $berlaku)));
    }

    public function store(Request $request)
    {
        [$mulai, $berlaku] = $this->pilihan($request);
        $data = $request->validate(['alasan' => 'required|string|max:255'], ['alasan.required' => 'Alasan wajib diisi.']);

        return $this->jalankan(fn () => PeriodeKerja::ajukan($mulai, $berlaku, $data['alasan']), true);
    }

    public function putuskan(Request $request, int $aturan, string $aksi)
    {
        abort_unless($aksi === 'tarik' || PeriodeKerja::pemutus(), 403, 'Hanya superadmin / owner yang bisa memutuskan.');
        $catatan = $aksi === 'tolak'
            ? $request->validate(['catatan' => 'required|string|max:255'], ['catatan.required' => 'Alasan penolakan wajib diisi.'])['catatan'] : null;

        return $this->jalankan(function () use ($aturan, $aksi, $catatan) {
            match ($aksi) {
                'setujui' => PeriodeKerja::setujui($aturan),
                'tolak' => PeriodeKerja::tolak($aturan, $catatan),
                'tarik' => PeriodeKerja::tarik($aturan),
            };

            return ['setujui' => 'Pengajuan disetujui. Periode kerja sudah diperbarui.', 'tolak' => 'Pengajuan ditolak. Periode kerja tidak berubah.', 'tarik' => 'Pengajuan ditarik.'][$aksi];
        });
    }

    /** @return array{0: int, 1: Carbon} */
    private function pilihan(Request $request): array
    {
        $kini = now()->startOfMonth();
        $d = $request->validate([
            'tanggal_mulai' => 'required|integer|between:1,31',
            'berlaku' => ['required', 'date_format:Y-m', 'after_or_equal:' . $kini->copy()->subMonths(12)->format('Y-m'), 'before_or_equal:' . $kini->copy()->addMonths(12)->format('Y-m')],
        ], ['berlaku.*' => 'Pilih bulan mulai berlaku dari daftar.']);

        return [(int) $d['tanggal_mulai'], Carbon::createFromFormat('!Y-m', $d['berlaku'])];
    }

    private function jalankan(callable $aksi, bool $isian = false)
    {
        try {
            return redirect()->route('periode-kerja.index')->with('success', $aksi());
        } catch (ValidationException $e) {
            $r = redirect()->route('periode-kerja.index')->with('error', $e->validator->errors()->first());

            return $isian ? $r->withInput() : $r;
        }
    }
}

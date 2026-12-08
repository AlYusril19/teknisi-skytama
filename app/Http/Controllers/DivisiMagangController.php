<?php

namespace App\Http\Controllers;

use App\Models\KpiPeriode;
use App\Models\MagangPengelola;
use App\Models\PengajuanIzin;
use App\Models\User;
use App\Models\WorkOrderCatatan;
use App\Services\DisiplinWorkOrder;
use App\Services\DivisiMagang;
use App\Services\HakAkses;
use App\Services\JadwalKerja;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Divisi Magang.
 * - index/ajukan: admin magang (izin magang.divisi) melihat ringkasan divisi atau mengajukan penunjukan.
 * - evaluasi/putuskan: admin Skytama (izin magang.setujui) menyetujui admin magang dan memantau kasus garansi anak magang.
 */
class DivisiMagangController extends Controller
{
    public function index()
    {
        if (! DivisiMagang::siap()) {
            return back()->with('error', 'Fitur Divisi Magang belum dimigrasi (php artisan migrate).');
        }
        $uid = (int) session('user_id');
        $boleh = DivisiMagang::bolehKelola();
        $anggota = User::whereIn('id', DivisiMagang::anggota())->orderBy('name')->get(['id', 'name', 'role', 'status']);
        $ids = $anggota->pluck('id')->all();

        return view('admin.magang.index', [
            'penunjukan' => DivisiMagang::penunjukan($uid),
            'boleh' => $boleh,
            'anggota' => $anggota,
            'peran' => $anggota->mapWithKeys(fn ($u) => [$u->id => HakAkses::peranUntuk($u->id, $u->role)]),
            'jadwal' => $boleh ? $anggota->mapWithKeys(fn ($u) => [$u->id => JadwalKerja::punyaJadwal($u->id) ? JadwalKerja::label($u->id) : null]) : collect(),
            'pengajuan' => $boleh ? PengajuanIzin::whereIn('user_id', $ids)->where('status', 'menunggu')->count() : 0,
            'diajukan' => $boleh && DisiplinWorkOrder::siap() ? WorkOrderCatatan::whereIn('user_id', $ids)->where('status', 'diajukan')->count() : 0,
            'garansi' => $boleh && DisiplinWorkOrder::siap() ? WorkOrderCatatan::whereIn('user_id', $ids)->where('jenis', 'garansi')->where('created_at', '>=', now()->startOfMonth())->count() : 0,
            'kpi' => $boleh ? KpiPeriode::where('divisi', 'magang')->orderByDesc('periode')->first() : null,
            'pengelola' => DivisiMagang::pengelolaAktif(),
        ]);
    }

    public function ajukan(Request $request)
    {
        abort_unless(DivisiMagang::siap(), 404);
        $data = $request->validate(['catatan' => 'nullable|string|max:500']);
        try {
            DivisiMagang::ajukan((int) session('user_id'), $data['catatan'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pengajuan terkirim ke admin Skytama. Menu Divisi Magang aktif setelah disetujui.');
    }

    public function evaluasi(Request $request)
    {
        if (! DivisiMagang::siap()) {
            return back()->with('error', 'Fitur Divisi Magang belum dimigrasi (php artisan migrate).');
        }
        $ids = DivisiMagang::anggota();
        $garansi = DisiplinWorkOrder::siap()
            ? WorkOrderCatatan::with(['workOrder', 'referensi', 'user'])->whereIn('user_id', $ids)->where('jenis', 'garansi')->orderByDesc('id')->paginate(30)->withQueryString()
            : null;
        $calon = User::aktif()->whereIn('id', $ids)->get(['id', 'name', 'role'])
            ->filter(fn ($u) => HakAkses::peranUntuk($u->id, $u->role) === DivisiMagang::PERAN_ADMIN)->values();

        return view('admin.magang.evaluasi', [
            'pengelola' => MagangPengelola::with('user')->orderByRaw("status = 'menunggu' desc")->orderByDesc('updated_at')->get(),
            'calon' => $calon,
            'garansi' => $garansi,
            'anggota' => User::whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'role', 'status']),
            'ringkas' => DisiplinWorkOrder::siap() ? WorkOrderCatatan::whereIn('user_id', $ids)->where('jenis', 'garansi')
                ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') bln, count(*) n, sum(status = 'dikecualikan') dikecualikan")
                ->groupBy('bln')->orderByDesc('bln')->limit(6)->get() : collect(),
            'nama' => User::pluck('name', 'id'),
        ]);
    }

    public function putuskan(Request $request, MagangPengelola $pengelola)
    {
        $data = $request->validate([
            'keputusan' => ['required', Rule::in(['setujui', 'tolak', 'cabut'])],
            'catatan' => 'nullable|string|max:500',
        ]);
        try {
            DivisiMagang::putuskan($pengelola, $data['keputusan'], $data['catatan'] ?? null, $request->boolean('kabari', true));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
        $pengelola->loadMissing('user');

        return back()->with('success', 'Admin magang ' . ($pengelola->user->name ?? '') . ': ' . MagangPengelola::STATUS[$pengelola->status][0] . '.');
    }
}

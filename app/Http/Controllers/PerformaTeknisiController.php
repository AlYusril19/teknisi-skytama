<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Performa\DisiplinTeknisi;
use App\Services\Performa\PerformaTeknisi;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** Analisis performa pengerjaan teknisi (izin performa.lihat, hanya baca). Lihat docs/RANCANGAN-PERFORMA.md. */
class PerformaTeknisiController extends Controller
{
    private const PER_HALAMAN = 15;

    public function index(Request $request)
    {
        $filter = PerformaTeknisi::filter($request->query());
        $hasil = PerformaTeknisi::hasil($filter);
        $arsip = $request->boolean('arsip');
        $bersama = PerformaTeknisi::akunBersama();
        $disiplin = DisiplinTeknisi::hasil($filter['periode']);
        $tampil = collect($hasil['orang'])->reject(fn ($o) => $o['bersama'] || (! $o['aktif'] && ! $arsip));

        return view('admin.performa.index', [
            'filter' => $filter, 'hasil' => $hasil, 'arsip' => $arsip,
            'dinilai' => $tampil->where('dinilai', true), 'kurang' => $tampil->where('dinilai', false),
            'jumlahArsip' => collect($hasil['orang'])->where('aktif', false)->where('bersama', false)->count(),
            'disiplin' => $disiplin, 'orangDisiplin' => collect($disiplin['orang'])->reject(fn ($o) => ! $o['aktif'] && ! $arsip),
            'atur' => PerformaTeknisi::pengaturan(), 'bersama' => $bersama,
            'akun' => User::whereIn('id', array_merge(array_keys($hasil['orang']), $bersama))->orderBy('name')->get(['id', 'name', 'status']),
        ]);
    }

    public function show(Request $request, int $user)
    {
        $filter = PerformaTeknisi::filter($request->query());
        $hasil = PerformaTeknisi::hasil($filter);
        $orang = $hasil['orang'][$user] ?? null;
        abort_if(! $orang || $orang['bersama'], 404);

        $milik = array_values(array_filter($hasil['baris'], fn ($b) => isset($b['porsi'][$user])));
        usort($milik, fn ($a, $b) => [$b['tanggal'], $b['id']] <=> [$a['tanggal'], $a['id']]);
        $hal = max(1, (int) $request->query('page', 1));
        $baris = array_map(fn ($b) => $b + ['kembar' => PerformaTeknisi::kembar($b, $hasil['baris'], $user)],
            array_slice($milik, ($hal - 1) * self::PER_HALAMAN, self::PER_HALAMAN));

        return view('admin.performa.show', [
            'filter' => $filter, 'hasil' => $hasil, 'uid' => $user, 'orang' => $orang,
            'disiplin' => DisiplinTeknisi::hasil($filter['periode'])['orang'][$user] ?? null,
            'jenis' => collect($milik)->groupBy('jenis')->map(fn ($m) => ['jumlah' => $m->count(), 'median' => PerformaTeknisi::median($m->pluck('menit')->all())]),
            'laporan' => (new LengthAwarePaginator($baris, count($milik), self::PER_HALAMAN, $hal, ['path' => $request->url()]))->appends($filter),
        ]);
    }

    public function simpanPengaturan(Request $request)
    {
        $data = $request->validate([
            'performa_kabel_min_meter' => 'required|integer|min:1|max:500',
            'performa_min_laporan' => 'required|integer|min:3|max:100',
            'performa_yakin_persen' => 'required|integer|min:70|max:99',
            'akun_bersama' => 'nullable|array|max:50',
            'akun_bersama.*' => 'integer|min:1',
        ], [], ['performa_kabel_min_meter' => 'batas tarik kabel', 'performa_min_laporan' => 'laporan minimal', 'performa_yakin_persen' => 'keyakinan minimal']);
        // "0" = sengaja tidak ada akun bersama; kosong = bawaan (akun bernama "Magang")
        $data['performa_akun_bersama'] = implode(',', array_unique($data['akun_bersama'] ?? [])) ?: '0';
        PerformaTeknisi::simpanPengaturan($data, session('user_id'));

        return redirect()->route('performa.index')->with('success', 'Pengaturan performa teknisi disimpan.');
    }
}

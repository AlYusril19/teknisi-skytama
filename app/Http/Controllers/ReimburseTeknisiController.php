<?php

namespace App\Http\Controllers;

use App\Models\Reimburse;
use App\Models\RekeningBank;
use App\Models\RekeningUser;
use App\Models\User;
use App\Services\KendaraanLaporan;
use App\Services\KeputusanReimburse;
use App\Services\KomentarReimburse;
use App\Services\PencairanReimburseLayanan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Klaim reimburse per teknisi (admin berizin reimburse):
 * - rekap: tiap teknisi dengan total menunggu persetujuan & total siap dicairkan;
 * - detail satu teknisi: setujui / tolak (dengan alasan) banyak pengajuan sekaligus,
 *   lalu cairkan seluruh klaim yang disetujui dalam satu pencairan (PencairanReimburseLayanan).
 */
class ReimburseTeknisiController extends Controller
{
    public function index(Request $request)
    {
        $siap = "status = 'disetujui' and pencairan_id is null";
        $rekap = Reimburse::query()
            ->where(fn ($q) => $q->where('status', 'diajukan')->orWhere(fn ($q) => $q->where('status', 'disetujui')->whereNull('pencairan_id')))
            ->groupBy('user_id')
            ->selectRaw("user_id,
                sum(case when status = 'diajukan' then 1 else 0 end) as jumlah_menunggu,
                sum(case when status = 'diajukan' then nominal else 0 end) as total_menunggu,
                sum(case when {$siap} then 1 else 0 end) as jumlah_siap,
                sum(case when {$siap} then coalesce(nominal_disetujui, nominal) else 0 end) as total_siap,
                max(created_at) as terakhir")
            ->get();
        $nama = User::whereIn('id', $rekap->pluck('user_id')->map(fn ($id) => (int) $id))->pluck('name', 'id');
        $rekap = $rekap->sortByDesc(fn ($b) => [(int) ($b->jumlah_menunggu > 0), (float) $b->total_menunggu + (float) $b->total_siap])->values();

        return view('admin.reimburse_teknisi_index', compact('rekap', 'nama'));
    }

    public function show(int $user)
    {
        $dasar = fn () => Reimburse::with(['kendaraan', 'laporan'])->where('user_id', (string) $user);
        $menunggu = $dasar()->where('status', 'diajukan')->orderBy('tanggal_beli')->orderBy('id')->get();
        $siap = $dasar()->where('status', 'disetujui')->whereNull('pencairan_id')->orderBy('tanggal_beli')->orderBy('id')->get();
        $riwayat = $dasar()->with('pencairan')->whereIn('status', ['ditolak', 'dicairkan'])->latest('id')->limit(30)->get();
        abort_if($menunggu->isEmpty() && $siap->isEmpty() && $riwayat->isEmpty() && ! User::whereKey($user)->exists(), 404);

        $semuaId = $menunggu->pluck('id')->merge($siap->pluck('id'))->merge($riwayat->pluck('id'))->all();

        return view('admin.reimburse_teknisi_show', [
            'userId' => $user,
            'namaTeknisi' => User::whereKey($user)->value('name') ?? ('User #' . $user),
            'menunggu' => $menunggu,
            'siap' => $siap,
            'riwayat' => $riwayat,
            'rekening' => RekeningUser::milik($user),
            'rekeningSumber' => RekeningBank::aktif()->urut()->get(),
            'belumDibaca' => KomentarReimburse::belumDibaca($semuaId),
            'periode' => now()->format('Y-m'),
        ]);
    }

    /** Setujui / tolak beberapa pengajuan "diajukan" milik satu teknisi sekaligus. */
    public function putuskan(Request $request, int $user)
    {
        $data = $request->validate([
            'aksi' => 'required|in:setujui,tolak',
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
            'nominal' => 'nullable|array',
            'nominal.*' => 'nullable|numeric|min:0|max:' . KendaraanLaporan::MAKS_REIMBURSE,
            'catatan_admin' => [Rule::requiredIf(fn () => $request->input('aksi') === 'tolak'), 'nullable', 'string', 'max:255'],
        ], [
            'ids.required' => 'Pilih minimal satu pengajuan.',
            'catatan_admin.required' => 'Isi alasan penolakan agar teknisi tahu yang harus diperbaiki.',
        ]);

        $setuju = $data['aksi'] === 'setujui';
        $hasil = DB::transaction(function () use ($data, $user, $setuju) {
            $daftar = Reimburse::where('user_id', (string) $user)->whereIn('id', $data['ids'])->where('status', 'diajukan')
                ->lockForUpdate()->orderBy('id')->get();
            foreach ($daftar as $r) {
                KeputusanReimburse::putuskan($r, $data['aksi'], $setuju ? ($data['nominal'][$r->id] ?? null) : null, $data['catatan_admin'] ?? null);
            }

            return $daftar;
        });

        if ($hasil->isEmpty()) {
            return back()->with('error', 'Tidak ada pengajuan yang bisa diproses (mungkin sudah diproses admin lain). Muat ulang halaman.');
        }

        $total = $setuju ? PencairanReimburseLayanan::total($hasil) : (float) $hasil->sum('nominal');
        $ringkas = $hasil->count() . ' pengajuan ' . ($setuju ? 'disetujui' : 'ditolak') . ' (' . formatRupiah($total) . ')';
        $isi = $setuju
            ? $ringkas . (filled($data['catatan_admin'] ?? null) ? '. Catatan: ' . $data['catatan_admin'] : '.') . ' Akan dicairkan admin.'
            : $ringkas . '. Alasan: ' . $data['catatan_admin'] . '. Perbaiki lalu ajukan ulang di menu Reimburse BBM.';
        KeputusanReimburse::kabariRingkas($user, $setuju ? '✅ Reimburse BBM disetujui' : '❌ Reimburse BBM ditolak', $isi);

        $dilewati = count(array_unique($data['ids'])) - $hasil->count();

        return back()->with('success', ucfirst($ringkas) . '.' . ($dilewati > 0 ? " {$dilewati} pengajuan dilewati karena sudah diproses." : ''));
    }
}

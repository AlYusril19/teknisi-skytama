<?php

namespace App\Http\Controllers;

use App\Models\Reimburse;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Reimburse BBM teknisi: admin menyetujui / menolak nota yang diunggah teknisi,
 * baik dari laporan kerja (kendaraan mandiri) maupun pengajuan sendiri (menu Reimburse BBM, kendaraan kantor/mandiri).
 * Alasan penolakan & keputusan tercatat di komentar pengajuan dan dikabarkan ke teknisi lewat Telegram.
 */
class ReimburseController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status', 'diajukan');
        $query = Reimburse::with(['laporan', 'kendaraan', 'pencairan'])->latest();
        if (array_key_exists($status, Reimburse::STATUS)) {
            $query->where('status', $status);
        }
        if ($request->filled('bulan')) {
            [$th, $bl] = array_pad(explode('-', $request->bulan), 2, null);
            if ($th && $bl) {
                $query->whereYear('created_at', (int) $th)->whereMonth('created_at', (int) $bl);
            }
        }
        $reimburse = $query->paginate(20)->withQueryString();
        $nama = User::whereIn('id', $reimburse->pluck('user_id')->unique())->pluck('name', 'id');
        $belumDibaca = \App\Services\KomentarReimburse::belumDibaca($reimburse->pluck('id')->all());
        $rekap = Reimburse::selectRaw('status, count(*) as jumlah, sum(coalesce(nominal_disetujui, nominal)) as total')
            ->groupBy('status')->get()->keyBy('status');

        return view('admin.admin_reimburse_index', compact('reimburse', 'nama', 'status', 'rekap', 'belumDibaca'));
    }

    public function update(Request $request, Reimburse $reimburse)
    {
        $data = $request->validate([
            'aksi' => 'required|in:setujui,tolak,batal',
            'nominal_disetujui' => 'nullable|numeric|min:0|max:' . \App\Services\KendaraanLaporan::MAKS_REIMBURSE,
            'catatan_admin' => 'nullable|string|max:255',
        ]);

        if ($reimburse->status === 'dicairkan') { // sudah ditransfer: koreksi lewat Batalkan pencairan
            return back()->with('error', 'Reimburse ini sudah dicairkan. Batalkan pencairannya dulu di menu Pencairan Reimburse.');
        }
        if ($data['aksi'] === 'batal') {
            $reimburse->update([
                'status' => 'diajukan', 'nominal_disetujui' => null, 'catatan_admin' => null,
                'diproses_oleh' => null, 'diproses_pada' => null,
            ]);

            \App\Services\KomentarReimburse::tambah($reimburse, 'Keputusan dibatalkan admin, pengajuan diperiksa ulang.');

            return back()->with('success', 'Reimburse dikembalikan ke status diajukan.');
        }
        if ($data['aksi'] === 'tolak' && blank($data['catatan_admin'] ?? null)) {
            return back()->with('error', 'Isi catatan alasan penolakan agar teknisi tahu yang harus diperbaiki.');
        }
        if ($reimburse->status !== 'diajukan') {
            return back()->with('error', 'Reimburse ini sudah diproses. Batalkan keputusan dulu bila ingin mengubah.');
        }

        $reimburse->update([
            'status' => $data['aksi'] === 'setujui' ? 'disetujui' : 'ditolak',
            'nominal_disetujui' => $data['aksi'] === 'setujui' ? ($data['nominal_disetujui'] ?? $reimburse->nominal) : null,
            'catatan_admin' => $data['catatan_admin'] ?? null,
            'diproses_oleh' => session('user_name'),
            'diproses_pada' => now(),
        ]);

        // keputusan + alasan tercatat di komentar pengajuan, teknisi dikabari lewat Telegram
        $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
        $isi = $data['aksi'] === 'setujui'
            ? 'Disetujui ' . $rp($reimburse->nominal_disetujui) . (filled($data['catatan_admin'] ?? null) ? '. Catatan: ' . $data['catatan_admin'] : '.')
            : 'Ditolak. Alasan: ' . $data['catatan_admin'];
        \App\Services\KomentarReimburse::tambah($reimburse, $isi);
        \App\Services\KomentarReimburse::kabari($reimburse->load('kendaraan'), $data['aksi'] === 'setujui' ? '✅ Reimburse BBM disetujui' : '❌ Reimburse BBM ditolak', $isi);

        return back()->with('success', 'Reimburse ' . ($data['aksi'] === 'setujui' ? 'disetujui' : 'ditolak') . '.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WorkOrderCatatan;
use App\Services\DisiplinWorkOrder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** Catatan disiplin & garansi teknisi (mengurangi KPI): daftar, pengajuan pengecualian, keputusan admin. */
class KpiCatatanController extends Controller
{
    public function index(Request $request)
    {
        if (! DisiplinWorkOrder::siap()) {
            return redirect()->route('kpi.index')->with('error', 'Fitur catatan disiplin belum dimigrasi (php artisan migrate).');
        }
        $status = $request->query('status');
        $bulan = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('bulan')) ? $request->query('bulan') : null;
        $q = WorkOrderCatatan::with(['workOrder', 'referensi', 'user'])
            ->when(isset(WorkOrderCatatan::STATUS[$status]), fn ($x) => $x->where('status', $status))
            ->when(isset(WorkOrderCatatan::JENIS[$request->query('jenis')]), fn ($x) => $x->where('jenis', $request->query('jenis')))
            ->when((int) $request->query('user_id'), fn ($x) => $x->where('user_id', (int) $request->query('user_id')))
            ->when($bulan, fn ($x) => $x->whereBetween('created_at', [Carbon::parse($bulan . '-01')->startOfMonth(), Carbon::parse($bulan . '-01')->endOfMonth()]))
            ->orderByRaw("status = 'diajukan' desc")->orderByDesc('id');

        return view('admin.kpi.catatan', [
            'daftar' => $q->paginate(30)->withQueryString(),
            'jumlah' => WorkOrderCatatan::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status'),
            'pengguna' => User::whereIn('id', WorkOrderCatatan::distinct()->pluck('user_id'))->orderBy('name')->pluck('name', 'id'),
            'nama' => User::pluck('name', 'id'),
        ]);
    }

    public function putuskan(Request $request, WorkOrderCatatan $catatan)
    {
        $data = $request->validate([
            'keputusan' => ['required', Rule::in(['kecualikan', 'tetap'])],
            'catatan' => 'nullable|string|max:500',
        ]);
        try {
            DisiplinWorkOrder::putuskan($catatan, $data['keputusan'] === 'kecualikan', $data['catatan'] ?? null, $request->boolean('kabari'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $catatan->label() . ' · ' . ($catatan->workOrder->nomor ?? '') . ($data['keputusan'] === 'kecualikan' ? ' dikecualikan (tidak mengurangi KPI).' : ' tetap mengurangi KPI.')
            . ' Hitung ulang KPI periode draf agar nilainya ikut berubah.');
    }
}

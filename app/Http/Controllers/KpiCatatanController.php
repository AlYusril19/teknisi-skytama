<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WorkOrderCatatan;
use App\Services\DisiplinWorkOrder;
use App\Services\DivisiMagang;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Catatan disiplin & garansi teknisi (mengurangi KPI): daftar, pengajuan pengecualian, keputusan admin.
 * Rute magang-kpi.catatan* = Divisi Magang (hanya anggota magang, diputus admin magang); rute kpi.catatan* = Skytama (tanpa anggota magang).
 */
class KpiCatatanController extends Controller
{
    public function index(Request $request)
    {
        if (! DisiplinWorkOrder::siap()) {
            return redirect()->route('kpi.index')->with('error', 'Fitur catatan disiplin belum dimigrasi (php artisan migrate).');
        }
        $lingkup = $this->lingkup($request);
        $uids = DivisiMagang::saring(WorkOrderCatatan::distinct()->pluck('user_id'), $lingkup);
        $status = $request->query('status');
        $bulan = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('bulan')) ? $request->query('bulan') : null;
        $q = WorkOrderCatatan::with(['workOrder', 'referensi', 'user'])->whereIn('user_id', $uids)
            ->when(isset(WorkOrderCatatan::STATUS[$status]), fn ($x) => $x->where('status', $status))
            ->when(isset(WorkOrderCatatan::JENIS[$request->query('jenis')]), fn ($x) => $x->where('jenis', $request->query('jenis')))
            ->when((int) $request->query('user_id'), fn ($x) => $x->where('user_id', (int) $request->query('user_id')))
            ->when($bulan, fn ($x) => $x->whereBetween('created_at', [Carbon::parse($bulan . '-01')->startOfMonth(), Carbon::parse($bulan . '-01')->endOfMonth()]))
            ->orderByRaw("status = 'diajukan' desc")->orderByDesc('id');

        return view('admin.kpi.catatan', [
            'daftar' => $q->paginate(30)->withQueryString(),
            'jumlah' => WorkOrderCatatan::whereIn('user_id', $uids)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status'),
            'pengguna' => User::whereIn('id', $uids)->orderBy('name')->pluck('name', 'id'),
            'nama' => User::pluck('name', 'id'),
            'rpc' => $lingkup === 'magang' ? 'magang-kpi.catatan' : 'kpi.catatan',
            'magang' => $lingkup === 'magang',
        ]);
    }

    public function putuskan(Request $request, WorkOrderCatatan $catatan)
    {
        abort_unless(DivisiMagang::dalamLingkup($catatan->user_id, $this->lingkup($request)), 403);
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

    private function lingkup(Request $request): string
    {
        return $request->routeIs('magang-kpi.catatan*') ? 'magang' : 'skytama';
    }
}

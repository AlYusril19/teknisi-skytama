<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WorkOrder;
use App\Services\AlurWorkOrder;
use App\Services\PrioritasWorkOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Work order di portal teknisi.
 * - Tersedia: WO yang belum diambil → siapa saja boleh Ambil.
 * - Berjalan milik orang lain → boleh Gabung (ikut membantu).
 * - Mulai / tunda / selesai hanya oleh teknisi yang sudah ikut di WO tersebut.
 */
class TugasTeknisiController extends Controller
{
    public function index()
    {
        $userId = session('user_id');
        $dasar = fn () => WorkOrder::with(['jenis', 'pelanggan', 'penugasan']);

        // urutan: urgen → gangguan massal (peringkat blok) → diutamakan → prioritas → urutan masuk
        $tersedia = PrioritasWorkOrder::urutkan($dasar()->where('status', 'baru')->whereDoesntHave('penugasan'))->get();
        $saya = $dasar()->untukTeknisi($userId)->whereIn('status', WorkOrder::AKTIF)
            ->orderByRaw("FIELD(status, 'dikerjakan', 'ditugaskan', 'tertunda', 'baru')")->orderByRaw('jadwal IS NULL, jadwal')->get();
        $lain = PrioritasWorkOrder::urutkan($dasar()->whereIn('status', ['ditugaskan', 'dikerjakan', 'tertunda'])
            ->whereDoesntHave('penugasan', fn ($q) => $q->where('user_id', $userId)))->get();
        $selesai = $dasar()->untukTeknisi($userId)->whereIn('status', ['selesai', 'dibatalkan'])->orderByDesc('updated_at')->limit(20)->get();
        $nama = User::whereIn('id', $lain->flatMap(fn ($w) => $w->penugasan->pluck('user_id'))->unique())->pluck('name', 'id');

        return view('teknisi.tugas_index', compact('tersedia', 'saya', 'lain', 'selesai', 'nama'));
    }

    public function show(WorkOrder $workOrder)
    {
        $workOrder->load(['jenis', 'penugasan', 'log', 'laporan', 'pelanggan', 'tiket']);
        try {
            $workOrder->load('jadwalUlang');
        } catch (\Throwable $e) {
            $workOrder->setRelation('jadwalUlang', collect()); // tabel belum dimigrasi
        }
        $ikut = $workOrder->ditugaskanKe(session('user_id'));
        // WO yang masih berjalan boleh dilihat semua teknisi (untuk diambil / gabung); yang sudah selesai hanya pesertanya
        abort_unless($ikut || in_array($workOrder->status, WorkOrder::AKTIF, true), 404);
        $nama = User::whereIn('id', $workOrder->penugasan->pluck('user_id'))->pluck('name', 'id');

        return view('teknisi.tugas_show', ['wo' => $workOrder, 'nama' => $nama, 'ikut' => $ikut]);
    }

    public function ambil(WorkOrder $workOrder)
    {
        try {
            AlurWorkOrder::ambil($workOrder, (int) session('user_id'));
        } catch (InvalidArgumentException $e) {
            return redirect()->route('tugas.show', $workOrder->id)->with('error', $e->getMessage());
        }

        return redirect()->route('tugas.show', $workOrder->id)->with('success', 'Work order ' . $workOrder->nomor . ' Anda ambil. Tekan "Mulai kerjakan" saat tiba di lokasi.');
    }

    public function gabung(WorkOrder $workOrder)
    {
        try {
            AlurWorkOrder::gabung($workOrder, (int) session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('tugas.show', $workOrder->id)->with('success', 'Anda ikut di ' . $workOrder->nomor . '.');
    }

    /** Pelanggan tidak di rumah: jadwal ulang dengan alasan + foto bukti (wajib). Tidak mengurangi KPI tepat jadwal. */
    public function jadwalUlang(Request $request, WorkOrder $workOrder)
    {
        $workOrder->load('penugasan');
        abort_unless($workOrder->ditugaskanKe(session('user_id')), 404);
        $data = $request->validate([
            'alasan' => 'required|string|max:500',
            'jadwal_baru' => 'required|date|after:now',
            'foto' => 'required|image|mimes:jpeg,png,jpg|max:5120',
        ], [
            'foto.required' => 'Foto bukti wajib (mis. foto depan rumah pelanggan).',
            'jadwal_baru.after' => 'Jadwal baru harus di masa depan.',
        ], ['jadwal_baru' => 'jadwal baru']);

        $maks = (int) \App\Services\Kpi\PengaturanKpi::get('kpi_maks_jadwal_ulang');
        if (\App\Models\WorkOrderJadwalUlang::where('work_order_id', $workOrder->id)->count() >= $maks) {
            return back()->withInput()->with('error', 'Batas jadwal ulang oleh teknisi (' . $maks . ' kali) sudah tercapai. Hubungi admin untuk mengubah jadwal.');
        }
        $path = $request->file('foto')->store('jadwal_ulang', 'public');
        try {
            AlurWorkOrder::jadwalUlang($workOrder, $data['alasan'], $path, Carbon::parse($data['jadwal_baru']));
        } catch (InvalidArgumentException $e) {
            try {
                Storage::disk('public')->delete($path);
            } catch (\Throwable $x) {
                Log::info('Hapus foto jadwal ulang gagal: ' . $x->getMessage());
            }

            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('tugas.show', $workOrder->id)->with('success', 'Dijadwalkan ulang ke ' . Carbon::parse($data['jadwal_baru'])->format('d-m-Y H:i')
            . '. Admin sudah dikabari. Tekan "Mulai kerjakan" saat kembali ke lokasi.');
    }

    public function aksi(Request $request, WorkOrder $workOrder)
    {
        $workOrder->load('penugasan');
        abort_unless($workOrder->ditugaskanKe(session('user_id')), 404);
        $data = $request->validate([
            'aksi' => ['required', Rule::in(array_keys(AlurWorkOrder::AKSI_TEKNISI))],
            'catatan' => 'nullable|string|max:2000',
        ]);

        try {
            AlurWorkOrder::aksiTeknisi($workOrder, $data['aksi'], $data['catatan'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $pesan = [
            'mulai' => 'Pekerjaan dimulai.',
            'tunda' => 'Pekerjaan ditunda.',
            'selesai' => 'Pekerjaan selesai. Lanjutkan dengan membuat laporan kerja.',
        ][$data['aksi']];
        if ($data['aksi'] === 'selesai' && $workOrder->fresh()->laporan_kerja_id) {
            $pesan = 'Pekerjaan selesai. Draf laporan kerja sudah dibuat: periksa, lengkapi barang/foto, lalu kirim.';
        }

        return redirect()->route('tugas.show', $workOrder->id)->with('success', $pesan);
    }
}

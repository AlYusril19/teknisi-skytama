<?php

namespace App\Http\Controllers;

use App\Models\KpiNilai;
use App\Models\KpiPeriode;
use App\Models\WorkOrderTeknisi;
use App\Services\Audit;
use App\Services\Kpi\HitungKpi;
use App\Services\Kpi\PengaturanKpi;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * KPI (admin, izin gaji): pengaturan bawaan, hitung draf per bulan, koreksi, kunci, porsi kerja tim. Skema: KpiSkemaController.
 * Rute magang-kpi.* (Divisi Magang, admin magang): hanya periode KPI magang (nilai saja, tanpa rupiah).
 */
class KpiController extends Controller
{
    public function index(Request $request)
    {
        $divisi = $this->divisi($request);

        return view('admin.kpi.index', [
            'periode' => KpiPeriode::withCount('nilai')->withSum('nilai', 'insentif')
                ->when(\App\Services\DivisiMagang::siap(), fn ($q) => $q->where('divisi', $divisi))->orderByDesc('periode')->paginate(24),
            'rp' => $this->rp($request),
            'magang' => $divisi === 'magang',
            'usulan' => now()->day <= 10 ? now()->subMonthNoOverflow()->format('Y-m') : now()->format('Y-m'),
            'rupiah' => (int) PengaturanKpi::get('kpi_rupiah_per_poin'),
            'mulai' => PengaturanKpi::get('kpi_mulai_periode'),
        ]);
    }

    public function hitung(Request $request)
    {
        $data = $request->validate(['periode' => 'required|string|size:7']);
        try {
            $kp = HitungKpi::hitung($data['periode'], session('user_id'), $this->divisi($request));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
        Audit::catat('kpi.hitung', $kp, null, ($this->divisi($request) === 'magang' ? '[Magang] ' : '') . $kp->periode . ' dihitung: ' . $kp->nilai()->count() . ' pengguna dinilai');

        return redirect()->route($this->rp($request) . '.show', $kp->id)->with('success', 'KPI ' . $kp->label() . ' dihitung. Periksa, koreksi bila perlu, lalu kunci.');
    }

    public function show(Request $request, KpiPeriode $kpi)
    {
        $this->cocok($request, $kpi);
        $kpi->load('nilai');

        return view('admin.kpi.show', ['kp' => $kpi, 'ajuanMenunggu' => \App\Services\PengajuanWo::menungguPeriode($kpi->periode), 'rp' => $this->rp($request), 'magang' => $this->divisi($request) === 'magang']);
    }

    public function kunci(Request $request, KpiPeriode $kpi)
    {
        $this->cocok($request, $kpi);
        try {
            HitungKpi::kunci($kpi, session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Periode ' . $kpi->label() . ' dikunci. ' . ($this->divisi($request) === 'magang' ? 'Nilai KPI magang final.' : 'Insentif KPI final.'));
    }

    public function koreksi(Request $request, KpiNilai $nilai)
    {
        $this->cocok($request, $nilai->periode);
        $data = $request->validate([
            'koreksi' => 'nullable|numeric|min:0|max:1000',
            'koreksi_alasan' => 'nullable|string|max:500',
        ]);
        try {
            HitungKpi::koreksi($nilai, isset($data['koreksi']) ? (float) $data['koreksi'] : null, $data['koreksi_alasan'] ?? null, session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return back()->with('success', 'Nilai ' . $nilai->nama . ' diperbarui. Yang bersangkutan sudah dikabari lewat Telegram.');
    }

    public function porsi(Request $request, WorkOrderTeknisi $penugasan)
    {
        $data = $request->validate([
            'porsi' => 'nullable|numeric|min:0|max:100',
            'porsi_alasan' => 'nullable|string|max:500',
        ]);
        try {
            HitungKpi::aturPorsi($penugasan, isset($data['porsi']) ? (float) $data['porsi'] : null, $data['porsi_alasan'] ?? null, session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Porsi KPI diperbarui. Berlaku saat KPI periode itu dihitung (ulang).');
    }

    private function divisi(Request $request): string
    {
        return $request->routeIs('magang-kpi.*') ? 'magang' : 'skytama';
    }

    private function rp(Request $request): string
    {
        return $this->divisi($request) === 'magang' ? 'magang-kpi' : 'kpi';
    }

    /** Periode harus milik divisi halaman ini (admin magang tidak membuka KPI Skytama, dan sebaliknya). */
    private function cocok(Request $request, ?KpiPeriode $kp): void
    {
        abort_unless($kp && ($kp->divisi ?? 'skytama') === $this->divisi($request), 404);
    }

    public function pengaturan()
    {
        return view('admin.kpi.pengaturan', ['p' => PengaturanKpi::semua(), 'label' => PengaturanKpi::LABEL]);
    }

    public function simpanPengaturan(Request $request)
    {
        $aturan = PengaturanKpi::ATURAN_KHUSUS;
        foreach (array_keys(PengaturanKpi::DEFAULTS) as $k) {
            $aturan[$k] ??= ['required', 'numeric', 'min:0', 'max:100000000'];
        }
        if (is_array($request->input('kpi_kantor_hari'))) { // dari checkbox
            $request->merge(['kpi_kantor_hari' => implode(',', array_map('intval', $request->input('kpi_kantor_hari')))]);
        }
        $data = $request->validate($aturan, [], PengaturanKpi::LABEL);
        $lama = PengaturanKpi::semua();
        PengaturanKpi::simpan($data, session('user_id'));
        if (isset($data['kpi_tutup_otomatis_aktif'])) {
            \App\Services\TutupOtomatis::saklarBerubah((string) $data['kpi_tutup_otomatis_aktif']);
        }
        $berubah = array_diff_assoc(array_map('strval', array_map(fn ($v) => $v ?? '', $data)), array_map(fn ($v) => (string) ($v ?? ''), array_intersect_key($lama, $data)));
        if ($berubah) {
            Audit::catat('kpi.pengaturan', 'Pengaturan', null, 'Pengaturan KPI diubah: ' . implode(', ', array_keys($berubah)),
                array_intersect_key($lama, $berubah), $berubah);
        }

        return back()->with('success', 'Pengaturan KPI disimpan. Berlaku untuk periode draf saat dihitung ulang; periode terkunci tidak berubah.');
    }
}

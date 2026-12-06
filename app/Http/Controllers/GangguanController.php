<?php

namespace App\Http\Controllers;

use App\Models\GangguanJaringan;
use App\Models\GangguanPengecualian;
use App\Models\WorkOrder;
use App\Services\PantauJaringan;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Halaman operator: pelanggan / router yang down (dari pemantau MikroTik via Billing) dan tindakannya. */
class GangguanController extends Controller
{
    public function index(Request $request)
    {
        PantauJaringan::jalankanBilaPerlu(); // cadangan bila cron scheduler belum aktif
        $tab = $request->query('tab', 'perlu');
        $now = now();
        // perlu tindakan: belum ditindak dan tidak sedang menunggu jadwal tindak lanjut
        $perlu = fn ($q) => $q->where('status', 'down')->whereNull('tindakan')
            ->where(fn ($w) => $w->whereNull('jadwal_at')->orWhere('jadwal_at', '<=', $now));
        $dijadwal = fn ($q) => $q->where('status', 'down')->whereNull('tindakan')->where('jadwal_at', '>', $now);
        if ($tab === 'pengecualian') {
            return $this->pengecualian($request);
        }
        $q = GangguanJaringan::query()
            ->when($tab === 'perlu', $perlu)
            ->when($tab === 'jadwal', $dijadwal)
            ->when($tab === 'down', fn ($q) => $q->where('status', 'down'))
            ->when($request->filled('router'), fn ($q) => $q->where('router_nama', $request->query('router')))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('nama', 'like', '%' . $request->query('q') . '%')
                ->orWhere('customer_code', 'like', '%' . $request->query('q') . '%')->orWhere('pppoe', 'like', '%' . $request->query('q') . '%')))
            ->orderByRaw("CASE WHEN jenis = 'router' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN status = 'down' THEN 0 ELSE 1 END")
            ->orderBy($tab === 'semua' ? 'id' : 'down_at', $tab === 'semua' ? 'desc' : 'asc');

        return view('admin.fsm.gangguan_index', [
            'gangguan' => $q->with('tiket:id,nomor', 'workOrder:id,nomor')->paginate(50)->withQueryString(),
            'tab' => $tab,
            'jumlah' => $this->jumlah($perlu, $dijadwal),
            'perRouter' => GangguanJaringan::where('status', 'down')->where('jenis', 'pelanggan')
                ->selectRaw('router_nama, count(*) as jumlah, sum(tindakan is null and (jadwal_at is null or jadwal_at <= ?)) as belum', [$now])
                ->groupBy('router_nama')->orderByDesc('jumlah')->get(),
            'terakhir' => PantauJaringan::terakhir(),
            'woBerjalan' => WorkOrder::with('jenis')->whereIn('status', WorkOrder::AKTIF)->orderByDesc('id')->limit(100)->get(),
        ]);
    }

    private function jumlah(\Closure $perlu, \Closure $dijadwal): array
    {
        return [
            'perlu' => $perlu(GangguanJaringan::query())->count(),
            'jadwal' => $dijadwal(GangguanJaringan::query())->count(),
            'down' => GangguanJaringan::where('status', 'down')->count(),
            'pengecualian' => GangguanPengecualian::aktif()->count(),
        ];
    }

    /** Tab pengecualian di muka: pelanggan sengaja dimatikan / tidak di rumah sampai tanggal tertentu. */
    private function pengecualian(Request $request)
    {
        $now = now();
        $aktif = $request->query('lihat', 'aktif') === 'aktif';
        $q = GangguanPengecualian::query()
            ->when($aktif, fn ($q) => $q->whereNull('dicabut_at')->where(fn ($w) => $w->whereNull('sampai_at')->orWhere('sampai_at', '>=', $now)))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('customer_code', 'like', '%' . $request->query('q') . '%')
                ->orWhere('nama', 'like', '%' . $request->query('q') . '%')))
            ->orderByDesc('id');

        return view('admin.fsm.gangguan_pengecualian', [
            'daftar' => $q->paginate(50)->withQueryString(),
            'aktif' => $aktif,
            'tab' => 'pengecualian',
            'jumlah' => $this->jumlah(
                fn ($q) => $q->where('status', 'down')->whereNull('tindakan')->where(fn ($w) => $w->whereNull('jadwal_at')->orWhere('jadwal_at', '<=', $now)),
                fn ($q) => $q->where('status', 'down')->whereNull('tindakan')->where('jadwal_at', '>', $now)
            ),
            'terakhir' => PantauJaringan::terakhir(),
        ]);
    }

    public function tambahPengecualian(Request $request)
    {
        $data = $request->validate([
            'customer_code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/'],
            'jenis' => 'required|in:' . implode(',', array_keys(GangguanPengecualian::JENIS)),
            'alasan' => 'required|string|max:500',
            'mulai_at' => 'nullable|date',
            'sampai_at' => 'nullable|date|after:now|before:' . now()->addDays(91)->toDateString(),
        ], [], ['customer_code' => 'kode pelanggan', 'sampai_at' => 'sampai', 'mulai_at' => 'mulai']);
        try {
            $p = PantauJaringan::tambahPengecualian($data);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pengecualian ' . $p->customer_code . ' disimpan: pemantau tidak mencatat gangguan pelanggan ini selama berlaku.');
    }

    public function cabutPengecualian(GangguanPengecualian $pengecualian)
    {
        try {
            PantauJaringan::cabutPengecualian($pengecualian);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pengecualian ' . $pengecualian->customer_code . ' dicabut. Bila masih down, pemantau akan mencatat gangguan baru.');
    }

    public function periksa()
    {
        $r = PantauJaringan::jalankan();
        if ($r['error']) {
            return back()->with('error', $r['error']);
        }

        if (! empty($r['basi'])) {
            return back()->with('error', 'Data monitoring Billing belum diperbarui (pemantauan Billing berhenti). Tidak ada gangguan yang dicatat / ditutup.');
        }

        return back()->with('success', "Diambil dari Billing: {$r['baru']} baru down, {$r['pulih']} pulih" . ($r['router_down'] ? ", {$r['router_down']} router down" : '')
            . (! empty($r['tidak_dipantau']) ? ", {$r['tidak_dipantau']} tidak dipantau Billing lagi (suspend / isolir)" : '')
            . (! empty($r['dilewati']) ? ", {$r['dilewati']} offline dikecualikan (suspend / profile / paket / pengecualian)" : '')
            . (! empty($r['berakhir']) ? ", {$r['berakhir']} pengecualian berakhir (dicatat ulang)" : '') . '.');
    }

    public function tindak(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|array|min:1|max:200',
            'id.*' => 'integer',
            'aksi' => 'required|in:bukan_gangguan,tautkan_wo,buat_tiket,sengaja,jadwalkan',
            'catatan' => 'nullable|string|max:500',
            'work_order_id' => 'nullable|integer',
            'sampai_at' => 'nullable|date',
            'jadwal_at' => 'nullable|required_if:aksi,jadwalkan|date',
        ], ['id.required' => 'Centang gangguan yang akan ditindak.', 'jadwal_at.required_if' => 'Isi tanggal & jam tindak lanjut.']);
        try {
            $n = PantauJaringan::tindak(GangguanJaringan::whereIn('id', $data['id'])->get(), $data['aksi'], $data);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $label = ['bukan_gangguan' => 'ditandai bukan gangguan', 'tautkan_wo' => 'ditautkan ke work order', 'buat_tiket' => 'dibuatkan tiket',
            'sengaja' => 'ditandai sengaja dimatikan', 'jadwalkan' => 'dijadwalkan tindak lanjut'][$data['aksi']];

        return back()->with('success', "{$n} gangguan {$label}.");
    }
}

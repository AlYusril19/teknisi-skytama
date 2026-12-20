<?php

namespace App\Http\Controllers\Nms;

use App\Http\Controllers\Controller;
use App\Nms\Grafik;
use App\Nms\Kuota;
use App\Nms\Models\InterfaceNms;
use App\Nms\Models\Kejadian;
use App\Nms\Models\Mitra;
use App\Nms\Models\Perangkat;
use App\Nms\Pengumpul;
use App\Nms\Probe\PengujiSnmp;
use App\Nms\Probe\ProbeMitra;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Mitra dedicated IP statis (PTP per VLAN): status, bandwidth VLAN, ping, kuota (hanya baca; VLAN manual butuh nms.kelola). */
class MitraController extends Controller
{
    private function nonaktif()
    {
        if (! Pengumpul::aktif()) {
            return response()->view('nms.nonaktif');
        }

        return ProbeMitra::aktif() ? null : response()->view('nms.mitra_nonaktif');
    }

    public function index(Request $request)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $f = $request->validate([
            'cari' => ['nullable', 'string', 'max:60'],
            'router' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:semua,masalah,down,tanpa_vlan,lama'],
            'urut' => ['nullable', 'in:status,trafik,hari,bulan,ping,nama'],
        ]);
        $status = $f['status'] ?? 'semua';
        $urut = $f['urut'] ?? 'status';

        $semua = Mitra::with('perangkat:id,nama', 'vlan:id,nama,alias')->get();
        $kuota = Kuota::hitung('nms_mitra', 'mitra_id');
        $bobot = ['down' => 0, 'peringatan' => 1, 'unknown' => 2, 'up' => 3];
        $baris = $semua
            ->when($status !== 'lama', fn ($c) => $c->where('di_billing', true))
            ->when($status === 'lama', fn ($c) => $c->where('di_billing', false))
            ->when($status === 'masalah', fn ($c) => $c->whereIn('status', ['down', 'peringatan']))
            ->when($status === 'down', fn ($c) => $c->where('status', 'down'))
            ->when($status === 'tanpa_vlan', fn ($c) => $c->whereNull('interface_id'))
            ->when($f['router'] ?? null, fn ($c, $r) => $c->where('perangkat_id', (int) $r))
            ->when(filled($f['cari'] ?? null), function ($c) use ($f) {
                $q = mb_strtolower($f['cari']);

                return $c->filter(fn ($m) => str_contains(mb_strtolower($m->pelanggan_nama . ' ' . $m->pelanggan_kode . ' ' . $m->layanan_no . ' ' . $m->ip . ' ' . $m->vlan?->nama . ' ' . $m->vlan?->alias), $q));
            })
            ->sortBy(fn ($m) => match ($urut) {
                'trafik' => -((float) $m->unduh_bps + (float) $m->unggah_bps),
                'hari' => -($kuota[$m->id]['hari'] ?? 0),
                'bulan' => -($kuota[$m->id]['bulan'] ?? 0),
                'ping' => -($m->ping_ms ?? ($m->status === 'down' ? 99999 : -1)),
                'nama' => mb_strtolower($m->namaTampil()),
                default => sprintf('%d-%s', $bobot[$m->status] ?? 2, mb_strtolower($m->namaTampil())),
            })
            ->values();

        $aktif = $semua->where('di_billing', true);

        return view('nms.mitra', [
            'baris' => $baris,
            'kuota' => $kuota,
            'f' => $f + ['status' => $status, 'urut' => $urut],
            'router' => Perangkat::whereIn('id', $semua->pluck('perangkat_id')->filter()->unique())->orderBy('nama')->get(['id', 'nama']),
            'ringkas' => [
                'total' => $aktif->count(),
                'up' => $aktif->where('status', 'up')->count(),
                'peringatan' => $aktif->where('status', 'peringatan')->count(),
                'down' => $aktif->where('status', 'down')->count(),
                'tanpa_vlan' => $aktif->whereNull('interface_id')->count(),
                'unduh' => $aktif->sum('unduh_bps'),
                'unggah' => $aktif->sum('unggah_bps'),
            ],
            'billingSiap' => app(\App\Nms\BillingNms::class)->siap(),
            'pingAktif' => (bool) config('nms.mitra.ping'),
        ]);
    }

    public function detail(Mitra $mitra)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $harian = DB::table('nms_mitra_rollup')->where('tingkat', 'hari')->where('mitra_id', $mitra->id)
            ->where('waktu', '>=', now()->subDays(31)->startOfDay())->orderByDesc('waktu')->get();
        $hariIni = DB::table('nms_mitra_sampel')->where('mitra_id', $mitra->id)->where('waktu', '>=', now()->startOfDay())
            ->selectRaw('COALESCE(SUM(byte_unduh), 0) as u, COALESCE(SUM(byte_unggah), 0) as g, MAX(unduh_bps) as mu, MAX(unggah_bps) as mg, AVG(ping_ms) as p, AVG(ping_loss) as l')->first();
        $kelola = punyaIzin('nms.kelola');

        return view('nms.mitra_detail', [
            'm' => $mitra->load('perangkat', 'vlan'),
            'harian' => $harian,
            'hariIni' => $hariIni,
            'kuota' => Kuota::hitung('nms_mitra', 'mitra_id', [$mitra->id])[$mitra->id] ?? ['hari' => 0, 'bulan' => 0],
            'rentang' => Grafik::RENTANG,
            'liveDetik' => (int) config('nms.mitra.live_detik', 300),
            'kejadian' => Kejadian::where('mitra_id', $mitra->id)->orderByDesc('mulai')->limit(20)->get(),
            'kelola' => $kelola,
            'routerPilihan' => $kelola ? Perangkat::whereIn('jenis', ['router_core', 'router_distribusi'])->orderBy('nama')->get(['id', 'nama']) : collect(),
            'interfacePilihan' => $kelola ? InterfaceNms::whereIn('perangkat_id', Perangkat::whereIn('jenis', ['router_core', 'router_distribusi'])->pluck('id'))
                ->orderBy('nama')->get(['id', 'perangkat_id', 'nama', 'alias'])->groupBy('perangkat_id')
                ->map(fn ($g) => $g->map(fn ($i) => ['id' => $i->id, 'n' => $i->nama, 'a' => $i->alias])->values()) : collect(),
        ]);
    }

    public function grafik(Request $request, Mitra $mitra, Grafik $grafik)
    {
        abort_unless(Pengumpul::aktif() && ProbeMitra::aktif(), 404);
        $rentang = $request->validate(['rentang' => ['nullable', 'in:' . implode(',', array_keys(Grafik::RENTANG))]])['rentang'] ?? '1h';

        return response()->json($grafik->seriMitra($mitra->id, $rentang));
    }

    /** Grafik live interface VLAN: satu GET SNMP (3 OID), dibatasi 1 permintaan per 2 detik per user per mitra. */
    public function live(Mitra $mitra, PengujiSnmp $snmp)
    {
        abort_unless(Pengumpul::aktif() && ProbeMitra::aktif(), 404);
        $vlan = $mitra->vlan;
        if (! $vlan || ! $vlan->if_index || ! $vlan->perangkat) {
            return response()->json(['pesan' => 'VLAN mitra belum diketahui.'], 409);
        }
        if (! Cache::add('nms:live-mitra:' . $mitra->id . ':' . session('user_id'), 1, 2)) {
            return response()->json(['pesan' => 'Terlalu cepat.'], 429);
        }
        try {
            $c = $snmp->counter($vlan->perangkat, (int) $vlan->if_index);
        } catch (\Throwable $e) {
            return response()->json(['pesan' => 'SNMP router tidak menjawab.'], 503);
        }
        if ((string) $c['nama'] !== $vlan->nama) {
            return response()->json(['pesan' => 'Urutan interface router berubah. Data live tersedia lagi setelah putaran pemantauan berikutnya.'], 409);
        }

        return response()->json(['waktu' => (int) floor(microtime(true) * 1000), 'unduh' => $c['out'], 'unggah' => $c['in']]);
    }

    /** Pilih VLAN manual (atau kembali otomatis lewat subnet). */
    public function ubahVlan(Request $request, Mitra $mitra)
    {
        $d = $request->validate([
            'otomatis' => ['nullable', 'boolean'],
            'interface_id' => ['nullable', 'required_unless:otomatis,1', 'integer', 'exists:nms_interface,id'],
        ]);
        if (! empty($d['otomatis'])) {
            $mitra->update(['vlan_manual' => false]); // dicocokkan ulang lewat subnet pada putaran berikutnya
        } else {
            $if = InterfaceNms::with('perangkat:id,jenis')->findOrFail($d['interface_id']);
            abort_unless(in_array($if->perangkat?->jenis, ['router_core', 'router_distribusi'], true), 422);
            $mitra->update(['vlan_manual' => true, 'perangkat_id' => $if->perangkat_id, 'interface_id' => $if->id, 'subnet' => null]);
        }
        Audit::catat('nms.mitra.vlan', $mitra, null, 'VLAN mitra NMS ' . $mitra->namaTampil() . ': '
            . (! empty($d['otomatis']) ? 'otomatis (subnet)' : 'manual interface #' . $mitra->interface_id));

        return redirect()->route('nms.mitra.detail', $mitra->id)->with('success', ! empty($d['otomatis'])
            ? 'VLAN dikembalikan ke otomatis (dicocokkan lewat subnet pada putaran berikutnya).' : 'VLAN mitra disimpan.');
    }
}

<?php

namespace App\Http\Controllers\Nms;

use App\Http\Controllers\Controller;
use App\Nms\Grafik;
use App\Nms\Models\Perangkat;
use App\Nms\Models\Pppoe;
use App\Nms\Pengumpul;
use App\Nms\Probe\PengujiSnmp;
use App\Nms\Probe\ProbePingPelanggan;
use App\Nms\Probe\ProbePppoe;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** NMS Tahap 2/3: bandwidth & ping kualitas per pelanggan PPPoE (hanya baca). */
class PppoeController extends Controller
{
    private function nonaktif()
    {
        if (! Pengumpul::aktif()) {
            return response()->view('nms.nonaktif');
        }

        return ProbePppoe::aktif() ? null : response()->view('nms.pppoe_nonaktif');
    }

    /** Kuota (byte) hari ini dari sampel mentah, dan bulan ini = rollup harian bulan berjalan + hari ini. */
    private function kuota(?array $ids = null): array
    {
        $hariIni = now()->startOfDay();
        $q = DB::table('nms_pppoe_sampel')->where('waktu', '>=', $hariIni)
            ->selectRaw('pppoe_id, COALESCE(SUM(byte_unduh), 0) as u, COALESCE(SUM(byte_unggah), 0) as g')->groupBy('pppoe_id');
        $ids !== null && $q->whereIn('pppoe_id', $ids);
        $hari = $q->get()->keyBy('pppoe_id');
        $q = DB::table('nms_pppoe_rollup')->where('tingkat', 'hari')->where('waktu', '>=', now()->startOfMonth())->where('waktu', '<', $hariIni)
            ->selectRaw('pppoe_id, SUM(byte_unduh) as u, SUM(byte_unggah) as g')->groupBy('pppoe_id');
        $ids !== null && $q->whereIn('pppoe_id', $ids);
        $bulan = $q->get()->keyBy('pppoe_id');

        $hasil = [];
        foreach ($hari->keys()->merge($bulan->keys())->unique() as $id) {
            $h = $hari->get($id);
            $b = $bulan->get($id);
            $hasil[$id] = [
                'hari' => (int) ($h->u ?? 0) + (int) ($h->g ?? 0),
                'bulan' => (int) ($h->u ?? 0) + (int) ($h->g ?? 0) + (int) ($b->u ?? 0) + (int) ($b->g ?? 0),
            ];
        }

        return $hasil;
    }

    public function index(Request $request)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $f = $request->validate([
            'cari' => ['nullable', 'string', 'max:60'],
            'router' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:online,offline,buruk,semua'],
            'urut' => ['nullable', 'in:trafik,hari,bulan,ping,nama'],
        ]);
        $status = $f['status'] ?? 'online';
        $urut = $f['urut'] ?? 'trafik';

        $semua = Pppoe::with('perangkat:id,nama')->get();
        $kuota = $this->kuota();
        $baris = $semua
            ->when($status === 'online', fn ($c) => $c->where('online', true))
            ->when($status === 'offline', fn ($c) => $c->where('online', false))
            ->when($status === 'buruk', fn ($c) => $c->where('online', true)->whereIn('kualitas', ['buruk', 'tak_balas']))
            ->when($f['router'] ?? null, fn ($c, $r) => $c->where('perangkat_id', (int) $r))
            ->when(filled($f['cari'] ?? null), function ($c) use ($f) {
                $q = mb_strtolower($f['cari']);

                return $c->filter(fn ($p) => str_contains(mb_strtolower($p->username . ' ' . $p->pelanggan_nama . ' ' . $p->pelanggan_kode . ' ' . $p->ip), $q));
            })
            ->sortByDesc(fn ($p) => match ($urut) {
                'hari' => $kuota[$p->id]['hari'] ?? 0,
                'bulan' => $kuota[$p->id]['bulan'] ?? 0,
                'ping' => $p->ping_ms ?? ($p->kualitas === 'tak_balas' ? 99999 : -1),
                'nama' => null,
                default => (float) $p->unduh_bps + (float) $p->unggah_bps,
            })
            ->when($urut === 'nama', fn ($c) => $c->sortBy(fn ($p) => mb_strtolower($p->namaTampil())))
            ->values();

        $halaman = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator($baris->forPage($halaman, 50)->values(), $baris->count(), 50, $halaman,
            ['path' => $request->url(), 'query' => $request->query()]);

        $online = $semua->where('online', true);

        return view('nms.pppoe', [
            'baris' => $paginator,
            'kuota' => $kuota,
            'f' => $f + ['status' => $status, 'urut' => $urut],
            'router' => Perangkat::whereIn('id', $semua->pluck('perangkat_id')->unique())->orderBy('nama')->get(['id', 'nama']),
            'ringkas' => [
                'online' => $online->count(),
                'total' => $semua->count(),
                'unduh' => $online->sum('unduh_bps'),
                'unggah' => $online->sum('unggah_bps'),
                'buruk' => $online->where('kualitas', 'buruk')->count(),
                'tak_balas' => $online->where('kualitas', 'tak_balas')->count(),
                'kuota_hari' => array_sum(array_column($kuota, 'hari')),
            ],
            'pingAktif' => ProbePingPelanggan::aktif(),
            'billingSiap' => app(\App\Nms\BillingNms::class)->siap(),
        ]);
    }

    public function detail(Pppoe $pppoe)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $harian = DB::table('nms_pppoe_rollup')->where('tingkat', 'hari')->where('pppoe_id', $pppoe->id)
            ->where('waktu', '>=', now()->subDays(31)->startOfDay())->orderByDesc('waktu')->get();
        $hariIni = DB::table('nms_pppoe_sampel')->where('pppoe_id', $pppoe->id)->where('waktu', '>=', now()->startOfDay())
            ->selectRaw('COALESCE(SUM(byte_unduh), 0) as u, COALESCE(SUM(byte_unggah), 0) as g, MAX(unduh_bps) as mu, MAX(unggah_bps) as mg, AVG(ping_ms) as p, AVG(ping_loss) as l')->first();

        return view('nms.pppoe_detail', [
            'p' => $pppoe->load('perangkat'),
            'harian' => $harian,
            'hariIni' => $hariIni,
            'kuota' => $this->kuota([$pppoe->id])[$pppoe->id] ?? ['hari' => 0, 'bulan' => 0],
            'rentang' => Grafik::RENTANG,
            'liveDetik' => (int) config('nms.pppoe.live_detik', 300),
        ]);
    }

    public function grafik(Request $request, Pppoe $pppoe, Grafik $grafik)
    {
        abort_unless(Pengumpul::aktif() && ProbePppoe::aktif(), 404);
        $rentang = $request->validate(['rentang' => ['nullable', 'in:' . implode(',', array_keys(Grafik::RENTANG))]])['rentang'] ?? '1h';

        return response()->json($grafik->seriPppoe($pppoe->id, $rentang));
    }

    /**
     * Grafik live: satu GET SNMP (3 OID) ke router untuk interface sesi ini. Dibatasi 1 permintaan per 2 detik per user
     * per pelanggan, dan halaman berhenti sendiri setelah nms.pppoe.live_detik.
     */
    public function live(Pppoe $pppoe, PengujiSnmp $snmp)
    {
        abort_unless(Pengumpul::aktif() && ProbePppoe::aktif(), 404);
        if (! $pppoe->online || ! $pppoe->if_index || ! $pppoe->perangkat) {
            return response()->json(['pesan' => 'Pelanggan sedang offline.'], 409);
        }
        if (! Cache::add('nms:live:' . $pppoe->id . ':' . session('user_id'), 1, 2)) {
            return response()->json(['pesan' => 'Terlalu cepat.'], 429);
        }
        try {
            $c = $snmp->counter($pppoe->perangkat, (int) $pppoe->if_index);
        } catch (\Throwable $e) {
            return response()->json(['pesan' => 'SNMP router tidak menjawab.'], 503);
        }
        if (mb_strtolower((string) $c['nama']) !== mb_strtolower('<pppoe-' . $pppoe->username . '>')) {
            return response()->json(['pesan' => 'Sesi tersambung ulang. Data live tersedia lagi setelah putaran pemantauan berikutnya.'], 409);
        }

        return response()->json(['waktu' => (int) floor(microtime(true) * 1000), 'unduh' => $c['out'], 'unggah' => $c['in']]);
    }
}

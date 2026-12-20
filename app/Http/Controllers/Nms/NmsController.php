<?php

namespace App\Http\Controllers\Nms;

use App\Http\Controllers\Controller;
use App\Nms\Grafik;
use App\Nms\LivePeta;
use App\Nms\Models\InterfaceNms;
use App\Nms\Models\Kejadian;
use App\Nms\Models\Perangkat;
use App\Nms\Models\Tautan;
use App\Nms\Pengumpul;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Halaman NMS (hanya baca). Semua data dari tabel nms_*, tidak ada probe saat halaman dibuka. */
class NmsController extends Controller
{
    private function nonaktif()
    {
        return Pengumpul::aktif() ? null : response()->view('nms.nonaktif', [], 200);
    }

    public function index()
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $perangkat = Perangkat::where('aktif', true)->orderByRaw("FIELD(jenis, 'router_core', 'router_distribusi', 'isp', 'acuan', 'server')")->orderBy('nama')->get();
        $router = $perangkat->whereIn('jenis', ['router_core', 'router_distribusi']);
        $isp = $perangkat->where('jenis', 'isp');
        $acuan = $perangkat->where('jenis', 'acuan');
        $hitung = fn ($c, $s) => $c->whereIn('status', (array) $s)->count();

        return view('nms.index', [
            'router' => $router,
            'isp' => $isp->sortBy('urutan')->groupBy('induk_id'),
            'acuan' => $acuan,
            'ringkas' => [
                'router_up' => $hitung($router, ['up', 'peringatan']),
                'router_total' => $router->count(),
                'router_down' => $hitung($router, 'down'),
                'router_terdampak' => $hitung($router, 'terdampak'),
                'isp_up' => $hitung($isp, ['up', 'peringatan']),
                'isp_total' => $isp->count(),
                'internet' => $acuan->isEmpty() ? null : $acuan->contains(fn ($a) => in_array($a->status, ['up', 'peringatan'], true)),
            ],
            'tautanPutus' => Tautan::where('status', 'down')->with('a', 'b')->get(),
            'terbuka' => Kejadian::terbuka()->with('perangkat', 'tautan.a', 'tautan.b')->orderByDesc('mulai')->limit(50)->get(),
            'putaran' => Pengumpul::terakhir(),
        ]);
    }

    public function peta()
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }

        return view('nms.peta', ['bolehKelola' => punyaIzin('nms.kelola'), 'live' => LivePeta::aktif() ? [
            'bawaan' => (int) config('nms.peta_live.interval_bawaan', 10),
            'pilihan' => array_values(array_map('intval', (array) config('nms.peta_live.pilihan', [5, 10, 30, 60]))),
            'henti_menit' => (int) config('nms.peta_live.henti_menit', 15),
        ] : null]);
    }

    /** Mode live peta: bps link & WAN ISP terbaru (SNMP langsung, dibagi semua penonton). */
    public function petaLive(LivePeta $live)
    {
        abort_unless(LivePeta::aktif(), 404);
        if (! Cache::add('nms:peta-live:u:' . session('user_id'), 1, 3)) {
            return response()->json(['pesan' => 'Terlalu cepat.'], 429);
        }

        return response()->json($live->ambil());
    }

    /** Data peta: simpul, ISP, link, internet. Dibaca ulang tiap 60 detik oleh halaman peta. */
    public function petaData()
    {
        abort_unless(Pengumpul::aktif(), 404);
        $perangkat = Perangkat::where('aktif', true)->get();
        $interfaces = InterfaceNms::whereIn('perangkat_id', $perangkat->pluck('id'))->get()->keyBy(fn ($i) => $i->perangkat_id . '|' . $i->nama);
        $if = function ($pid, $nama) use ($interfaces) {
            $i = $nama ? $interfaces->get($pid . '|' . $nama) : null;

            return $i ? ['nama' => $i->nama, 'alias' => $i->alias, 'id' => $i->id, 'in' => $i->in_bps, 'out' => $i->out_bps, 'oper' => $i->oper_status, 'mbps' => $i->kecepatan_mbps, 'vlan' => $i->vlan_id] : null;
        };
        $acuan = $perangkat->where('jenis', 'acuan');
        $tautan = Tautan::with('a', 'b')->get();
        // riwayat 1 jam untuk grafik mini di panel peta: trafik interface link/ISP & ping router (satu query per sensor)
        $sejak = now()->subMinutes(65);
        $idIf = $tautan->flatMap(fn ($t) => [$if($t->a_perangkat_id, $t->a_if)['id'] ?? null, $if($t->b_perangkat_id, $t->b_if)['id'] ?? null])
            ->merge($perangkat->where('jenis', 'isp')->map(fn ($p) => $if($p->induk_id, $p->if_wan)['id'] ?? null))->filter()->unique()->values();
        $riwayatIf = $idIf->isEmpty() ? collect() : DB::table('nms_sampel')->where('sensor', 'if')->whereIn('interface_id', $idIf)->where('waktu', '>=', $sejak)
            ->orderBy('waktu')->get(['interface_id', 'nilai1', 'nilai2'])->groupBy('interface_id')
            ->map(fn ($g) => $g->map(fn ($b) => [round((float) $b->nilai1), round((float) $b->nilai2)])->values());
        $riwayatPing = DB::table('nms_sampel')->where('sensor', 'ping')->whereIn('perangkat_id', $perangkat->pluck('id'))->where('waktu', '>=', $sejak)
            ->orderBy('waktu')->get(['perangkat_id', 'nilai1'])->groupBy('perangkat_id')
            ->map(fn ($g) => $g->map(fn ($b) => $b->nilai1 === null ? null : round((float) $b->nilai1, 1))->values());
        $ifLengkap = function ($pid, $nama) use ($if, $riwayatIf) {
            $i = $if($pid, $nama);

            return $i ? $i + ['riwayat' => $riwayatIf->get($i['id'], [])] : null;
        };
        // jalur VLAN per link: interface VLAN (hasil /interface/vlan) yang induknya = interface link di ujung itu,
        // atau interface link itu sendiri bila berupa VLAN; digabung per vlan-id. ISP yang WAN-nya VLAN itu ikut disebut.
        $isp = $perangkat->where('jenis', 'isp');
        $vlanAnak = $interfaces->filter(fn ($i) => $i->vlan_id !== null && filled($i->induk_if))->groupBy(fn ($i) => $i->perangkat_id . '|' . $i->induk_if);
        $ispDiIf = fn ($i) => $isp->first(fn ($x) => $x->induk_id == $i->perangkat_id && $x->if_wan === $i->nama)?->nama;
        $vlanLink = function ($t) use ($interfaces, $vlanAnak, $ispDiIf) {
            $baris = [];
            foreach (['a' => [$t->a_perangkat_id, $t->a_if], 'b' => [$t->b_perangkat_id, $t->b_if]] as $sisi => [$pid, $nama]) {
                if (! $nama) {
                    continue;
                }
                $daftar = collect($vlanAnak->get($pid . '|' . $nama, []));
                if (($sendiri = $interfaces->get($pid . '|' . $nama)) && $sendiri->vlan_id !== null) {
                    $daftar->push($sendiri);
                }
                foreach ($daftar as $i) {
                    $k = $i->vlan_id;
                    $baris[$k]['vlan'] = $k;
                    $baris[$k][$sisi] = ['nama' => $i->nama, 'alias' => $i->alias, 'id' => $i->id, 'in' => $i->in_bps, 'out' => $i->out_bps, 'oper' => $i->oper_status];
                    $baris[$k]['isp'] ??= $ispDiIf($i);
                }
            }
            ksort($baris);

            return array_values($baris);
        };
        // ISP yang kabelnya masuk lewat salah satu ujung link dan di-routing di ujung lainnya = ISP yang lewat link ini
        $ispLewat = fn ($t) => $isp->filter(fn ($x) => $x->lewat_id && collect([$x->lewat_id, $x->induk_id])->sort()->values()->all() === collect([$t->a_perangkat_id, $t->b_perangkat_id])->sort()->values()->all())
            ->pluck('nama')->values();

        return response()->json([
            'simpul' => $perangkat->whereIn('jenis', ['server', 'router_core', 'router_distribusi', 'isp'])->map(fn ($p) => [
                'id' => $p->id, 'nama' => $p->nama, 'jenis' => $p->jenis, 'status' => $p->status, 'x' => $p->peta_x, 'y' => $p->peta_y, 'grup' => $p->grup,
                'latensi' => $p->latensi_ms, 'loss' => $p->loss_persen, 'cpu' => $p->cpu_persen, 'induk' => $p->induk_id,
                'peran' => $p->peran_isp, 'urutan' => $p->urutan, 'lewat' => $p->lewat_id, 'wan' => $p->jenis === 'isp' ? $ifLengkap($p->induk_id, $p->if_wan) : null,
                'url' => route('nms.perangkat', $p->id),
                // tambahan untuk panel info peta (desktop)
                'ip' => $p->ip, 'mem' => $p->mem_persen, 'uptime' => $p->uptime_detik, 'sejak' => $p->status_sejak?->format('d M H:i'),
                'snmp' => $p->snmp_aktif ? $p->snmp_ok : null, 'inet' => $p->jenis === 'isp' && $p->internet_ok !== null ? ['ok' => $p->internet_ok, 'ms' => $p->internet_ms] : null,
                'riwayat_ping' => $riwayatPing->get($p->id, []),
            ])->values(),
            'tautan' => $tautan->map(fn ($t) => [
                'id' => $t->id, 'a' => $t->a_perangkat_id, 'b' => $t->b_perangkat_id, 'jenis' => $t->jenis, 'status' => $t->status,
                'label' => $t->nama(), 'kapasitas' => $t->kapasitas_mbps,
                'port' => collect([[$t->a_perangkat_id, $t->a_if], [$t->b_perangkat_id, $t->b_if]])->map(function ($x) use ($interfaces) {
                    if (! $x[1]) {
                        return '–';
                    }
                    $alias = $interfaces->get($x[0] . '|' . $x[1])?->alias;

                    return $x[1] . ($alias ? " ({$alias})" : '');
                })->implode(' ↔ '), 'if' => $if($t->a_perangkat_id, $t->a_if) ?? $if($t->b_perangkat_id, $t->b_if),
                'url_if' => ($i = $if($t->a_perangkat_id, $t->a_if)) ? route('nms.perangkat', [$t->a_perangkat_id, 'if' => $i['id']]) : null,
                'ping' => $t->ping_aktif && ($t->ping_ok !== null || $t->ping_error) ? [
                    'ok' => $t->ping_ok, 'ms' => $t->ping_ms, 'loss' => $t->ping_loss, 'kualitas' => $t->kualitasPing(),
                    'error' => $t->ping_error, 'jam' => $t->ping_at?->format('H:i'),
                ] : null,
                'if_a' => $ifLengkap($t->a_perangkat_id, $t->a_if), 'if_b' => $ifLengkap($t->b_perangkat_id, $t->b_if),
                'nama_a' => $t->a?->nama, 'nama_b' => $t->b?->nama, 'sejak' => $t->status_sejak?->format('d M H:i'),
                'vlan' => $vlanLink($t), 'isp_lewat' => $ispLewat($t),
            ])->values(),
            'internet' => $acuan->isEmpty() ? null : $acuan->contains(fn ($a) => in_array($a->status, ['up', 'peringatan'], true)),
            'kejadian_terbuka' => Kejadian::terbuka()->count(),
            'diperbarui' => optional(Perangkat::max('terakhir_cek'), fn ($w) => \Illuminate\Support\Carbon::parse($w)->format('H:i')),
        ]);
    }

    public function perangkat(Request $request, Perangkat $perangkat)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $interfaces = $perangkat->interfaces()->get();

        return view('nms.perangkat', [
            'p' => $perangkat,
            'interfaces' => $interfaces,
            'ifTerpilih' => $interfaces->firstWhere('id', (int) $request->query('if')),
            'isp' => $perangkat->isp()->get(),
            'tautanPing' => Tautan::with('a', 'b')->where('ping_aktif', true)
                ->where(fn ($q) => $q->where('a_perangkat_id', $perangkat->id)->orWhere('b_perangkat_id', $perangkat->id))->get(),
            'kejadian' => Kejadian::where('perangkat_id', $perangkat->id)->orderByDesc('mulai')->limit(30)->get(),
            'rentang' => Grafik::RENTANG,
        ]);
    }

    public function grafik(Request $request, Grafik $grafik)
    {
        abort_unless(Pengumpul::aktif(), 404);
        $data = $request->validate([
            'sensor' => ['required', 'in:' . implode(',', Grafik::SENSOR)],
            'perangkat' => ['required', 'integer'],
            'interface' => ['nullable', 'integer'],
            'rentang' => ['nullable', 'in:' . implode(',', array_keys(Grafik::RENTANG))],
        ]);

        return response()->json($grafik->seri($data['sensor'], (int) $data['perangkat'], $data['interface'] ?? null, $data['rentang'] ?? '1h'));
    }

    public function riwayat(Request $request)
    {
        if ($r = $this->nonaktif()) {
            return $r;
        }
        $f = $request->validate([
            'jenis' => ['nullable', 'in:' . implode(',', array_keys(Kejadian::JENIS))],
            'perangkat' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:terbuka,selesai'],
        ]);
        $kejadian = Kejadian::with('perangkat', 'tautan.a', 'tautan.b')
            ->when($f['jenis'] ?? null, fn ($q, $j) => $q->where('jenis', $j))
            ->when($f['perangkat'] ?? null, fn ($q, $p) => $q->where('perangkat_id', $p))
            ->when(($f['status'] ?? null) === 'terbuka', fn ($q) => $q->whereNull('selesai'))
            ->when(($f['status'] ?? null) === 'selesai', fn ($q) => $q->whereNotNull('selesai'))
            ->orderByDesc('mulai')->paginate(30)->withQueryString();

        return view('nms.riwayat', ['kejadian' => $kejadian, 'f' => $f, 'perangkat' => Perangkat::orderBy('nama')->get(['id', 'nama'])]);
    }
}

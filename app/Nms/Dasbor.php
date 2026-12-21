<?php

namespace App\Nms;

use App\Nms\Models\InterfaceNms;
use App\Nms\Models\Kejadian;
use App\Nms\Models\Mitra;
use App\Nms\Models\Perangkat;
use App\Nms\Models\Pppoe;
use App\Nms\Models\Tautan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data halaman Ringkasan (dashboard) NMS. Hanya membaca tabel nms_* hasil putaran; tidak ada probe ke router.
 * Halaman memuat ulang bagian-bagiannya sendiri (lihat skrip "langsung" di nms/layout), jadi kueri dibuat ringan.
 */
class Dasbor
{
    public const MENIT_PUTARAN = 5;

    public function data(?Carbon $kini = null): array
    {
        $kini ??= now();
        $perangkat = Perangkat::where('aktif', true)->orderByRaw("FIELD(jenis, 'router_core', 'router_distribusi', 'isp', 'acuan', 'server')")->orderBy('nama')->get();
        $router = $perangkat->whereIn('jenis', ['router_core', 'router_distribusi'])->values();
        $isp = $perangkat->where('jenis', 'isp')->sortBy('urutan')->values();
        $acuan = $perangkat->where('jenis', 'acuan')->values();
        $hidup = fn ($c) => $c->whereIn('status', ['up', 'peringatan'])->count();

        $tautan = Tautan::with('a', 'b')->get();
        $tautanPutus = $tautan->where('status', 'down')->values();
        $terbuka = Kejadian::terbuka()->with('perangkat', 'tautan.a', 'tautan.b')->orderByDesc('mulai')->limit(50)->get();

        $ringkas = [
            'router_up' => $hidup($router),
            'router_total' => $router->count(),
            'router_down' => $router->where('status', 'down')->count(),
            'router_terdampak' => $router->where('status', 'terdampak')->count(),
            'router_peringatan' => $router->where('status', 'peringatan')->count(),
            'isp_up' => $hidup($isp),
            'isp_total' => $isp->count(),
            'internet' => $acuan->isEmpty() ? null : $acuan->contains(fn ($a) => in_array($a->status, ['up', 'peringatan'], true)),
            'link_up' => $tautan->where('status', 'up')->count(),
            'link_total' => $tautan->count(),
        ];

        $pppoe = $this->pppoe();
        $mitra = $this->mitra();
        $odp = $this->odp();
        $putaran = Pengumpul::terakhir();

        return [
            'kini' => $kini,
            'putaran' => $putaran,
            'berikutnya' => $putaran ? Carbon::parse($putaran['waktu'])->addMinutes(self::MENIT_PUTARAN) : null,
            'kesehatan' => $this->kesehatan($ringkas, $tautanPutus, $pppoe, $mitra, $odp),
            'ringkas' => $ringkas,
            'router' => $router,
            'ispPerRouter' => $isp->groupBy('induk_id'),
            'isp' => $this->ispWan($isp, $router),
            'acuan' => $acuan,
            'tautanPutus' => $tautanPutus,
            'terbuka' => $terbuka,
            'selesai' => Kejadian::whereNotNull('selesai')->where('selesai', '>=', $kini->copy()->subDay())
                ->with('perangkat', 'tautan.a', 'tautan.b')->orderByDesc('selesai')->limit(8)->get(),
            'jumlah24' => Kejadian::where('mulai', '>=', $kini->copy()->subDay())->count(),
            'latensi' => $this->seriLatensi($router->pluck('id')->all(), $kini),
            'trafik' => $this->trafikInternet($isp, $kini),
            'pppoe' => $pppoe,
            'mitra' => $mitra,
            'odp' => $odp,
        ];
    }

    /** Angka kecil untuk lencana di menu samping; di-cache sebentar karena dibaca di setiap halaman NMS. */
    public static function lencana(): array
    {
        if (! Pengumpul::aktif()) {
            return [];
        }
        try {
            return Cache::remember('nms:lencana', 20, function () {
                $router = Perangkat::where('aktif', true)->whereIn('jenis', ['router_core', 'router_distribusi']);

                return [
                    'kejadian' => Kejadian::terbuka()->count(),
                    'router_masalah' => (clone $router)->whereIn('status', ['down', 'terdampak'])->count(),
                    'pppoe_online' => config('nms.pppoe.aktif') && Schema::hasTable('nms_pppoe') ? Pppoe::where('online', true)->count() : null,
                    'mitra_down' => config('nms.mitra.aktif') && Schema::hasTable('nms_mitra') ? Mitra::where('di_billing', true)->where('status', 'down')->count() : null,
                    'putaran' => Pengumpul::terakhir()['waktu'] ?? null,
                ];
            });
        } catch (\Throwable) {
            return [];
        }
    }

    /** Satu kalimat besar di atas dashboard: normal / peringatan / gangguan beserta alasannya. */
    private function kesehatan(array $r, $tautanPutus, ?array $pppoe, ?array $mitra, ?array $odp): array
    {
        $gangguan = [];
        $peringatan = [];
        if ($r['internet'] === false) {
            $gangguan[] = 'internet putus';
        }
        if ($r['router_down']) {
            $gangguan[] = $r['router_down'] . ' router down';
        }
        if ($r['router_terdampak']) {
            $gangguan[] = $r['router_terdampak'] . ' router tak terjangkau';
        }
        if ($r['isp_total'] && $r['isp_up'] < $r['isp_total']) {
            $peringatan[] = ($r['isp_total'] - $r['isp_up']) . ' ISP mati';
        }
        if ($tautanPutus->isNotEmpty()) {
            $teks = $tautanPutus->count() . ' link putus';
            if ($r['router_down'] + $r['router_terdampak']) {
                $gangguan[] = $teks;
            } else {
                $peringatan[] = $teks . ' (ring terbuka)';
            }
        }
        if ($r['router_peringatan']) {
            $peringatan[] = $r['router_peringatan'] . ' router lambat';
        }
        if ($mitra && $mitra['down']) {
            $gangguan[] = $mitra['down'] . ' mitra down';
        }
        if ($odp && $odp['down']) {
            $gangguan[] = $odp['down'] . ' ODP down';
        }
        if ($pppoe && $pppoe['buruk'] + $pppoe['tak_balas'] > 0) {
            $peringatan[] = ($pppoe['buruk'] + $pppoe['tak_balas']) . ' pelanggan kualitas buruk';
        }

        if ($r['router_total'] === 0) {
            return ['tingkat' => 'unknown', 'judul' => 'Belum ada router dipantau', 'alasan' => []];
        }

        return match (true) {
            $gangguan !== [] => ['tingkat' => 'down', 'judul' => 'Ada gangguan', 'alasan' => array_merge($gangguan, $peringatan)],
            $peringatan !== [] => ['tingkat' => 'peringatan', 'judul' => 'Perlu perhatian', 'alasan' => $peringatan],
            default => ['tingkat' => 'up', 'judul' => 'Jaringan normal', 'alasan' => []],
        };
    }

    /** ISP + interface WAN di router induknya (trafik saat ini, kapasitas). */
    private function ispWan($isp, $router): array
    {
        $if = InterfaceNms::whereIn('perangkat_id', $isp->pluck('induk_id')->filter()->unique())->get()->keyBy(fn ($i) => $i->perangkat_id . '|' . $i->nama);
        $namaRouter = $router->pluck('nama', 'id');

        return $isp->map(function ($p) use ($if, $namaRouter) {
            $w = $p->induk_id && $p->if_wan ? $if->get($p->induk_id . '|' . $p->if_wan) : null;
            $kap = $w?->kecepatan_mbps ? $w->kecepatan_mbps * 1e6 : null;

            return [
                'p' => $p,
                'router' => $namaRouter[$p->induk_id] ?? null,
                'if' => $w?->nama ?? $p->if_wan,
                'in' => $w?->in_bps,
                'out' => $w?->out_bps,
                'kapasitas' => $kap,
            ];
        })->all();
    }

    /** Latensi router 6 jam terakhir untuk garis kecil di kartu router: [perangkat_id => [nilai...]]. */
    private function seriLatensi(array $ids, Carbon $kini): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('nms_sampel')->where('sensor', 'ping')->whereIn('perangkat_id', $ids)->whereNull('interface_id')
            ->where('waktu', '>=', $kini->copy()->subHours(6))->orderBy('waktu')->get(['perangkat_id', 'nilai1'])
            ->groupBy('perangkat_id')->map(fn ($b) => $b->pluck('nilai1')->map(fn ($v) => $v === null ? null : (float) $v)->all())->all();
    }

    /** Total trafik internet (jumlah interface WAN semua ISP) 24 jam: list [waktu ms, unduh bps, unggah bps]. */
    private function trafikInternet($isp, Carbon $kini): array
    {
        $ids = $isp->filter(fn ($p) => $p->induk_id && $p->if_wan)
            ->map(fn ($p) => InterfaceNms::where('perangkat_id', $p->induk_id)->where('nama', $p->if_wan)->value('id'))
            ->filter()->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return DB::table('nms_sampel')->where('sensor', 'if')->whereIn('interface_id', $ids)->where('waktu', '>=', $kini->copy()->subDay())
            ->groupBy('waktu')->orderBy('waktu')->selectRaw('waktu, SUM(nilai1) AS unduh, SUM(nilai2) AS unggah')->get()
            ->map(fn ($b) => [Carbon::parse($b->waktu)->getTimestampMs(), (float) $b->unduh, (float) $b->unggah])->all();
    }

    private function pppoe(): ?array
    {
        if (! config('nms.pppoe.aktif') || ! Schema::hasTable('nms_pppoe')) {
            return null;
        }
        $semua = Pppoe::with('perangkat:id,nama')->get(['id', 'perangkat_id', 'username', 'pelanggan_nama', 'online', 'unduh_bps', 'unggah_bps', 'kualitas']);
        $online = $semua->where('online', true);

        return [
            'online' => $online->count(),
            'total' => $semua->count(),
            'unduh' => $online->sum('unduh_bps'),
            'unggah' => $online->sum('unggah_bps'),
            'buruk' => $online->where('kualitas', 'buruk')->count(),
            'tak_balas' => $online->where('kualitas', 'tak_balas')->count(),
            'per_router' => $semua->groupBy('perangkat_id')->map(fn ($c) => [
                'nama' => $c->first()->perangkat?->nama ?? 'Router #' . $c->first()->perangkat_id,
                'online' => $c->where('online', true)->count(),
                'total' => $c->count(),
                'unduh' => $c->where('online', true)->sum('unduh_bps'),
            ])->sortByDesc('total')->values()->all(),
            'teratas' => $online->sortByDesc(fn ($p) => (float) $p->unduh_bps + (float) $p->unggah_bps)->take(5)->values(),
        ];
    }

    private function mitra(): ?array
    {
        if (! config('nms.mitra.aktif') || ! Schema::hasTable('nms_mitra')) {
            return null;
        }
        $aktif = Mitra::where('di_billing', true)->get(['id', 'layanan_id', 'layanan_no', 'pelanggan_nama', 'ip', 'status', 'status_sejak', 'unduh_bps', 'unggah_bps', 'ping_ms']);

        return [
            'total' => $aktif->count(),
            'up' => $aktif->where('status', 'up')->count(),
            'peringatan' => $aktif->where('status', 'peringatan')->count(),
            'down' => $aktif->where('status', 'down')->count(),
            'unduh' => $aktif->sum('unduh_bps'),
            'unggah' => $aktif->sum('unggah_bps'),
            'masalah' => $aktif->whereIn('status', ['down', 'peringatan'])->sortBy(fn ($m) => $m->status === 'down' ? 0 : 1)->take(6)->values(),
        ];
    }

    /** Ringkasan peta pelanggan (ODP). Hanya bila fitur peta pelanggan terpasang & aktif. */
    private function odp(): ?array
    {
        $kelas = 'App\\Nms\\Models\\Titik';
        if (! class_exists($kelas) || ! $kelas::aktif()) {
            return null;
        }
        $odp = $kelas::where('aktif', true)->where('jenis', 'odp')->get();

        return [
            'total' => $odp->count(),
            'down' => $odp->where('status', 'down')->count(),
            'terdampak' => $odp->where('status', 'terdampak')->count(),
            'sebagian' => $odp->where('status', 'sebagian')->count(),
            'masalah' => $odp->whereIn('status', ['down', 'terdampak'])->take(6)->values(),
        ];
    }

    /**
     * Jalur SVG garis (atau area) untuk deret nilai. Nilai null memutus garis.
     *
     * @param  list<?float>  $nilai
     */
    public static function jalur(array $nilai, float $maks, int $lebar, int $tinggi, bool $area = false): string
    {
        $n = count($nilai);
        if ($n < 2 || $maks <= 0) {
            return '';
        }
        $d = '';
        $mulai = null;
        $akhir = null;
        foreach (array_values($nilai) as $i => $v) {
            if ($v === null) {
                if ($area && $mulai !== null) {
                    $d .= sprintf('L%.1f,%d L%.1f,%d Z ', $akhir, $tinggi, $mulai, $tinggi);
                }
                $mulai = null;

                continue;
            }
            $x = $i * $lebar / ($n - 1);
            $y = $tinggi - min(1, max(0, $v / $maks)) * ($tinggi - 2) - 1;
            $d .= sprintf('%s%.1f,%.1f ', $mulai === null ? 'M' : 'L', $x, $y);
            $mulai ??= $x;
            $akhir = $x;
        }
        if ($area && $mulai !== null) {
            $d .= sprintf('L%.1f,%d L%.1f,%d Z', $akhir, $tinggi, $mulai, $tinggi);
        }

        return trim($d);
    }
}

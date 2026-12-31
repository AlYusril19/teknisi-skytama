<?php

namespace App\Services\Performa;

use App\Models\KpiPeriode;
use App\Models\User;
use App\Services\DivisiMagang;
use App\Services\Kpi\SkemaKpi;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Rekap bulanan KPI + performa tim untuk dicetak / disimpan PDF (docs/RANCANGAN-PERFORMA.md §7).
 * Hanya menyusun ulang angka yang sudah ada: KPI dari periode yang sudah dihitung, performa dari PerformaTeknisi & DisiplinTeknisi.
 */
class RekapTim
{
    /** Rentang kecepatan (bulan, berakhir di bulan rekap). Satu bulan terlalu sedikit untuk disimpulkan. */
    public const RENTANG = [3 => '3 bulan', 6 => '6 bulan', 12 => '12 bulan'];

    public const BAGIAN = ['semua' => 'KPI dan performa', 'kpi' => 'KPI saja', 'performa' => 'Performa saja'];

    /** Bulan bawaan: periode KPI terakhir, atau bulan lalu. */
    public static function bulanBawaan(bool $kpi): Carbon
    {
        $p = $kpi ? self::periode()?->max('periode') : null;

        return $p ? Carbon::parse($p . '-01') : now()->subMonthNoOverflow()->startOfMonth();
    }

    private static function periode()
    {
        try {
            return KpiPeriode::when(DivisiMagang::siap(), fn ($q) => $q->where('divisi', 'skytama'));
        } catch (\Throwable $e) {
            return null; // tabel KPI belum ada
        }
    }

    /**
     * KPI satu bulan, satu kelompok per skema (kolom = tanggung jawab skema itu).
     *
     * @return array{periode: KpiPeriode, orang: int, rata: ?float, rata_lalu: ?float, insentif: int, skema: Collection}|null null = belum dihitung
     */
    public static function kpi(Carbon $bulan): ?array
    {
        try {
            $kp = self::periode()?->with('nilai')->where('periode', $bulan->format('Y-m'))->first();
            if (! $kp) {
                return null;
            }
            $lalu = self::periode()->with('nilai')->where('periode', $bulan->copy()->subMonthNoOverflow()->format('Y-m'))->first();
        } catch (\Throwable $e) {
            Log::warning('Rekap tim: KPI tidak terbaca: ' . $e->getMessage());

            return null;
        }
        $nilaiLalu = $lalu ? $lalu->nilai->pluck('nilai_akhir', 'user_id') : collect();
        $rata = fn ($n) => $n->isEmpty() ? null : round($n->avg('nilai_akhir'), 1);

        return [
            'periode' => $kp, 'orang' => $kp->nilai->count(), 'insentif' => (int) $kp->nilai->sum('insentif'),
            'rata' => $rata($kp->nilai), 'rata_lalu' => $lalu ? $rata($lalu->nilai) : null,
            'skema' => $kp->nilai->groupBy(fn ($n) => $n->kpi_skema_id ?: $n->kelompok)->map(function ($daftar) use ($nilaiLalu) {
                $r = $daftar->first(fn ($n) => ! empty($n->rincian['skema']))?->rincian ?? [];

                return [
                    'judul' => $r['skema']['nama'] ?? ucfirst((string) $daftar->first()->kelompok),
                    'kolom' => $daftar->flatMap(fn ($n) => array_keys($n->rincian['komponen'] ?? []))->unique()
                        ->mapWithKeys(fn ($k) => [$k => ['label' => SkemaKpi::KOMPONEN[$k]['label'] ?? $k, 'bobot' => $r['bobot'][$k] ?? null]])->all(),
                    'daftar' => $daftar->values()->map(fn ($n) => ['n' => $n, 'lalu' => $nilaiLalu[$n->user_id] ?? null]),
                ];
            })->values(),
        ];
    }

    /**
     * Pekerjaan & disiplin bulan itu + kecepatan dalam rentang yang berakhir di bulan itu.
     *
     * @return array{orang: Collection, tim: array, jenis: array, akurasi: array, siap: bool, belum_barang: int}
     */
    public static function performa(Carbon $bulan, int $rentang, string $kelompok): array
    {
        $akhir = $bulan->copy()->endOfMonth()->toDateString();
        $kegiatan = PerformaTeknisi::kegiatan($bulan->copy()->startOfMonth()->toDateString(), $akhir);
        $cepat = PerformaTeknisi::hasil(PerformaTeknisi::filter(['periode' => $rentang, 'kelompok' => $kelompok]), $akhir);
        $disiplin = DisiplinTeknisi::hasil(1, $bulan)['orang'];

        $bersama = PerformaTeknisi::akunBersama();
        $uids = array_diff(array_keys($kegiatan['orang'] + $disiplin), $bersama);
        $nama = User::whereIn('id', $uids)->pluck('name', 'id');
        $orang = collect($uids)->filter(fn ($u) => isset($nama[$u]))->mapWithKeys(function ($u) use ($nama, $kegiatan, $cepat, $disiplin) {
            $c = $cepat['orang'][$u] ?? null;

            return [$u => ['nama' => $nama[$u], 'peran' => $c['peran'] ?? null, 'kerja' => $kegiatan['orang'][$u] ?? null,
                'cepat' => $c, 'disiplin' => $disiplin[$u] ?? null]];
        })->sortBy(fn ($o) => mb_strtolower($o['nama']));

        return ['orang' => $orang, 'tim' => $kegiatan['tim'], 'jenis' => $kegiatan['jenis'], 'akurasi' => $cepat['akurasi'], 'siap' => $cepat['siap'],
            'belum_barang' => max($cepat['belum_barang'], $kegiatan['belum_barang'])];
    }
}

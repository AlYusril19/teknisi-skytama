<?php

namespace App\Services\Performa;

use App\Models\AbsenCatatan;
use App\Models\AbsenIzin;
use App\Models\Absensi as AbsensiModel;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderCatatan;
use App\Models\WorkOrderTeknisi;
use App\Services\Absensi;
use App\Services\DisiplinWorkOrder;
use App\Services\HakAkses;
use App\Services\Kpi\HitungKpiAbsen;
use App\Services\Kpi\PengaturanKpi;
use App\Services\PengajuanWo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Disiplin kerja per orang di halaman Performa Teknisi (docs/RANCANGAN-PERFORMA.md §6).
 *
 * - Hanya membaca data yang sudah ada: absensi (HitungKpiAbsen) dan catatan disiplin WO. Catatan yang dikecualikan
 *   admin tidak dihitung, sama seperti KPI. Nilai di sini tidak masuk KPI atau gaji.
 * - Kehadiran = 100 dikurangi porsi hari wajib yang dilanggar (BOBOT); WO = porsi WO tanpa catatan disiplin.
 *   Nilai = rata-rata bagian yang datanya cukup.
 * - Garansi tidak ikut: itu mutu pekerjaan, sudah tampil di kolomnya sendiri.
 */
class DisiplinTeknisi
{
    /** Berat pelanggaran kehadiran dalam hari (1 = sehari penuh). */
    public const BOBOT = ['alpa' => 1.0, 'telat' => 0.5, 'pulang_cepat' => 0.5, 'telat_ringan' => 0.25, 'lupa_pulang' => 0.25];

    public const HARI_MIN = 10;

    private const DAFTAR_MAKS = 100;

    /** Batas bawah nilai => [label, warna]. */
    private const TINGKAT = [90 => ['Baik', 'success'], 75 => ['Cukup', 'warning'], 0 => ['Perlu perhatian', 'danger']];

    /** @return array{0: string, 1: string} [label, warna] */
    public static function tingkat(int $nilai): array
    {
        foreach (self::TINGKAT as $batas => $isi) {
            if ($nilai >= $batas) {
                return $isi;
            }
        }

        return self::TINGKAT[0];
    }

    /**
     * Mengikuti periode saja (jenis, pelanggan, dan kasus tidak berlaku untuk disiplin), dihitung per bulan penuh.
     *
     * @return array{dari: ?string, wo_min: int, orang: array<int, array>}
     */
    public static function hasil(int $bulan, ?Carbon $hanya = null): array
    {
        $dari = $bulan ? now()->startOfDay()->subMonths($bulan)->startOfMonth() : null;
        $sampai = now();
        if ($hanya) { // rekap satu bulan (RekapTim)
            $dari = $hanya->copy()->startOfMonth();
            $sampai = min($sampai, $hanya->copy()->endOfMonth());
        }
        $woMin = max(1, (int) PerformaTeknisi::pengaturan()['performa_min_laporan']);
        $bersama = PerformaTeknisi::akunBersama();
        try {
            $kunci = 'performa:disiplin:' . md5(json_encode([1, $bulan, $hanya?->format('Y-m'), now()->toDateString(), $woMin, $bersama, PengaturanKpi::semua(), self::versi()]));

            return Cache::remember($kunci, now()->addMinutes(30), fn () => self::hitung($dari, $sampai, $woMin, $bersama)); // singkat: jadwal kerja bisa berubah
        } catch (\Throwable $e) {
            Log::warning('Disiplin teknisi tidak terbaca: ' . $e->getMessage());

            return ['dari' => $dari?->toDateString(), 'wo_min' => $woMin, 'orang' => []];
        }
    }

    private static function versi(): array
    {
        return array_map(function ($m) {
            try {
                return $m::selectRaw("CONCAT_WS('/', MAX(updated_at), COUNT(*)) v")->value('v');
            } catch (\Throwable $e) {
                return '-'; // tabel belum ada
            }
        }, [AbsensiModel::class, AbsenCatatan::class, AbsenIzin::class, WorkOrder::class, WorkOrderCatatan::class, WorkOrderTeknisi::class]);
    }

    private static function hitung(?Carbon $dari, Carbon $sampai, int $woMin, array $bersama): array
    {
        $user = User::whereNotIn('id', $bersama)->orderBy('name')->get()
            ->filter(fn ($u) => HakAkses::portal(HakAkses::peranUntuk($u->id, $u->role)) === 'teknisi')->keyBy('id');
        $uids = $user->keys()->map(fn ($i) => (int) $i)->all();
        $absen = self::kehadiran($dari, $sampai, $uids);
        $kerja = self::workOrder($dari, $sampai, $uids);

        $orang = [];
        foreach ($user as $u => $akun) {
            $a = $absen[$u] ?? null;
            $w = $kerja[$u] ?? null;
            if (! $a && ! $w) {
                continue;
            }
            $nHadir = $nWo = null;
            if ($a && $a['wajib'] >= self::HARI_MIN) {
                $langgar = array_sum(array_map(fn ($k, $b) => $a[$k] * $b, array_keys(self::BOBOT), self::BOBOT));
                $nHadir = (int) round(100 * max(0, 1 - $langgar / $a['wajib']));
            }
            if ($w && $w['jumlah'] >= $woMin) {
                $nWo = (int) round(100 * (1 - $w['bercatatan'] / $w['jumlah']));
            }
            $ada = array_filter([$nHadir, $nWo], fn ($n) => $n !== null);
            $daftar = array_merge($a['daftar'] ?? [], $w['daftar'] ?? []);
            usort($daftar, fn ($x, $y) => $y['tanggal'] <=> $x['tanggal']);
            $orang[$u] = [
                'nama' => $akun->name, 'aktif' => in_array((string) $akun->status, ['', 'aktif'], true),
                'nilai' => $ada ? (int) round(array_sum($ada) / count($ada)) : null, 'nilai_hadir' => $nHadir, 'nilai_wo' => $nWo,
                'hadir' => $a ? array_diff_key($a, ['daftar' => 1]) : null, 'wo' => $w ? array_diff_key($w, ['daftar' => 1]) : null,
                'kejadian' => count($daftar), 'daftar' => array_slice($daftar, 0, self::DAFTAR_MAKS),
            ];
        }
        uasort($orang, fn ($a, $b) => [$a['nilai'] === null, $a['nilai'], -$a['kejadian']] <=> [$b['nilai'] === null, $b['nilai'], -$b['kejadian']]);

        return ['dari' => $dari?->toDateString(), 'wo_min' => $woMin, 'orang' => $orang];
    }

    /** Jumlah hari wajib & pelanggaran, dijumlahkan dari hitungan KPI kehadiran per bulan. */
    private static function kehadiran(?Carbon $dari, Carbon $sampai, array $uids): array
    {
        $mulai = Absensi::siap() ? Absensi::get('absen_mulai') : null;
        if (! $mulai || ! $uids) {
            return [];
        }
        $bulan = Carbon::parse($mulai)->startOfMonth();
        $bulan = $dari && $dari->gt($bulan) ? $dari->copy() : $bulan;
        $aturan = PengaturanKpi::semua();
        $hasil = [];
        for (; $bulan->lte($sampai); $bulan->addMonthNoOverflow()) {
            foreach (HitungKpiAbsen::kumpulkan($bulan->copy(), $bulan->copy()->endOfMonth(), $uids, fn () => $aturan) as $u => $d) {
                $hasil[$u] ??= array_fill_keys(array_merge(['wajib', 'hadir', 'menit_telat'], array_keys(self::BOBOT)), 0) + ['daftar' => []];
                foreach ($hasil[$u] as $k => $v) {
                    if ($k !== 'daftar') {
                        $hasil[$u][$k] = $v + $d[$k];
                    }
                }
                foreach ($d['daftar'] as $x) {
                    if ($x['status'] !== 'bonus') { // alasan staf tidak dibawa: bisa berisi hal pribadi
                        $hasil[$u]['daftar'][] = ['tanggal' => Carbon::createFromFormat('d-m-Y', $x['tanggal'])->toDateString(), 'jenis' => $x['jenis'],
                            'wo' => null, 'nomor' => null, 'status' => $x['status']];
                    }
                }
            }
        }

        return $hasil;
    }

    /**
     * WO yang menjadi tanggung jawab orang itu sejak aturan disiplin berlaku. Catatan dibebankan ke teknisi utama, jadi helper
     * hanya dihitung pada WO yang ia pegang atau yang memang mencatat namanya (kalau tidak, helper selalu tampak sempurna).
     */
    private static function workOrder(?Carbon $dari, Carbon $sampai, array $uids): array
    {
        if (! DisiplinWorkOrder::siap() || ! $uids) {
            return [];
        }
        $sejak = DisiplinWorkOrder::berlakuSejak();
        $sejak = $dari && $dari->gt($sejak) ? $dari : $sejak;
        $belumSah = PengajuanWo::belumSah();
        $tugas = WorkOrderTeknisi::whereBetween('created_at', [$sejak, $sampai])->get(['work_order_id', 'user_id', 'utama']);
        $catatan = WorkOrderCatatan::where('jenis', '!=', 'garansi')->where('status', '!=', 'dikecualikan')->whereBetween('created_at', [$sejak, $sampai])->get();
        $wo = WorkOrder::whereIn('id', $tugas->pluck('work_order_id')->merge($catatan->pluck('work_order_id'))->unique())
            ->where('status', '!=', 'dibatalkan')->pluck('nomor', 'id')->diffKeys($belumSah);
        $adaUtama = $tugas->where('utama', true)->pluck('work_order_id')->flip();

        $pegang = $kena = $daftar = [];
        foreach ($tugas as $t) {
            if (isset($wo[$t->work_order_id]) && ($t->utama || ! isset($adaUtama[$t->work_order_id]))) {
                $pegang[$t->user_id][$t->work_order_id] = true;
            }
        }
        foreach ($catatan as $c) {
            if (isset($wo[$c->work_order_id])) {
                $pegang[$c->user_id][$c->work_order_id] = $kena[$c->user_id][$c->work_order_id] = true;
                $daftar[$c->user_id][] = ['tanggal' => $c->created_at->toDateString(), 'jenis' => $c->label(), 'wo' => (int) $c->work_order_id,
                    'nomor' => $wo[$c->work_order_id], 'status' => $c->status];
            }
        }
        $hasil = [];
        foreach (array_intersect_key($pegang, array_flip($uids)) as $u => $p) {
            $hasil[$u] = ['jumlah' => count($p), 'bercatatan' => count($kena[$u] ?? []), 'daftar' => $daftar[$u] ?? []];
        }

        return $hasil;
    }
}

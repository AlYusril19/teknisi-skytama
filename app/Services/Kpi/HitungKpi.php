<?php

namespace App\Services\Kpi;

use App\Models\AuditLog;
use App\Models\HariLibur;
use App\Models\KpiNilai;
use App\Models\KpiPeriode;
use App\Models\KpiSkema;
use App\Models\LaporanKerja;
use App\Models\ShiftKerja;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderTeknisi;
use App\Services\AlurWorkOrder;
use App\Services\Audit;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Perhitungan KPI per periode (docs/RANCANGAN-FSM.md bagian 11.1, Tahap 3 & 4).
 *
 * Setiap pengguna dinilai menurut skema KPI-nya (SkemaKpi): komponen tanggung jawab × bobot (jumlah 100)
 * + bonus kerja di luar jam (dibatasi) − pengurangan, dengan aturan nilai skema. Tidak pernah di bawah 0.
 * Pengguna tanpa skema tidak dinilai.
 * Kerja tim: sesama teknisi dibagi rata, helper / magang mendapat persen pengaturan; admin bisa mengganti per WO (wajib alasan).
 * Alur: hitung (draf, boleh diulang) → koreksi admin (wajib alasan) → kunci (final, insentif = nilai × rupiah per poin).
 */
class HitungKpi
{
    public const PERAN_HELPER = ['magang', 'helper'];

    /** Periode (YYYY-MM) valid dan tidak sebelum "mulai berlaku". */
    public static function periodeBoleh(string $periode): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
            throw new InvalidArgumentException('Format periode harus YYYY-MM.');
        }
        if ($periode > now()->format('Y-m')) {
            throw new InvalidArgumentException('Periode belum berjalan.');
        }
        $mulai = PengaturanKpi::get('kpi_mulai_periode');
        if ($mulai && $periode < $mulai) {
            throw new InvalidArgumentException('KPI baru berlaku mulai periode ' . $mulai . ' (lihat Pengaturan KPI).');
        }
    }

    /**
     * Hitung (ulang) draf satu periode. Koreksi admin yang sudah ada dipertahankan.
     * Divisi: 'skytama' (tanpa anggota magang) atau 'magang' (hanya anggota magang, tanpa rupiah insentif).
     */
    public static function hitung(string $periode, $olehId = null, string $divisi = 'skytama'): KpiPeriode
    {
        self::periodeBoleh($periode);
        $pisah = \App\Services\DivisiMagang::siap();
        $divisi = $pisah && $divisi === 'magang' ? 'magang' : 'skytama';
        $p = PengaturanKpi::semua();
        if ($divisi === 'magang') {
            $p['kpi_rupiah_per_poin'] = 0; // KPI magang = nilai saja
        }
        $awal = Carbon::createFromFormat('Y-m-d H:i:s', $periode . '-01 00:00:00')->startOfMonth();
        $akhir = $awal->copy()->endOfMonth();

        SkemaKpi::reset();
        $peta = SkemaKpi::peta();
        if ($pisah) { // manajemen magang terpisah dari Skytama
            $peta = array_intersect_key($peta, array_flip(\App\Services\DivisiMagang::saring(array_keys($peta), $divisi)));
        }
        $cache = [];
        $param = function ($uid) use ($peta, $p, &$cache, $divisi) {
            $s = $peta[(int) $uid]['skema'] ?? null;
            $hasil = $s ? ($cache[$s->id] ??= SkemaKpi::param($s)) : $p;

            return $divisi === 'magang' ? ['kpi_rupiah_per_poin' => 0] + $hasil : $hasil;
        };
        $piket = collect($peta)->filter(fn ($x) => in_array('kantor', SkemaKpi::keluarga($x['skema']), true))->keys()->all();
        $hadir = collect($peta)->filter(fn ($x) => in_array('kehadiran', SkemaKpi::keluarga($x['skema']), true))->keys()->all();

        $hasil = self::nilaiSkema(
            $peta,
            self::kumpulkan($awal, $akhir, $p, $param),
            HitungKpiOperator::kumpulkan($awal, $akhir, $p, $param, $piket),
            self::aduan($awal, $akhir),
            $param,
            HitungKpiAbsen::kumpulkan($awal, $akhir, $hadir, $param)
        );

        return DB::transaction(function () use ($periode, $hasil, $p, $olehId, $pisah, $divisi) {
            $kp = KpiPeriode::where('periode', $periode)->when($pisah, fn ($q) => $q->where('divisi', $divisi))->lockForUpdate()->first()
                ?? KpiPeriode::create(['periode' => $periode, 'status' => 'draf'] + ($pisah ? ['divisi' => $divisi] : []));
            if ($kp->terkunci()) {
                throw new InvalidArgumentException('Periode ' . $periode . ' sudah dikunci dan tidak bisa dihitung ulang.');
            }
            $kp->update([
                'rupiah_per_poin' => (int) $p['kpi_rupiah_per_poin'],
                'pengaturan' => $p,
                'dihitung_at' => now(),
                'dihitung_oleh' => $olehId,
            ]);

            // satu baris per pengguna per periode; skema yang berganti ikut diperbarui
            $lama = KpiNilai::where('kpi_periode_id', $kp->id)->orderBy('id')->get()->groupBy('user_id');
            foreach ($hasil as $uid => $h) {
                $baris = optional($lama->get($uid))->shift() ?? new KpiNilai(['kpi_periode_id' => $kp->id, 'user_id' => $uid]);
                $baris->fill([
                    'kelompok' => $h['kelompok'],
                    'kpi_skema_id' => $h['skema_id'],
                    'nama' => $h['nama'],
                    'peran' => $h['peran'],
                    'rincian' => $h['rincian'],
                    'nilai_sistem' => $h['nilai'],
                ]);
                self::akhiri($baris, (int) $h['rincian']['rupiah']);
                $baris->save();
            }
            // pengguna yang tidak lagi dinilai: hapus, kecuali sudah dikoreksi admin
            foreach ($lama->flatten() as $baris) {
                if ($baris->koreksi === null || isset($hasil[$baris->user_id])) {
                    $baris->delete();
                } else {
                    $baris->fill(['nilai_sistem' => 0, 'rincian' => ['kosong' => true, 'rupiah' => self::rupiah($baris)]]);
                    self::akhiri($baris, self::rupiah($baris));
                    $baris->save();
                }
            }

            return $kp->fresh();
        });
    }

    /** Admin mengganti nilai satu teknisi (null = kembali ke nilai sistem). Alasan wajib saat mengganti. */
    public static function koreksi(KpiNilai $n, ?float $nilai, ?string $alasan, $olehId = null): void
    {
        $kp = $n->periode;
        if ($kp->terkunci()) {
            throw new InvalidArgumentException('Periode sudah dikunci.');
        }
        $maks = self::maks($n);
        if ($nilai !== null && ($nilai < 0 || $nilai > $maks)) {
            throw new InvalidArgumentException('Nilai koreksi harus 0–' . $maks . '.');
        }
        $alasan = trim((string) $alasan);
        if ($nilai !== null && $alasan === '') {
            throw new InvalidArgumentException('Alasan koreksi wajib diisi.');
        }
        $sebelum = ['koreksi' => $n->koreksi, 'nilai_akhir' => $n->nilai_akhir];
        $n->fill([
            'koreksi' => $nilai,
            'koreksi_alasan' => $nilai === null ? null : $alasan,
            'koreksi_oleh' => $nilai === null ? null : $olehId,
            'koreksi_at' => $nilai === null ? null : now(),
        ]);
        self::akhiri($n, (int) ($n->rincian['rupiah'] ?? $kp->rupiah_per_poin));
        $n->save();

        Audit::catat('kpi.koreksi', $n, null, $kp->periode . ' · ' . $n->nama . ': ' . ($nilai === null ? 'kembali ke nilai sistem' : $nilai . ' (' . $alasan . ')'),
            $sebelum, ['koreksi' => $n->koreksi, 'nilai_akhir' => $n->nilai_akhir]);
        self::kabari($n->user_id, $nilai === null
            ? "KPI {$kp->label()}: koreksi admin dibatalkan, nilai kembali ke hitungan sistem ({$n->nilai_sistem})."
            : "KPI {$kp->label()}: nilai Anda dikoreksi admin menjadi {$nilai} (sistem {$n->nilai_sistem}).\nAlasan: {$alasan}\nPeriode belum dikunci, silakan diskusikan dengan admin bila ada keberatan.");
    }

    /** Kunci periode: final untuk gaji. Insentif memakai rupiah per poin skema masing-masing saat dikunci. */
    public static function kunci(KpiPeriode $kp, $olehId = null): void
    {
        DB::transaction(function () use ($kp, $olehId) {
            $kp = KpiPeriode::whereKey($kp->id)->lockForUpdate()->first();
            if ($kp->terkunci()) {
                throw new InvalidArgumentException('Periode sudah dikunci.');
            }
            if (! $kp->dihitung_at) {
                throw new InvalidArgumentException('Periode belum dihitung.');
            }
            SkemaKpi::reset();
            foreach (KpiNilai::where('kpi_periode_id', $kp->id)->get() as $n) {
                $rupiah = self::rupiah($n);
                $n->rincian = array_merge((array) $n->rincian, ['rupiah' => $rupiah]);
                self::akhiri($n, $rupiah);
                $n->save();
            }
            $kp->update(['status' => 'terkunci', 'rupiah_per_poin' => $kp->divisi === 'magang' ? 0 : (int) PengaturanKpi::get('kpi_rupiah_per_poin'), 'dikunci_at' => now(), 'dikunci_oleh' => $olehId]);
            $total = KpiNilai::where('kpi_periode_id', $kp->id)->sum('insentif');
            Audit::catat('kpi.kunci', $kp, null, $kp->periode . ' dikunci · total insentif Rp ' . number_format($total, 0, ',', '.'));
        });
    }

    /** Admin mengganti porsi KPI satu anggota tim WO (null = kembali otomatis). */
    public static function aturPorsi(WorkOrderTeknisi $row, ?float $persen, ?string $alasan, $olehId = null): void
    {
        if ($persen !== null && ($persen < 0 || $persen > 100)) {
            throw new InvalidArgumentException('Porsi harus 0–100%.');
        }
        $alasan = trim((string) $alasan);
        if ($persen !== null && $alasan === '') {
            throw new InvalidArgumentException('Alasan perubahan porsi wajib diisi.');
        }
        $wo = WorkOrder::findOrFail($row->work_order_id);
        if ($wo->selesai_at && KpiPeriode::where('periode', $wo->selesai_at->format('Y-m'))->where('status', 'terkunci')->exists()) {
            throw new InvalidArgumentException('KPI periode ' . $wo->selesai_at->format('Y-m') . ' sudah dikunci.');
        }
        $sebelum = ['porsi' => $row->porsi];
        $row->update([
            'porsi' => $persen,
            'porsi_alasan' => $persen === null ? null : $alasan,
            'porsi_oleh' => $persen === null ? null : $olehId,
            'porsi_at' => $persen === null ? null : now(),
        ]);
        $nama = optional(User::find($row->user_id))->name ?? '#' . $row->user_id;
        $teks = $persen === null ? "Porsi KPI {$nama} kembali otomatis" : "Porsi KPI {$nama} diubah ke {$persen}%: {$alasan}";
        AlurWorkOrder::catat($wo, 'porsi_kpi', $wo->status, $wo->status, $teks);
        Audit::catat('kpi.porsi', $wo, null, $wo->nomor . ' · ' . $teks, $sebelum, ['porsi' => $persen]);
        self::kabari($row->user_id, "KPI {$wo->nomor}: " . ($persen === null
            ? 'porsi nilai Anda kembali dihitung otomatis.'
            : "porsi nilai Anda diubah admin menjadi {$persen}%.\nAlasan: {$alasan}"));
    }

    /** Porsi KPI (persen) tiap anggota tim WO: [user_id => ['persen' => x, 'otomatis' => bool, 'alasan' => ?]]. */
    public static function porsi(Collection $penugasan, ?array $peran = null, ?array $p = null): array
    {
        $p ??= PengaturanKpi::semua();
        $peran ??= self::peran($penugasan->pluck('user_id')->all());
        $teknisi = $penugasan->filter(fn ($t) => ($peran[$t->user_id] ?? 'teknisi') === 'teknisi')->count();
        $hasil = [];
        foreach ($penugasan as $t) {
            $otomatis = ($peran[$t->user_id] ?? 'teknisi') === 'teknisi'
                ? round(100 / max(1, $teknisi), 2)
                : (float) $p['kpi_persen_helper'];
            $hasil[$t->user_id] = $t->porsi !== null
                ? ['persen' => (float) $t->porsi, 'otomatis' => false, 'alasan' => $t->porsi_alasan, 'bawaan' => $otomatis]
                : ['persen' => $otomatis, 'otomatis' => true, 'alasan' => null, 'bawaan' => $otomatis];
        }

        return $hasil;
    }

    /** Peran KPI dari role user lokal: helper (magang / helper) atau teknisi. */
    public static function peran(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (! $ids) {
            return [];
        }
        $role = User::whereIn('id', $ids)->pluck('role', 'id');

        return collect($ids)->mapWithKeys(fn ($id) => [$id => in_array($role[$id] ?? '', self::PERAN_HELPER, true) ? 'helper' : 'teknisi'])->all();
    }

    /**
     * Menit di dalam jam kerja (gabungan shift aktif, tanpa hari libur) antara dua waktu.
     * null = shift belum diatur.
     */
    public static function menitKerja(Carbon $dari, Carbon $sampai): ?int
    {
        if ($sampai->lte($dari)) {
            return 0;
        }
        $shift = ShiftKerja::daftarAktif();
        if ($shift->isEmpty()) {
            return null;
        }
        $mulai = $dari->copy()->subDay()->startOfDay();
        if ($mulai->diffInDays($sampai) > 62) { // batas wajar: hitung 62 hari terakhir saja
            $mulai = $sampai->copy()->subDays(62)->startOfDay();
        }
        $libur = [];
        try {
            $libur = HariLibur::whereBetween('tanggal', [$mulai->toDateString(), $sampai->toDateString()])
                ->pluck('tanggal')->map(fn ($t) => Carbon::parse($t)->toDateString())->flip()->all();
        } catch (\Throwable $e) {
            // tabel belum ada: anggap tidak ada libur
        }

        $rentang = [];
        for ($d = $mulai->copy(); $d->lte($sampai); $d->addDay()) {
            if (isset($libur[$d->toDateString()])) {
                continue;
            }
            foreach ($shift as $s) {
                $a = $d->copy()->setTimeFromTimeString($s->jam_mulai);
                $b = $d->copy()->setTimeFromTimeString($s->jam_selesai);
                if ($b->lte($a)) {
                    $b->addDay();
                }
                $a = $a->max($dari);
                $b = $b->min($sampai);
                if ($b->gt($a)) {
                    $rentang[] = [$a->getTimestamp(), $b->getTimestamp()];
                }
            }
        }
        usort($rentang, fn ($x, $y) => $x[0] <=> $y[0]);
        $detik = 0;
        $ujung = null;
        foreach ($rentang as [$a, $b]) {
            if ($ujung === null || $a > $ujung) {
                $detik += $b - $a;
                $ujung = $b;
            } elseif ($b > $ujung) {
                $detik += $b - $ujung;
                $ujung = $b;
            }
        }

        return intdiv($detik, 60);
    }

    /** Target menit ambil sesuai urutan prioritas WO. */
    public static function targetMenit(WorkOrder $wo, ?array $p = null): int
    {
        $p ??= PengaturanKpi::semua();
        $kunci = $wo->urgen ? 'kpi_target_urgen' : ($wo->massal ? 'kpi_target_massal' : ($wo->diutamakan ? 'kpi_target_diutamakan' : 'kpi_target_lain'));

        return (int) $p[$kunci];
    }

    // ------------------------------------------------------------------

    /** Data pekerjaan lapangan per pengguna. $param(uid) = aturan nilai skema pengguna (target ambil). */
    private static function kumpulkan(Carbon $awal, Carbon $akhir, array $p, callable $param): array
    {
        $kosong = fn () => [
            'diambil' => 0, 'tepat' => 0, 'telat' => 0, 'telat_urgen' => 0, 'luar_jam' => 0, 'unit_bonus' => 0,
            'poin' => 0.0, 'wo_selesai' => 0, 'berjadwal' => 0, 'tepat_jadwal' => 0, 'buka_ulang' => 0.0, 'revisi' => 0,
            'aktif' => false, 'wo' => [], 'telat_daftar' => [], 'ju' => [], 'disiplin' => [], 'disiplin_daftar' => [],
        ];
        $d = [];
        $ambil = function ($uid) use (&$d, $kosong) {
            $d[$uid] ??= $kosong();

            return $uid;
        };
        // WO ajuan teknisi yang belum / tidak disetujui admin tidak dihitung di bagian mana pun (App\Services\PengajuanWo)
        $belumSah = \App\Services\PengajuanWo::belumSah();

        // 1. Pengambilan / gabung dalam periode: kecepatan, telat, bonus luar jam
        $baris = WorkOrderTeknisi::whereBetween('created_at', [$awal, $akhir])->get();
        $woAmbil = WorkOrder::whereIn('id', $baris->pluck('work_order_id')->unique())->get()->keyBy('id');
        foreach ($baris as $t) {
            $wo = $woAmbil[$t->work_order_id] ?? null;
            if (! $wo || $wo->status === 'dibatalkan' || isset($belumSah[$wo->id])) {
                continue;
            }
            $u = $ambil($t->user_id);
            $d[$u]['aktif'] = true;
            if ($t->luar_jam_kerja === true) {
                $d[$u]['luar_jam']++;
                $d[$u]['unit_bonus'] += $wo->urgen ? 2 : 1;
            }
            // kecepatan hanya untuk yang mengambil sendiri (bukan ditugaskan admin, bukan gabung, bukan WO yang diajukan sendiri)
            if (! \App\Services\PengajuanWo::ajuan($wo) && $t->utama && (int) $t->ditugaskan_oleh === (int) $t->user_id) {
                $d[$u]['diambil']++;
                if ($t->luar_jam_kerja === true) {
                    $d[$u]['tepat']++;
                    continue;
                }
                $antre = $wo->antre_at ?? $wo->created_at;
                $menit = self::menitKerja($antre, $t->created_at) ?? $t->menit_respons;
                $target = self::targetMenit($wo, $param($u));
                if ($menit === null || $menit <= $target) {
                    $d[$u]['tepat']++;
                } else {
                    $d[$u][$wo->urgen ? 'telat_urgen' : 'telat']++;
                    $d[$u]['telat_daftar'][] = ['nomor' => $wo->nomor, 'menit' => $menit, 'target' => $target];
                }
            }
        }

        // 2. WO selesai dalam periode: penyelesaian, tepat jadwal
        $selesai = WorkOrder::with('jenis', 'penugasan')->where('status', 'selesai')->whereBetween('selesai_at', [$awal, $akhir])->get()
            ->reject(fn ($w) => isset($belumSah[$w->id]))->values();
        $peran = self::peran($selesai->flatMap(fn ($w) => $w->penugasan->pluck('user_id'))->merge(array_keys($d))->all());
        // jadwal ulang (pelanggan tidak di rumah): tepat jadwal memakai jadwal terbaru; ditampilkan di rincian
        $ju = collect();
        try {
            $ju = \App\Models\WorkOrderJadwalUlang::whereIn('work_order_id', $selesai->where('jadwal_ulang', '>', 0)->pluck('id'))
                ->orderBy('id')->get()->groupBy('work_order_id');
        } catch (\Throwable $e) {
            Log::info('KPI: data jadwal ulang tidak terbaca: ' . $e->getMessage());
        }
        foreach ($selesai as $wo) {
            $porsi = self::porsi($wo->penugasan, $peran, $p);
            $bobot = (float) ($wo->jenis->bobot_kpi ?? 1) * ((int) ($wo->jenis->tingkat_kesulitan ?? 2) / 2);
            $batas = $wo->jadwal ? $wo->jadwal->copy()->addMinutes((int) ($wo->jenis->durasi_standar_menit ?? 60)) : null;
            foreach ($wo->penugasan as $t) {
                $u = $ambil($t->user_id);
                $d[$u]['aktif'] = true;
                $f = $porsi[$u]['persen'] / 100;
                $poin = round($bobot * $f, 3);
                $d[$u]['poin'] += $poin;
                $d[$u]['wo_selesai']++;
                if ($batas) {
                    $d[$u]['berjadwal']++;
                    if ($wo->selesai_at->lte($batas)) {
                        $d[$u]['tepat_jadwal']++;
                    }
                }
                if (count($d[$u]['wo']) < 100) {
                    $d[$u]['wo'][] = [
                        'id' => $wo->id, 'nomor' => $wo->nomor, 'jenis' => $wo->jenis->nama ?? '-', 'porsi' => $porsi[$u]['persen'],
                        'porsi_otomatis' => $porsi[$u]['otomatis'], 'porsi_alasan' => $porsi[$u]['alasan'], 'poin' => $poin,
                        'tepat_jadwal' => $batas ? $wo->selesai_at->lte($batas) : null,
                        'jadwal_ulang' => (int) ($wo->jadwal_ulang ?? 0),
                    ];
                }
                foreach ($ju->get($wo->id, collect()) as $j) {
                    if (count($d[$u]['ju']) < 50) {
                        $d[$u]['ju'][] = ['nomor' => $wo->nomor, 'jadwal_lama' => $j->jadwal_lama?->format('d-m-Y H:i'), 'jadwal_baru' => $j->jadwal_baru?->format('d-m-Y H:i'),
                            'alasan' => $j->alasan, 'oleh' => $j->user_nama, 'status' => $j->status, 'catatan_admin' => $j->catatan_admin];
                    }
                }
            }
        }

        // 3. Tiket dibuka kembali ≤ N hari setelah WO selesai: dibagi sesuai porsi
        $hari = (int) $p['kpi_hari_buka_ulang'];
        try {
            $buka = AuditLog::where('aksi', 'tiket.buka')->whereBetween('created_at', [$awal, $akhir])->get();
            $woBuka = WorkOrder::with('penugasan')->whereIn('id', $buka->map(fn ($a) => $a->sebelum['work_order_id'] ?? null)->filter()->unique())->get()->keyBy('id');
            // WO yang sudah tercatat garansi (keluhan berulang) tidak dihitung dua kali
            $adaGaransi = \App\Services\DisiplinWorkOrder::siap()
                ? \App\Models\WorkOrderCatatan::where('jenis', 'garansi')->whereIn('work_order_id', $woBuka->keys())->pluck('work_order_id')->flip()->all() : [];
            foreach ($buka as $a) {
                $wo = $woBuka[$a->sebelum['work_order_id'] ?? 0] ?? null;
                if ($wo && isset($adaGaransi[$wo->id])) {
                    continue;
                }
                if (! $wo || isset($belumSah[$wo->id]) || $wo->status !== 'selesai' || ! $wo->selesai_at || $wo->selesai_at->diffInDays($a->created_at, false) > $hari) {
                    continue;
                }
                $porsi = self::porsi($wo->penugasan, $peran + self::peran($wo->penugasan->pluck('user_id')->all()), $p);
                foreach ($wo->penugasan as $t) {
                    $u = $ambil($t->user_id);
                    $d[$u]['buka_ulang'] += $porsi[$u]['persen'] / 100;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('KPI: data tiket dibuka kembali tidak terbaca: ' . $e->getMessage());
        }

        // 4. Laporan kerja direvisi (ditolak admin) dalam periode
        try {
            $tolak = AuditLog::where('aksi', 'laporan.reject')->whereBetween('created_at', [$awal, $akhir])->get();
            $pemilik = LaporanKerja::whereIn('id', $tolak->pluck('model_id')->filter())->pluck('user_id', 'id');
            $laporanBelumSah = $belumSah ? WorkOrder::whereIn('id', array_keys($belumSah))->whereNotNull('laporan_kerja_id')->pluck('laporan_kerja_id')->flip()->all() : [];
            foreach ($tolak as $a) {
                if (isset($laporanBelumSah[$a->model_id])) {
                    continue;
                }
                $uid = $a->sesudah['user_id'] ?? ($pemilik[$a->model_id] ?? null);
                if ($uid) {
                    $d[$ambil((int) $uid)]['revisi']++;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('KPI: data revisi laporan tidak terbaca: ' . $e->getMessage());
        }

        // 5. Catatan disiplin & garansi (kecuali yang dikecualikan admin) yang dibuat dalam periode
        try {
            if (\App\Services\DisiplinWorkOrder::siap()) {
                $catatan = \App\Models\WorkOrderCatatan::with('workOrder:id,nomor')->where('status', '!=', 'dikecualikan')
                    ->whereBetween('created_at', [$awal, $akhir])->orderBy('id')->get();
                foreach ($catatan as $c) {
                    if (isset($belumSah[$c->work_order_id]) || isset($belumSah[$c->referensi_wo_id ?? 0])) {
                        continue;
                    }
                    $u = $ambil((int) $c->user_id);
                    $d[$u]['aktif'] = true;
                    $d[$u]['disiplin'][$c->jenis] = round(($d[$u]['disiplin'][$c->jenis] ?? 0) + (float) $c->bobot, 2);
                    if (count($d[$u]['disiplin_daftar']) < 50) {
                        $d[$u]['disiplin_daftar'][] = ['nomor' => $c->workOrder->nomor ?? ('#' . $c->work_order_id), 'jenis' => $c->label(), 'bobot' => (float) $c->bobot,
                            'status' => $c->status, 'tanggal' => $c->created_at->format('d-m-Y'), 'ket' => $c->keterangan];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('KPI: catatan disiplin tidak terbaca: ' . $e->getMessage());
        }

        // hanya yang punya kegiatan WO di periode ini
        return array_filter($d, fn ($x) => $x['aktif']);
    }

    /** Aduan mitra yang diterima (terbukti kesalahan) per pelanggar, diputuskan dalam periode. */
    private static function aduan(Carbon $awal, Carbon $akhir): array
    {
        try {
            return \App\Models\AduanMitra::where('status', 'diterima')->whereNotNull('pelanggar_id')
                ->whereBetween('diputuskan_at', [$awal, $akhir])
                ->selectRaw('pelanggar_id, COUNT(*) as jumlah')->groupBy('pelanggar_id')
                ->pluck('jumlah', 'pelanggar_id')->map(fn ($x) => (int) $x)->all();
        } catch (\Throwable $e) {
            Log::warning('KPI: data aduan mitra tidak terbaca: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Nilai tiap pengguna menurut skema-nya. Hanya data keluarga tanggung jawab skema yang ikut dinilai;
     * pembanding "tertinggi" (poin WO, jumlah tindakan) diambil dari sesama pengguna skema yang sama.
     */
    private static function nilaiSkema(array $peta, array $lap, array $kan, array $aduan, callable $param, array $abs = []): array
    {
        $kantor = $kan['data'] ?? [];
        $calon = [];
        foreach (array_unique(array_merge(array_keys($lap), array_keys($kantor), array_keys($aduan), array_keys($abs))) as $uid) {
            $s = $peta[$uid]['skema'] ?? null;
            if (! $s) {
                continue; // tidak dibebani KPI
            }
            $kel = SkemaKpi::keluarga($s);
            $adaLap = in_array('lapangan', $kel, true) && isset($lap[$uid]);
            $adaKan = in_array('kantor', $kel, true) && isset($kantor[$uid]);
            $adaAbs = in_array('kehadiran', $kel, true) && isset($abs[$uid]);
            if ($adaLap || $adaKan || $adaAbs || isset($aduan[$uid])) {
                $calon[$uid] = ['skema' => $s, 'lap' => $adaLap ? $lap[$uid] : null, 'kan' => $adaKan ? $kantor[$uid] : null, 'abs' => $adaAbs ? $abs[$uid] : null];
            }
        }
        if (! $calon) {
            return [];
        }
        $maks = [];
        foreach ($calon as $c) {
            $sid = $c['skema']->id;
            $maks[$sid]['poin'] = max($maks[$sid]['poin'] ?? 0, $c['lap']['poin'] ?? 0);
            $maks[$sid]['tindakan'] = max($maks[$sid]['tindakan'] ?? 0, $c['kan']['tindakan'] ?? 0);
        }
        $user = User::whereIn('id', array_keys($calon))->get(['id', 'name', 'role'])->keyBy('id');

        $hasil = [];
        foreach ($calon as $uid => $c) {
            $s = $c['skema'];
            $p = $param($uid);
            $L = $c['lap'];
            $K = $c['kan'];
            $A = $c['abs'] ?? null;
            $jmlAduan = $aduan[$uid] ?? 0;
            $bobot = array_map('floatval', (array) $s->komponen);
            $mP = $maks[$s->id]['poin'];
            $mT = $maks[$s->id]['tindakan'];
            $aduanDiKualitas = isset($bobot['kualitas']) ? 'kualitas' : (isset($bobot['kualitas_op']) ? 'kualitas_op' : null);

            $porsi = [
                'kecepatan' => $L && $L['diambil'] ? $L['tepat'] / $L['diambil'] : 1,
                'penyelesaian' => $L && $mP > 0 ? $L['poin'] / $mP : 0,
                'jadwal' => $L && $L['berjadwal'] ? $L['tepat_jadwal'] / $L['berjadwal'] : 1,
                'kualitas' => 1 - (($L['buka_ulang'] ?? 0) + ($L['revisi'] ?? 0) + ($L['disiplin']['garansi'] ?? 0) + ($aduanDiKualitas === 'kualitas' ? $jmlAduan : 0)) / max(1, $L['wo_selesai'] ?? 0),
                'respon' => $K && ($K['tindakan'] + $K['terlewat']) > 0 ? $K['tepat'] / ($K['tindakan'] + $K['terlewat']) : 1,
                'volume' => $mT > 0 ? ($K['tindakan'] ?? 0) / $mT : 1,
                'kualitas_op' => 1 - (($K['tutup_ulang'] ?? 0) + ($aduanDiKualitas === 'kualitas_op' ? $jmlAduan : 0)) / max(1, $K['tindakan'] ?? 0),
                'kehadiran' => $A && $A['wajib'] ? ($A['wajib'] - $A['alpa']) / $A['wajib'] : 1,
                'ketepatan' => $A && $A['hadir'] ? ($A['hadir'] - $A['telat']) / $A['hadir'] : 1,
            ];
            $komp = [];
            foreach ($bobot as $k => $b) {
                $komp[$k] = round($b * max(0, min(1, $porsi[$k] ?? 0)), 2);
            }

            $maksBonus = (float) $p['kpi_bonus_maks'];
            $bonusAwal = $A ? min((float) $p['kpi_absen_bonus_awal_maks'], $A['awal'] * (float) $p['kpi_absen_bonus_awal']) : 0;
            $bonus = round(min($maksBonus, ($L['unit_bonus'] ?? 0) * (float) $p['kpi_bonus_luar_jam']
                + ($K['luar_kantor'] ?? 0) * (float) $p['kpi_op_bonus_luar_kantor'] + $bonusAwal), 2);
            $bonusLuar = $A ? round($A['urgensi'] * (float) $p['kpi_absen_bonus_urgensi'], 2) : 0.0; // urgensi: di luar batas bonus
            $kurang = [];
            if ($L) {
                $kurang += [
                    'telat' => $L['telat'] * (float) $p['kpi_kurang_telat'],
                    'telat_urgen' => $L['telat_urgen'] * (float) $p['kpi_kurang_telat_urgen'],
                    'buka_ulang' => round($L['buka_ulang'] * (float) $p['kpi_kurang_buka_ulang'], 2),
                    'revisi' => $L['revisi'] * (float) $p['kpi_kurang_revisi'],
                ];
                foreach (\App\Models\WorkOrderCatatan::KURANG as $jenis => $kunci) {
                    if (! empty($L['disiplin'][$jenis])) {
                        $kurang[$jenis] = round($L['disiplin'][$jenis] * (float) ($p[$kunci] ?? 0), 2);
                    }
                }
            }
            if ($K) {
                $kurang += [
                    'telat_op' => $K['telat'] * (float) $p['kpi_op_kurang_telat'],
                    'terlewat' => round($K['terlewat'] * (float) $p['kpi_op_kurang_terlewat'], 2),
                    'tutup_ulang' => $K['tutup_ulang'] * (float) $p['kpi_op_kurang_tutup_ulang'],
                ];
                $kurang += array_filter([
                    'wo_terlantar' => ($K['wo_terlantar'] ?? 0) * (float) ($p['kpi_op_kurang_wo_terlantar'] ?? 0),
                    'tiket_terlantar' => ($K['tiket_terlantar'] ?? 0) * (float) ($p['kpi_op_kurang_tiket_terlantar'] ?? 0),
                ]);
            }
            if ($A) {
                $kurang += array_filter([
                    'absen_telat' => $A['telat'] * (float) $p['kpi_absen_kurang_telat'],
                    'absen_telat_menit' => round($A['menit_telat'] * (float) $p['kpi_absen_kurang_telat_menit'], 2),
                    'absen_telat_ringan' => $A['telat_ringan'] * (float) $p['kpi_absen_kurang_telat_ringan'],
                    'absen_alpa' => $A['alpa'] * (float) $p['kpi_absen_kurang_alpa'],
                    'absen_lupa_pulang' => $A['lupa_pulang'] * (float) $p['kpi_absen_kurang_lupa_pulang'],
                    'absen_pulang_cepat' => $A['pulang_cepat'] * (float) $p['kpi_absen_kurang_pulang_cepat'],
                ], fn ($v) => $v > 0);
            }
            $kurang['aduan'] = $jmlAduan * (float) $p['kpi_kurang_aduan'];
            $total = array_sum($komp) + $bonus + $bonusLuar - array_sum($kurang);

            $rincian = [
                'skema' => ['id' => $s->id, 'kode' => $s->kode, 'nama' => $s->nama],
                'bobot' => $bobot,
                'komponen' => $komp,
                'bonus' => $bonus,
                'bonus_maks' => $maksBonus,
                'pengurangan' => $kurang,
                'aduan' => $jmlAduan,
                'rupiah' => (int) $p['kpi_rupiah_per_poin'],
            ];
            if ($L) {
                $rincian['hitungan'] = [
                    'diambil' => $L['diambil'], 'tepat' => $L['tepat'], 'telat' => $L['telat'], 'telat_urgen' => $L['telat_urgen'],
                    'luar_jam' => $L['luar_jam'], 'poin' => round($L['poin'], 2), 'poin_tertinggi' => round($mP, 2),
                    'wo_selesai' => $L['wo_selesai'], 'berjadwal' => $L['berjadwal'], 'tepat_jadwal' => $L['tepat_jadwal'],
                    'buka_ulang' => round($L['buka_ulang'], 2), 'revisi' => $L['revisi'],
                ] + $L['disiplin'];
                if (! empty($L['disiplin_daftar'])) {
                    $rincian['disiplin_daftar'] = $L['disiplin_daftar'];
                }
                $rincian['wo'] = $L['wo'];
                $rincian['telat_daftar'] = array_slice($L['telat_daftar'], 0, 50);
                if (! empty($L['ju'])) {
                    $rincian['jadwal_ulang_daftar'] = $L['ju'];
                }
            }
            if ($A) {
                $rincian['bonus_luar_batas'] = $bonusLuar;
                $rincian['hitungan_absen'] = array_diff_key($A, ['daftar' => 1]) + ['bonus_awal' => round($bonusAwal, 2)];
                $rincian['absen_daftar'] = $A['daftar'];
            }
            if ($K) {
                $rincian['hitungan_op'] = [
                    'tindakan' => $K['tindakan'], 'tepat' => $K['tepat'], 'telat' => $K['telat'], 'luar_kantor' => $K['luar_kantor'],
                    'terlewat' => round($K['terlewat'], 2), 'tutup_ulang' => $K['tutup_ulang'], 'tindakan_tertinggi' => $mT,
                    'wo_terlantar' => $K['wo_terlantar'] ?? 0, 'tiket_terlantar' => $K['tiket_terlantar'] ?? 0,
                ];
                if (! empty($K['terlantar_daftar'])) {
                    $rincian['terlantar_daftar'] = $K['terlantar_daftar'];
                }
                $rincian['telat_op_daftar'] = array_slice($K['telat_daftar'], 0, 50);
                $rincian['terlewat_daftar'] = array_slice($kan['terlewat'] ?? [], 0, 30);
                $rincian['jumlah_terlewat'] = $kan['jumlah_terlewat'] ?? 0;
                $rincian['jam_kantor'] = \App\Services\JadwalKerja::label((int) $uid);
                $rincian['kecuali_op_daftar'] = array_slice($kan['kecuali'] ?? [], 0, 30);
                $rincian['jumlah_kecuali_op'] = $kan['jumlah_kecuali'] ?? 0;
            }

            $hasil[$uid] = [
                'nama' => $user[$uid]->name ?? ('#' . $uid),
                'peran' => $user[$uid]->role ?? '-',
                'kelompok' => mb_substr($s->kode, 0, 20),
                'skema_id' => $s->id,
                'nilai' => round(max(0, min(100 + $maksBonus + $bonusLuar, $total)), 2),
                'rincian' => $rincian,
            ];
        }

        return $hasil;
    }

    /** Rupiah per poin dari skema baris nilai (skema sudah dihapus / nonaktif: pengaturan global). */
    private static function rupiah(KpiNilai $n): int
    {
        if (($n->periode->divisi ?? 'skytama') === 'magang') {
            return 0;
        }

        return (int) SkemaKpi::param($n->kpi_skema_id ? KpiSkema::find($n->kpi_skema_id) : null)['kpi_rupiah_per_poin'];
    }

    /** Batas atas nilai (100 + bonus maksimal skema + bonus di luar batas, mis. urgensi absensi). */
    public static function maks(KpiNilai $n): float
    {
        return 100 + (float) SkemaKpi::param($n->kpi_skema_id ? KpiSkema::find($n->kpi_skema_id) : null)['kpi_bonus_maks']
            + (float) ($n->rincian['bonus_luar_batas'] ?? 0);
    }

    private static function akhiri(KpiNilai $n, int $rupiah): void
    {
        $n->nilai_akhir = $n->koreksi ?? $n->nilai_sistem;
        $n->insentif = (int) round(max(0, $n->nilai_akhir) * $rupiah);
    }

    public static function kabari($userId, string $pesan): void
    {
        try {
            $chat = User::whereKey($userId)->value('id_telegram');
            if ($chat) {
                sendMessage($pesan, $chat, (int) $userId);
            }
        } catch (\Throwable $e) {
            Log::info('Notifikasi KPI gagal: ' . $e->getMessage());
        }
    }
}

<?php

namespace App\Services;

use App\Models\KpiNilai;
use App\Models\LaporanKerja;
use App\Models\Reimburse;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Isi beranda portal teknisi (/teknisi): shift hari ini, yang perlu ditindaklanjuti, tugas, dan kinerja per periode.
 * Hanya membaca. Tiap bagian berdiri sendiri: gagal / tabelnya belum ada = bagian itu kosong, halaman tetap terbuka.
 */
class BerandaTeknisi
{
    /** Jalankan satu bagian; gagal = nilai cadangan. */
    public static function aman(string $bagian, callable $isi, $cadangan = null)
    {
        try {
            return $isi();
        } catch (\Throwable $e) {
            Log::info("Beranda teknisi, bagian {$bagian} gagal: " . $e->getMessage());

            return $cadangan;
        }
    }

    /** Periode kerja (App\Services\PeriodeKerja, 29-28 bila belum diatur). Tanpa pilihan = periode yang memuat hari ini. */
    public static function periode($bulan = null, $tahun = null): array
    {
        $bawaan = PeriodeKerja::memuat(now(), PeriodeKerja::TEKNISI);
        $bulan = is_numeric($bulan) && $bulan >= 1 && $bulan <= 12 ? (int) $bulan : $bawaan->month;
        $tahun = is_numeric($tahun) && $tahun >= 2000 && $tahun <= 2100 ? (int) $tahun : $bawaan->year;
        $pilih = Carbon::create($tahun, $bulan, 1)->startOfDay();

        return PeriodeKerja::rentang($pilih, PeriodeKerja::TEKNISI) + [
            'bulan' => $pilih,
            'lalu' => $pilih->copy()->subMonth(),
            'berikut' => $pilih->lt($bawaan) ? $pilih->copy()->addMonth() : null,
            'berjalan' => $pilih->gte($bawaan),
            'terbaru' => $bawaan,
        ];
    }

    /** Laporan selesai, jam kerja bersih, dan lembur milik user ini di satu periode, beserta rincian per hari & per jenis. */
    public static function kinerja($uid, array $periode): array
    {
        $kini = self::hitung($uid, $periode['dari'], $periode['sampai']);
        $r = PeriodeKerja::rentang($periode['lalu'], PeriodeKerja::TEKNISI);
        $lalu = self::hitung($uid, $r['dari'], $r['sampai']);

        $hari = [];
        for ($d = $periode['dari']->copy(); $d->lte($periode['sampai']); $d->addDay()) {
            $x = $kini['hari'][$d->toDateString()] ?? ['kerja' => 0, 'lembur' => 0, 'laporan' => 0];
            $hari[] = $x + ['tanggal' => $d->copy()];
        }
        $aktif = count(array_filter($hari, fn ($h) => $h['laporan'] > 0));

        return [
            'laporan' => $kini['laporan'], 'kerja' => $kini['kerja'], 'lembur' => $kini['lembur'],
            'lalu' => $lalu,
            'hari' => $hari,
            'puncak' => max(4, (int) ceil(max(array_column($hari, 'kerja')) / 3600 / 4) * 4), // jam teratas di sumbu grafik
            'aktif' => $aktif,
            'rata' => $aktif ? intdiv($kini['kerja'], $aktif) : 0,
            'jenis' => $kini['jenis'],
        ];
    }

    private static function hitung($uid, Carbon $dari, Carbon $sampai): array
    {
        $dengan = ['teknisi'];
        if (KehadiranLaporan::tersedia()) {
            $dengan[] = 'kehadiran';
        }
        if (JedaLaporan::tersedia()) {
            $dengan[] = 'jeda';
        }
        $laporan = LaporanKerja::with($dengan)->whereBetween('tanggal_kegiatan', [$dari, $sampai])->where('status', 'selesai')
            ->where(fn ($q) => self::milik($q, $uid))->get();

        $h = ['laporan' => $laporan->count(), 'kerja' => 0, 'lembur' => 0, 'hari' => [], 'jenis' => []];
        foreach ($laporan as $l) {
            // jam & tunda milik orang ini (tim susulan / beda jam); lembur menurut jadwal shift-nya, sama dengan detail laporan
            [$a, $b] = KehadiranLaporan::jamUntuk($l, $uid);
            $kerja = max(0, $b->getTimestamp() - $a->getTimestamp() - JedaLaporan::detik($l, $uid, $a, $b));
            $lembur = min($kerja, (int) ShiftOrang::lembur($l, $uid));
            $h['kerja'] += $kerja;
            $h['lembur'] += $lembur;

            $tgl = Carbon::parse($l->tanggal_kegiatan)->toDateString();
            $h['hari'][$tgl] ??= ['kerja' => 0, 'lembur' => 0, 'laporan' => 0];
            $h['hari'][$tgl]['kerja'] += $kerja;
            $h['hari'][$tgl]['lembur'] += $lembur;
            $h['hari'][$tgl]['laporan']++;

            $jenis = ucfirst((string) ($l->jenis_kegiatan ?: 'lainnya'));
            $h['jenis'][$jenis] ??= ['kerja' => 0, 'laporan' => 0];
            $h['jenis'][$jenis]['kerja'] += $kerja;
            $h['jenis'][$jenis]['laporan']++;
        }
        uasort($h['jenis'], fn ($x, $y) => $y['kerja'] <=> $x['kerja']);

        return $h;
    }

    private static function milik($q, $uid)
    {
        return $q->where('user_id', $uid)->orWhereHas('teknisi', fn ($t) => $t->where('teknisi_id', $uid));
    }

    /**
     * Shift hari ini (atau shift malam kemarin yang belum selesai) dan status absennya.
     *
     * @return array{label: string, mulai: ?Carbon, selesai: ?Carbon, absen: ?array}|null null = belum punya jadwal
     */
    public static function hariIni(int $uid): ?array
    {
        $kini = now();
        $j = null;
        if (JadwalKerja::punyaJadwal($uid)) {
            $j = Absensi::jadwalHari($uid, $kini->copy()->subDay());
            if (! $j || ! $j['selesai'] || $j['selesai']->lte($kini)) {
                $j = Absensi::jadwalHari($uid, $kini);
            }
        }
        $absen = self::aman('absen', function () use ($uid) {
            if (! Absensi::aktif() || ! Absensi::wajib($uid)) {
                return null;
            }
            $k = Absensi::keadaan($uid);

            return ['aksi' => $k['aksi'], 'masuk' => $k['absen']?->masuk_at, 'pulang' => $k['absen']?->pulang_at];
        });

        return $j || $absen ? ['label' => $j['label'] ?? '', 'mulai' => $j['mulai'] ?? null, 'selesai' => $j['selesai'] ?? null, 'absen' => $absen] : null;
    }

    /** Hal yang menunggu tindakan user ini. Kosong = semua beres. */
    public static function perluTindakan($uid): array
    {
        $daftar = [];
        $tambah = function (string $ikon, string $warna, string $judul, string $ket, string $url) use (&$daftar) {
            $daftar[] = compact('ikon', 'warna', 'judul', 'ket', 'url');
        };

        self::aman('laporan ditolak', function () use ($uid, $tambah) {
            $l = LaporanKerja::where('user_id', $uid)->where('status', 'reject')->pluck('id');
            if ($l->isNotEmpty()) {
                $tambah('bx-error-circle', 'danger', $l->count() . ' laporan ditolak', 'Perbaiki lalu kirim lagi',
                    $l->count() === 1 ? route('laporan.edit', $l->first()) : route('laporan.index', ['status' => 'reject']));
            }
        });
        self::aman('isi jam', function () use ($uid, $tambah) {
            if (! KehadiranLaporan::konfirmasiAktif()) {
                return;
            }
            $l = LaporanKerja::whereIn('status', ['draft', 'reject'])->whereHas('teknisi', fn ($q) => $q->where('teknisi_id', $uid))
                ->whereHas('kehadiran', fn ($q) => $q->where('user_id', (string) $uid)->where('sumber', 'menunggu'))->pluck('id');
            if ($l->isNotEmpty()) {
                $tambah('bx-time-five', 'warning', $l->count() . ' laporan menunggu jam Anda', 'Rekan belum bisa mengirim laporannya',
                    $l->count() === 1 ? route('laporan-jam-saya.edit', $l->first()) : route('laporan.index'));
            }
        });
        self::aman('tugas terlambat', function () use ($uid, $tambah) {
            $w = WorkOrder::untukTeknisi($uid)->whereIn('status', ['baru', 'ditugaskan'])->whereNotNull('jadwal')->get()->filter->terlambat();
            if ($w->isNotEmpty()) {
                $tambah('bx-alarm-exclamation', 'danger', $w->count() . ' tugas lewat jadwal', 'Mulai kerjakan atau ajukan jadwal ulang',
                    $w->count() === 1 ? route('tugas.show', $w->first()->id) : route('tugas.index'));
            }
        });
        self::aman('draft', function () use ($uid, $tambah) {
            $l = LaporanKerja::where('user_id', $uid)->where('status', 'draft')->pluck('id');
            if ($l->isNotEmpty()) {
                $tambah('bx-edit', 'primary', $l->count() . ' laporan masih draft', 'Belum dikirim ke admin',
                    $l->count() === 1 ? route('laporan.edit', $l->first()) : route('laporan.index', ['status' => 'draft']));
            }
        });
        self::aman('reimburse ditolak', function () use ($uid, $tambah) {
            $n = Reimburse::where('user_id', (string) $uid)->where('status', 'ditolak')->count();
            if ($n) {
                $tambah('bx-gas-pump', 'danger', $n . ' reimburse ditolak', 'Periksa catatan admin', route('reimburse-saya.index', ['status' => 'ditolak']));
            }
        });

        return $daftar;
    }

    /** @return array{daftar: Collection, jumlah: int, tersedia: int} tugas berjalan milik user + jumlah WO yang belum diambil siapa pun */
    public static function tugas($uid): array
    {
        $q = fn () => WorkOrder::untukTeknisi($uid)->whereIn('status', WorkOrder::AKTIF);

        return [
            'daftar' => $q()->with(['jenis', 'pelanggan'])->orderByRaw("FIELD(status, 'dikerjakan', 'ditugaskan', 'tertunda', 'baru')")
                ->orderByRaw('jadwal IS NULL, jadwal')->limit(4)->get(),
            'jumlah' => $q()->count(),
            'tersedia' => WorkOrder::where('status', 'baru')->whereDoesntHave('penugasan')->count(),
        ];
    }

    /** Jadwal tujuh hari ke depan, mulai hari ini. Kosong bila belum punya jadwal kerja. */
    public static function jadwal(int $uid): array
    {
        if (! JadwalKerja::punyaJadwal($uid)) {
            return [];
        }
        $hasil = [];
        for ($i = 0; $i < 7; $i++) {
            $d = now()->startOfDay()->addDays($i);
            $r = JadwalKerja::rincianHari($uid, $d);
            $kerja = $r && $r['status'] === 'kerja' && $r['mulai'] && $r['selesai'];
            $hasil[] = [
                'tanggal' => $d, 'kerja' => $kerja,
                'nama' => $kerja ? ($r['shift']->nama ?? 'Jam khusus')
                    : (($r['sumber'] ?? null) === 'hari_libur' ? 'Libur nasional' : ucfirst($r && $r['status'] !== 'kerja' ? $r['status'] : 'libur')),
                'jam' => $kerja ? $r['mulai']->format('H:i') . '–' . $r['selesai']->format('H:i') : null,
            ];
        }

        return $hasil;
    }

    /** Nilai KPI terakhir & selisihnya dari periode sebelumnya. */
    public static function kpi($uid): ?array
    {
        $d = KpiNilai::with('periode')->where('user_id', $uid)->get()->filter->periode->sortByDesc(fn ($n) => $n->periode->periode)->values();
        if ($d->isEmpty()) {
            return null;
        }

        return ['nilai' => $d[0]->nilai_akhir, 'periode' => $d[0]->periode, 'selisih' => isset($d[1]) ? round($d[0]->nilai_akhir - $d[1]->nilai_akhir, 1) : null];
    }

    /** Reimburse yang belum cair: masih diperiksa & sudah disetujui. */
    public static function reimburse($uid): Collection
    {
        return Reimburse::where('user_id', (string) $uid)->whereIn('status', ['diajukan', 'disetujui'])
            ->selectRaw('status, count(*) as jumlah, sum(coalesce(nominal_disetujui, nominal)) as total')->groupBy('status')->get()->keyBy('status');
    }

    /** Laporan terakhir yang diikuti user ini (semua status). */
    public static function laporanTerakhir($uid): Collection
    {
        return LaporanKerja::where(fn ($q) => self::milik($q, $uid))->orderByDesc('tanggal_kegiatan')->orderByDesc('id')->limit(5)->get();
    }
}

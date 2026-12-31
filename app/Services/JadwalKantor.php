<?php

namespace App\Services;

use App\Models\AbsenArea;
use App\Models\Absensi as AbsensiModel;
use App\Models\JadwalKantor as KantorModel;
use App\Models\JadwalKantorIzin;
use App\Models\ShiftKerja;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Jadwal anak magang per kantor (keputusan owner 29 Des 2026). Shift-nya tetap di jadwal kerja biasa (RosterJadwal);
 * tabel jadwal_kantor hanya mencatat di kantor mana dan oleh siapa ia dijadwalkan pada tanggal itu.
 *
 * - PIC menjadwalkan anak magang ke kantornya sendiri. Admin magang bisa untuk semua kantor.
 * - Anak yang hari itu sudah masuk di kantor lain: kantor pusat & admin magang langsung mengambil alih (kantor lama dikabari),
 *   kantor cabang harus minta izin ke kantor yang memegang jadwalnya. Hari libur seseorang bebas dijadwalkan siapa pun.
 * - Jadwal tanpa catatan kantor dianggap milik kantor asalnya (PicMagang::kantorAnggota), belum diketahui = kantor pusat.
 * - Cuti / izin / sakit, tanggal yang sudah lewat, dan yang sudah absen tidak bisa diubah.
 * - Tidak mengubah perhitungan transport (KantorLaporan).
 */
class JadwalKantor
{
    public const MAKS_HARI = 31;

    public static function tersedia(): bool
    {
        if (! app()->bound('jadwal_kantor.tersedia')) {
            try {
                $ada = PicMagang::tersedia() && Schema::hasTable('jadwal_kantor') && Schema::hasTable('jadwal_kantor_izin');
            } catch (\Throwable $e) {
                $ada = false;
            }
            app()->instance('jadwal_kantor.tersedia', $ada);
        }

        return (bool) app('jadwal_kantor.tersedia') && KantorLaporan::pusat() !== null;
    }

    public static function lupakan(): void
    {
        app()->forgetInstance('jadwal_kantor.baris');
    }

    /** Catatan kantor satu orang pada satu tanggal; null = tidak dicatat / kantornya sudah dihapus. */
    public static function baris(int $uid, $tanggal): ?KantorModel
    {
        if (! self::tersedia()) {
            return null;
        }
        $peta = app()->bound('jadwal_kantor.baris') ? app('jadwal_kantor.baris') : [];
        if (! isset($peta[$uid])) {
            // sekaligus semua anggota magang, supaya daftar panjang tidak bertanya satu per satu
            $ids = array_values(array_unique(array_merge([$uid], DivisiMagang::anggota())));
            $peta += array_fill_keys($ids, []);
            foreach (KantorModel::whereIn('user_id', $ids)->get() as $b) {
                $peta[$b->user_id][$b->tanggal->toDateString()] = $b;
            }
            app()->instance('jadwal_kantor.baris', $peta);
        }
        $b = $peta[$uid][Carbon::parse($tanggal)->toDateString()] ?? null;

        return $b && KantorLaporan::daftar()->has($b->area_id) ? $b : null;
    }

    /** "PIC Dodi" / "admin magang Hadi" */
    private static function sebutOleh(KantorModel $b): string
    {
        return ($b->oleh_pic ? 'PIC ' : 'admin magang ') . (self::nama()[$b->oleh] ?? '#' . $b->oleh);
    }

    private static function nama(): Collection
    {
        if (! app()->bound('jadwal_kantor.nama')) {
            app()->instance('jadwal_kantor.nama', User::pluck('name', 'id'));
        }

        return app('jadwal_kantor.nama');
    }

    /** Keterangan untuk kalender & Jadwal Saya: "Kantor Cabang Batu, oleh PIC Dodi"; null = tidak dicatat. */
    public static function keterangan(int $uid, $tanggal): ?string
    {
        $b = self::baris($uid, $tanggal);

        return $b ? KantorLaporan::daftar()->get($b->area_id)->nama . ', oleh ' . self::sebutOleh($b) : null;
    }

    /**
     * Keadaan satu orang pada satu tanggal.
     *
     * @return array{kunci: ?string, kerja: bool, label: string, jam: string, area: ?AbsenArea, oleh: ?string, oleh_id: ?int}
     *         kunci = alasan tidak bisa diubah; area = kantor yang memegang jadwalnya (null = tidak bekerja)
     */
    public static function keadaan(int $uid, Carbon $d, ?Collection $rumah = null, ?bool $sudahAbsen = null): array
    {
        $r = JadwalKerja::rincianHari($uid, $d);
        $kerja = $r && $r['status'] === 'kerja';
        $kunci = match (true) {
            $d->lt(today()) => 'Tanggal sudah lewat',
            $r && in_array($r['status'], ['cuti', 'izin', 'sakit'], true) => ucfirst($r['status']),
            $r && $r['terkunci'], $sudahAbsen ?? AbsensiModel::where('user_id', $uid)->whereDate('tanggal', $d->toDateString())->whereNotNull('masuk_at')->exists() => 'Sudah absen',
            default => null,
        };
        $b = $kerja ? self::baris($uid, $d) : null;

        return [
            'kunci' => $kunci, 'kerja' => $kerja,
            'label' => ! $r ? 'Belum ada jadwal' : ($kerja ? ($r['shift']->nama ?? 'Jam khusus') : ($r['sumber'] === 'hari_libur' ? 'Libur nasional' : ucfirst($r['status']))),
            'jam' => $kerja && $r['mulai'] ? $r['mulai']->format('H:i') . '–' . $r['selesai']->format('H:i') : '',
            'area' => ! $kerja ? null : ($b ? KantorLaporan::daftar()->get($b->area_id)
                : (($rumah ?? PicMagang::kantorAnggota([$uid]))->get($uid)['area'] ?? KantorLaporan::pusat())),
            'oleh' => $b ? self::sebutOleh($b) : null, 'oleh_id' => $b?->oleh,
        ];
    }

    /** Anak magang aktif yang bisa dijadwalkan. @return Collection<int, User> */
    public static function anak(): Collection
    {
        return PicMagang::calon()->keyBy('id');
    }

    /** Lepas catatan kantor (jadwalnya dikembalikan ke jadwal tetap atau menjadi tidak masuk). */
    public static function lepas(int $uid, Carbon $d): void
    {
        self::baris($uid, $d)?->delete();
    }

    /**
     * Jadwalkan beberapa orang ke satu kantor.
     *
     * @param int[] $uids
     * @param Carbon[] $tanggal
     * @param string $nilai 'shift:ID' atau 'libur' (libur hanya untuk jadwal yang dipegang kantor ini)
     * @param bool $kuasa kantor pusat / admin magang: langsung mengambil alih
     * @return array{ubah: int, ambil: int, izin: int, lewati: string[]}
     */
    public static function jadwalkan(array $uids, array $tanggal, string $nilai, AbsenArea $kantor, bool $kuasa, bool $sebagaiPic, ?string $alasan): array
    {
        $oleh = (int) session('user_id');
        $anak = self::anak();
        $rumah = PicMagang::kantorAnggota();
        $h = ['ubah' => 0, 'ambil' => 0, 'izin' => 0, 'lewati' => []];
        $minta = $kabar = $diambil = [];
        DB::transaction(function () use ($uids, $tanggal, $nilai, $kantor, $kuasa, $sebagaiPic, $alasan, $oleh, $anak, $rumah, &$h, &$minta, &$kabar, &$diambil) {
            foreach (array_unique(array_map('intval', $uids)) as $uid) {
                if (! $anak->has($uid) || ($sebagaiPic && $uid === $oleh)) {
                    continue;
                }
                foreach ($tanggal as $d) {
                    $k = self::keadaan($uid, $d, $rumah);
                    $lain = $k['area'] && $k['area']->id !== $kantor->id ? $k['area'] : null;
                    if ($k['kunci'] || ($nilai === 'libur' && ($lain || ! $k['kerja']))) {
                        $h['lewati'][] = $anak[$uid]->name . ' ' . $d->format('d-m') . ' (' . strtolower($k['kunci'] ?? ($lain ? 'jadwal ' . $lain->nama : 'memang tidak masuk')) . ')';
                        continue;
                    }
                    if ($lain && ! $kuasa) {
                        $minta[$uid . '|' . $lain->id][] = $d->toDateString();
                        continue;
                    }
                    if ($lain) {
                        $diambil[$lain->id][$uid][] = $d->toDateString();
                        $h['ambil']++;
                    }
                    self::pasang($uid, $d, $nilai, $kantor, $oleh, $sebagaiPic);
                    $kabar[$uid][] = $d->toDateString();
                    $h['ubah']++;
                }
            }
            foreach ($minta as $kunci => $tgl) {
                [$uid, $dari] = array_map('intval', explode('|', $kunci));
                $sudah = JadwalKantorIzin::where('user_id', $uid)->where('ke_area_id', $kantor->id)->where('status', 'menunggu')->get()->flatMap->tanggal->all();
                if (! $tgl = array_values(array_diff($tgl, $sudah))) {
                    $h['lewati'][] = $anak[$uid]->name . ' (izinnya masih menunggu)';
                    unset($minta[$kunci]);
                    continue;
                }
                $minta[$kunci] = JadwalKantorIzin::create(['user_id' => $uid, 'tanggal' => $tgl, 'shift_kerja_id' => (int) substr($nilai, 6), 'dari_area_id' => $dari,
                    'ke_area_id' => $kantor->id, 'alasan' => $alasan ? mb_substr($alasan, 0, 255) : null, 'diajukan_oleh' => $oleh]);
                $h['izin'] += count($tgl);
            }
        });
        $apa = $nilai === 'libur' ? 'tidak masuk' : RosterJadwal::label($nilai);
        if ($h['ubah']) {
            Audit::catat('jadwal_kantor.atur', null, null, 'Jadwal ' . $kantor->nama . ' → ' . $apa . ': '
                . collect($kabar)->map(fn ($t, $uid) => $anak[$uid]->name . ' (' . self::labelTanggal($t) . ')')->implode(', '));
        }
        foreach ($kabar as $uid => $t) {
            self::kabari([$uid], $nilai === 'libur' ? 'Jadwal Anda diubah: tidak masuk' : 'Anda dijadwalkan di ' . $kantor->nama, $apa . ': ' . self::labelTanggal($t), 'jadwal-saya.index');
        }
        foreach ($diambil as $area => $orang) {
            [$ids, $rute] = self::pemegang((int) $area);
            self::kabari($ids->reject(fn ($id) => (int) $id === $oleh), 'Jadwal magang diambil alih ' . $kantor->nama,
                collect($orang)->map(fn ($t, $uid) => $anak[$uid]->name . ' (' . self::labelTanggal($t) . ')')->implode(', ') . ', oleh ' . (self::nama()[$oleh] ?? 'admin'), $rute);
        }
        foreach ($minta as $m) {
            Audit::catat('jadwal_kantor.izin', $m, null, 'Minta izin jadwal ' . $anak[$m->user_id]->name . ' (' . $m->labelTanggal() . ') untuk ' . $kantor->nama);
            [$ids, $rute] = self::pemegang($m->dari_area_id);
            self::kabari($ids, $kantor->nama . ' meminta ' . $anak[$m->user_id]->name, $m->labelTanggal() . ($m->alasan ? ' · ' . $m->alasan : ''), $rute);
        }

        return $h;
    }

    private static function pasang(int $uid, Carbon $d, string $nilai, AbsenArea $kantor, int $oleh, bool $pic): void
    {
        if (RosterJadwal::atur($uid, $d, $nilai) === 'kunci') {
            throw new InvalidArgumentException('Jadwal ' . (self::nama()[$uid] ?? '') . ' ' . $d->format('d-m-Y') . ' baru saja dikunci. Muat ulang halaman.');
        }
        app()->forgetInstance('jadwal_kantor.diubah'); // pemegang lama sudah dikabari sebagai ambil alih
        if ($nilai !== 'libur') {
            KantorModel::updateOrCreate(['user_id' => $uid, 'tanggal' => $d->toDateString()], ['area_id' => $kantor->id, 'oleh' => $oleh, 'oleh_pic' => $pic]);
        }
    }

    // ================================================================ izin mengambil anak dari kantor lain

    /** Permintaan yang harus diputuskan pemegang kantor ini (null = semua kantor, untuk admin magang). */
    public static function izinMasuk(?AbsenArea $kantor): Collection
    {
        return ! self::tersedia() ? collect() : JadwalKantorIzin::with('shift')->where('status', 'menunggu')
            ->when($kantor, fn ($q) => $q->where('dari_area_id', $kantor->id))->orderBy('id')->get()->reject->lewat()->values();
    }

    public static function putuskan(JadwalKantorIzin $m, bool $setuju, ?string $catatan): string
    {
        $oleh = (int) session('user_id');
        $kantor = KantorLaporan::daftar()->get($m->ke_area_id);
        $nama = self::nama()[$m->user_id] ?? '';
        $pasang = [];
        DB::transaction(function () use ($m, $setuju, $catatan, $oleh, $kantor, &$pasang) {
            $m = JadwalKantorIzin::lockForUpdate()->findOrFail($m->id);
            if ($m->status !== 'menunggu') {
                throw new InvalidArgumentException('Permintaan ini sudah diputuskan.');
            }
            if ($setuju) {
                if (! $kantor || ! self::anak()->has($m->user_id) || ! ShiftKerja::whereKey($m->shift_kerja_id)->exists()) {
                    throw new InvalidArgumentException('Kantor, shift, atau anak magang ini sudah tidak aktif. Tolak saja permintaannya.');
                }
                foreach ($m->tanggal as $t) {
                    $k = self::keadaan($m->user_id, $d = Carbon::parse($t));
                    // sudah dipindah ke kantor ketiga sejak diminta: izin kantor ini tidak berlaku lagi untuk tanggal itu
                    if (! $k['kunci'] && (! $k['area'] || in_array($k['area']->id, [$m->dari_area_id, $m->ke_area_id], true))) {
                        self::pasang($m->user_id, $d, 'shift:' . $m->shift_kerja_id, $kantor, (int) $m->diajukan_oleh, true);
                        $pasang[] = $t;
                    }
                }
                if (! $pasang) {
                    throw new InvalidArgumentException('Semua tanggalnya sudah tidak bisa diubah (lewat, cuti, sudah absen, atau pindah kantor lain). Tolak saja permintaannya.');
                }
            }
            $m->update(['status' => $setuju ? 'disetujui' : 'ditolak', 'diputus_oleh' => $oleh, 'diputus_at' => now(), 'catatan_putus' => $catatan ? mb_substr($catatan, 0, 255) : null]);
        });
        $hasil = $setuju ? 'disetujui' : 'ditolak';
        $tgl = self::labelTanggal($pasang ?: $m->tanggal);
        Audit::catat('jadwal_kantor.izin_putus', $m, null, 'Permintaan ' . ($kantor->nama ?? 'kantor') . ' untuk ' . $nama . ' (' . $tgl . ') ' . $hasil . ($catatan ? ' · ' . $catatan : ''));
        self::kabari([$m->diajukan_oleh], 'Permintaan ' . $nama . ' ' . $hasil, $tgl . ($catatan ? ' · ' . $catatan : ''), PicMagang::kantorDipegang((int) $m->diajukan_oleh) ? 'pic-jadwal.index' : null);
        if ($pasang) {
            self::kabari([$m->user_id], 'Anda dijadwalkan di ' . $kantor->nama, RosterJadwal::label('shift:' . $m->shift_kerja_id) . ': ' . $tgl, 'jadwal-saya.index');
        }
        $sisa = $setuju ? count($m->tanggal) - count($pasang) : 0;

        return 'Permintaan ' . $nama . ' ' . $hasil . ($setuju ? ': ' . $tgl . ' dipindah ke ' . $kantor->nama . '.' : '.') . ($sisa ? ' ' . $sisa . ' tanggal dilewati karena sudah berubah.' : '');
    }

    /** Pemegang jadwal sebuah kantor: PIC-nya, atau admin magang. @return array{0: Collection, 1: string} */
    private static function pemegang(int $area): array
    {
        $pic = PicMagang::daftar()->filter(fn ($a) => (int) $a === $area)->keys();
        if ($pic->isNotEmpty()) {
            return [$pic, 'pic-jadwal.index'];
        }
        $p = DivisiMagang::pengelolaAktif();

        return [($p->isNotEmpty() ? $p : DivisiMagang::evaluator())->pluck('id'), 'magang-jadwal.kantor'];
    }

    // ================================================================ jadwal yang diubah lewat kalender admin magang

    /** Dipanggil RosterJadwal::atur sebelum jadwal diubah: ingat jadwal buatan PIC supaya PIC-nya bisa dikabari. */
    public static function sebelumDiubah(int $uid, Carbon $d, string $nilai, string $sebelum): void
    {
        $b = $nilai === $sebelum ? null : self::baris($uid, $d);
        if (! $b) {
            return;
        }
        if ($b->oleh_pic && $b->oleh !== (int) session('user_id')) {
            $catat = app()->bound('jadwal_kantor.diubah') ? app('jadwal_kantor.diubah') : [];
            $catat[$b->oleh][$uid][] = $d->toDateString();
            app()->instance('jadwal_kantor.diubah', $catat);
        }
        if (! str_starts_with($nilai, 'shift:')) {
            self::lepas($uid, $d);
        }
    }

    /** Kabari PIC yang jadwal buatannya baru saja diubah admin magang. */
    public static function kabariDiubah(): void
    {
        $catat = app()->bound('jadwal_kantor.diubah') ? app('jadwal_kantor.diubah') : [];
        app()->forgetInstance('jadwal_kantor.diubah');
        foreach ($catat as $pic => $orang) {
            self::kabari([$pic], 'Jadwal yang Anda buat diubah admin magang', collect($orang)->map(fn ($t, $uid) => (self::nama()[$uid] ?? '') . ' (' . self::labelTanggal($t) . ')')->implode(', '),
                PicMagang::kantorDipegang((int) $pic) ? 'pic-jadwal.index' : null);
        }
    }

    // ================================================================

    public static function labelTanggal(array $tanggal): string
    {
        sort($tanggal);
        $t = array_map(fn ($x) => Carbon::parse($x)->format('d-m'), $tanggal);

        return implode(', ', array_slice($t, 0, 8)) . (count($t) > 8 ? ' dan ' . (count($t) - 8) . ' tanggal lain' : '');
    }

    private static function kabari(iterable $ids, string $judul, ?string $isi, ?string $rute): void
    {
        try {
            PushWeb::catat($ids, 'jadwal', $judul, $isi, $rute ? route($rute) : null);
        } catch (\Throwable $e) {
            Log::info('Notifikasi jadwal kantor gagal: ' . $e->getMessage());
        }
    }
}

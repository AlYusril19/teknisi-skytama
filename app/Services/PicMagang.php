<?php

namespace App\Services;

use App\Models\AbsenArea;
use App\Models\AbsenCatatan;
use App\Models\AbsenIzin;
use App\Models\Absensi as AbsensiModel;
use App\Models\AbsenWajah as WajahModel;
use App\Models\PeranUser;
use App\Models\PicMagang as PicModel;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PIC magang per kantor (permintaan owner 29 Des 2026): anak magang yang mengurus absensi & jadwal anak magang lain di kantornya.
 *
 * - Ditunjuk admin magang di Absensi Magang > PIC kantor. Hanya role efektif Magang yang akunnya aktif; kantor pusat atau cabang.
 * - Yang diurus: anggota magang yang tanggal itu dijadwalkan di kantornya (JadwalKantor); tanpa catatan jadwal, yang kantornya sama. Kantor anak magang = kantor tetapnya, atau kantor absen sah terakhirnya.
 *   Belum diketahui kantornya = diurus admin magang.
 * - PIC tidak mengurus absennya sendiri maupun absen PIC lain; itu tetap admin magang.
 * - Cuti, KPI, dan jadwal tetap mingguan tetap admin magang; area kerja admin Skytama.
 */
class PicMagang
{
    public static function tersedia(): bool
    {
        if (! app()->bound('pic_magang.tersedia')) {
            try {
                $ada = DivisiMagang::siap() && KantorLaporan::tersedia() && Schema::hasTable('pic_magang');
            } catch (\Throwable $e) {
                $ada = false;
            }
            app()->instance('pic_magang.tersedia', $ada);
        }

        return (bool) app('pic_magang.tersedia');
    }

    public static function lupakan(): void
    {
        app()->forgetInstance('pic_magang.daftar');
    }

    /** Kantor yang bisa punya PIC. @return Collection<int, AbsenArea> */
    public static function kantor(): Collection
    {
        return KantorLaporan::daftar();
    }

    /** Anak magang yang bisa ditunjuk: akun aktif, role efektif Magang (admin magang sudah mengurus semuanya). */
    public static function calon(): Collection
    {
        $atur = PeranUser::pluck('peran_kode', 'user_id');

        return User::aktif()->whereIn('id', DivisiMagang::anggota())->orderBy('name')->get(['id', 'name', 'role'])
            ->filter(fn ($u) => ($atur[$u->id] ?? $u->role) === 'magang')->values();
    }

    /** PIC yang berlaku sekarang: user_id => id area kantor. */
    public static function daftar(): Collection
    {
        if (! app()->bound('pic_magang.daftar')) {
            $pic = self::tersedia() ? PicModel::pluck('area_id', 'user_id') : collect();
            app()->instance('pic_magang.daftar', $pic->isEmpty() ? $pic
                : $pic->only(self::calon()->pluck('id')->all())->filter(fn ($area) => self::kantor()->has((int) $area)));
        }

        return app('pic_magang.daftar');
    }

    /** Kantor yang dipegang pengguna ini; null = bukan PIC. */
    public static function kantorDipegang(?int $uid): ?AbsenArea
    {
        return $uid && ($area = self::daftar()->get($uid)) ? self::kantor()->get((int) $area) : null;
    }

    /**
     * Kantor tiap anggota magang yang sudah diketahui.
     *
     * @param int[]|null $ids
     * @return Collection<int, array{area: AbsenArea, sumber: string}> sumber: tetap | absen
     */
    public static function kantorAnggota(?array $ids = null): Collection
    {
        if (! self::tersedia()) {
            return collect();
        }
        $ids ??= DivisiMagang::anggota();
        $hasil = collect();
        foreach ($ids as $id) {
            if ($area = KantorLaporan::kantorArea(KantorLaporan::tetap()->get($id))) {
                $hasil[$id] = ['area' => $area, 'sumber' => 'tetap'];
            }
        }
        $sisa = array_values(array_diff($ids, $hasil->keys()->all()));
        $terakhir = $sisa ? KantorLaporan::absenDiKantor()->whereIn('user_id', $sisa)->groupBy('user_id')->selectRaw('user_id, max(tanggal) tanggal') : null;
        if ($terakhir) {
            KantorLaporan::absenDiKantor()->joinSub($terakhir, 't', fn ($j) => $j->on('t.user_id', '=', 'absensi.user_id')->on('t.tanggal', '=', 'absensi.tanggal'))
                ->get(['absensi.user_id', 'absensi.masuk_area_id'])
                ->each(function ($a) use ($hasil) {
                    $hasil[(int) $a->user_id] = ['area' => KantorLaporan::kantorArea($a->masuk_area_id), 'sumber' => 'absen'];
                });
        }

        return $hasil;
    }

    /** Anak magang yang absensinya diurus PIC ini. @return int[] */
    public static function anggota(?int $pic): array
    {
        $kantor = self::kantorDipegang($pic);
        if (! $kantor) {
            return [];
        }

        return self::kantorAnggota(array_values(array_diff(DivisiMagang::anggota(), self::daftar()->keys()->map(fn ($x) => (int) $x)->all())))
            ->filter(fn ($k) => $k['area']->id === $kantor->id)->keys()->map(fn ($x) => (int) $x)->all();
    }

    /** Kantor yang mengurus orang ini pada satu tanggal: kantor tempat ia dijadwalkan, atau kantornya sendiri. */
    private static function kantorPada(int $uid, $tanggal, Collection $rumah): ?int
    {
        return ($tanggal ? JadwalKantor::baris($uid, $tanggal)?->area_id : null) ?? ($rumah->get($uid)['area']->id ?? null);
    }

    /** Anak magang yang absensinya diurus PIC ini pada satu tanggal. @return int[] */
    public static function anggotaPada(?int $pic, $tanggal): array
    {
        $kantor = self::kantorDipegang($pic);
        if (! $kantor) {
            return [];
        }
        $rumah = self::kantorAnggota();

        return array_values(array_filter(DivisiMagang::anggota(), fn ($id) => ! self::daftar()->has($id) && self::kantorPada($id, $tanggal, $rumah) === $kantor->id));
    }

    /** Saring baris ber-user_id & tanggal (absen, izin, catatan) ke yang diurus PIC ini. */
    public static function saringBaris(?int $pic, Collection $baris): Collection
    {
        $kantor = self::kantorDipegang($pic);
        $rumah = $kantor ? self::kantorAnggota() : collect();

        return $baris->filter(fn ($b) => $kantor && ! self::daftar()->has((int) $b->user_id) && DivisiMagang::adalahAnggota($b->user_id)
            && self::kantorPada((int) $b->user_id, $b->tanggal, $rumah) === $kantor->id)->values();
    }

    /** PIC yang mengurus absensi orang ini; kosong = admin magang. @return int[] */
    public static function untuk(int $uid, $tanggal = null): array
    {
        if (self::daftar()->isEmpty() || self::daftar()->has($uid) || ! DivisiMagang::adalahAnggota($uid)) {
            return [];
        }
        $kantor = self::kantorPada($uid, $tanggal, self::kantorAnggota([$uid]));

        return $kantor ? self::daftar()->filter(fn ($area) => (int) $area === $kantor)->keys()->map(fn ($x) => (int) $x)->all() : [];
    }

    /**
     * Penerima kabar absensi seorang anak magang: PIC kantornya, atau admin magang (tanpa admin magang: evaluator Skytama).
     *
     * @return array{0: Collection, 1: string} id penerima dan nama route halaman absensinya
     */
    public static function penerima(?int $uid, $tanggal = null): array
    {
        if ($uid && $pic = self::untuk($uid, $tanggal)) {
            return [collect($pic), 'pic-absensi.index'];
        }
        $p = DivisiMagang::pengelolaAktif();

        return [($p->isNotEmpty() ? $p : DivisiMagang::evaluator())->pluck('id'), 'magang-absensi.index'];
    }

    /** Jumlah yang menunggu keputusan PIC ini (lencana menu). */
    public static function menunggu(int $pic): int
    {
        $ids = array_values(array_diff(DivisiMagang::anggota(), self::daftar()->keys()->all()));
        $hitung = fn ($q) => self::saringBaris($pic, $q->whereIn('user_id', $ids)->get(['id', 'user_id', 'tanggal']))->count();

        return $hitung(AbsensiModel::where(fn ($q) => $q->where('masuk_sah', 'menunggu')->orWhere('pulang_sah', 'menunggu')))
            + (AbsenWajah::siap() ? WajahModel::whereIn('user_id', self::anggota($pic))->where('status', 'menunggu')->count() : 0)
            + (IzinAbsen::siap() ? $hitung(AbsenIzin::where('status', 'menunggu')) : 0)
            + (CatatanAbsen::siap() ? $hitung(AbsenCatatan::where('status', 'diajukan')) : 0);
    }

    /**
     * Simpan penunjukan.
     *
     * @param array<int, int> $pilihan user_id => id area kantor (0 = bukan PIC)
     * @return int jumlah orang yang berubah
     */
    public static function simpan(array $pilihan): int
    {
        $nama = self::calon()->pluck('name', 'id');
        $kantor = self::kantor();
        $lama = self::daftar();
        $berubah = collect($pilihan)->map(fn ($v) => (int) $v)
            ->filter(fn ($v, $id) => $nama->has($id) && ($v === 0 || $kantor->has($v)) && $v !== (int) $lama->get($id));
        if ($berubah->isEmpty()) {
            return 0;
        }
        DB::transaction(fn () => $berubah->each(fn ($area, $id) => $area
            ? PicModel::updateOrCreate(['user_id' => $id], ['area_id' => $area, 'diubah_oleh' => session('user_id')])
            : PicModel::where('user_id', $id)->get()->each->delete()));
        $sebut = fn ($area) => $kantor->get((int) $area)->nama ?? 'bukan PIC';
        Audit::catat('magang.pic', null, null, 'PIC magang diubah: ' . $berubah->map(fn ($v, $id) => $nama[$id] . ' (' . $sebut($v) . ')')->implode(', '),
            $berubah->map(fn ($v, $id) => $sebut($lama->get($id)))->all(), $berubah->map($sebut)->all());
        foreach ($berubah as $id => $area) {
            try {
                $area
                    ? PushWeb::catat([$id], 'absensi', 'Anda ditunjuk sebagai PIC magang ' . $sebut($area), 'Buka menu Absensi Magang Kantor dan Jadwal Magang Kantor untuk mengurus anak magang di kantor itu.', route('pic-absensi.index'))
                    : PushWeb::catat([$id], 'absensi', 'Tugas Anda sebagai PIC magang ' . $sebut($lama->get($id)) . ' sudah selesai', null, route('teknisi.index'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::info('Notifikasi PIC magang gagal: ' . $e->getMessage());
            }
        }

        return $berubah->count();
    }
}

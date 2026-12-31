<?php

namespace App\Services;

use App\Models\AbsenIzin;
use App\Models\Absensi as AbsensiModel;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Absensi tahap A3 (docs/RANCANGAN-ABSENSI.md): izin telat / setengah hari.
 * - Staf mengajukan sebelum shift mulai (izin telat dibatasi per bulan); admin menyetujui tanpa potongan / potongan ringan.
 * - Admin bisa mencatat izin lewat telepon (langsung disetujui, boleh setelah kejadian, tidak kena batas bulanan).
 * - Izin menunggu / disetujui mencegah "tidak hadir" karena telat; setengah hari menggeser batas masuk ke pertengahan shift.
 */
class IzinAbsen
{
    private static ?bool $siap = null;

    public static function siap(): bool
    {
        try {
            return self::$siap ??= Absensi::siap() && Schema::hasTable('absen_izin') && Schema::hasColumn('absensi', 'izin_id');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function reset(): void
    {
        self::$siap = null;
    }

    /** Izin yang berlaku (menunggu / disetujui) untuk satu orang pada satu tanggal shift. */
    public static function berlaku(int $uid, Carbon $d): ?AbsenIzin
    {
        if (! self::siap()) {
            return null;
        }

        return AbsenIzin::where('user_id', $uid)->whereDate('tanggal', $d->toDateString())
            ->whereIn('status', ['menunggu', 'disetujui'])->orderByDesc('id')->first();
    }

    /** @return array<int, array<string, AbsenIzin>> [user_id][Y-m-d] */
    public static function peta(array $ids, Carbon $dari, Carbon $sampai): array
    {
        if (! self::siap() || ! $ids) {
            return [];
        }
        $hasil = [];
        AbsenIzin::whereIn('user_id', $ids)->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->whereIn('status', ['menunggu', 'disetujui'])->orderBy('id')->get()
            ->each(function ($i) use (&$hasil) {
                $hasil[$i->user_id][$i->tanggal->toDateString()] = $i;
            });

        return $hasil;
    }

    /**
     * Shift yang masih bisa diajukan izinnya (belum mulai), 7 hari ke depan.
     *
     * @return array<int, array{tanggal: Carbon, label: string, mulai: Carbon}>
     */
    public static function pilihanTanggal(int $uid, ?Carbon $t = null): array
    {
        $t ??= now();
        $hasil = [];
        for ($i = -1; $i <= 7; $i++) {
            $d = $t->copy()->startOfDay()->addDays($i);
            $j = Absensi::jadwalHari($uid, $d);
            if ($j && $j['kerja'] && $t->lt($j['mulai'])) {
                $hasil[] = ['tanggal' => $d, 'label' => $j['label'], 'mulai' => $j['mulai']];
            }
        }

        return $hasil;
    }

    /** Jumlah izin telat yang diajukan staf sendiri dalam bulan tanggal itu (menunggu / disetujui). */
    public static function jumlahBulan(int $uid, Carbon $d): int
    {
        return AbsenIzin::where('user_id', $uid)->where('jenis', 'telat')->whereNull('dicatat_oleh')
            ->whereIn('status', ['menunggu', 'disetujui'])
            ->whereBetween('tanggal', [$d->copy()->startOfMonth()->toDateString(), $d->copy()->endOfMonth()->toDateString()])->count();
    }

    /**
     * Staf mengajukan izin telat / setengah hari, sebelum shift mulai.
     *
     * @param array{tanggal: string, jenis: string, alasan: string, jam_tiba?: ?string, lat?: mixed, lng?: mixed} $d
     *
     * @throws InvalidArgumentException
     */
    public static function ajukan(int $uid, array $d, ?Carbon $t = null): AbsenIzin
    {
        $t ??= now();
        if (! isset(AbsenIzin::JENIS[$d['jenis'] ?? ''])) {
            throw new InvalidArgumentException('Jenis izin tidak dikenal.');
        }
        $pilihan = collect(self::pilihanTanggal($uid, $t))->first(fn ($p) => $p['tanggal']->toDateString() === ($d['tanggal'] ?? ''));
        if (! $pilihan) {
            throw new InvalidArgumentException('Izin hanya bisa diajukan untuk shift yang belum dimulai. Bila shift sudah berjalan, hubungi admin.');
        }
        $tanggal = $pilihan['tanggal'];
        if (self::berlaku($uid, $tanggal)) {
            throw new InvalidArgumentException('Sudah ada izin untuk shift ' . $tanggal->format('d-m-Y') . '.');
        }
        if ($d['jenis'] === 'telat') {
            $maks = Absensi::angka('absen_maks_izin_telat');
            if (self::jumlahBulan($uid, $tanggal) >= $maks) {
                throw new InvalidArgumentException('Batas izin telat bulan ini (' . $maks . ' kali) sudah tercapai. Hubungi admin.');
            }
            if (empty($d['jam_tiba'])) {
                throw new InvalidArgumentException('Isi perkiraan jam tiba.');
            }
        }
        $izin = AbsenIzin::create([
            'user_id' => $uid,
            'divisi' => Absensi::divisi($uid),
            'tanggal' => $tanggal->toDateString(),
            'jenis' => $d['jenis'],
            'jam_tiba' => $d['jenis'] === 'telat' ? $d['jam_tiba'] : null,
            'alasan' => mb_substr(trim($d['alasan']), 0, 500),
            'lat' => is_numeric($d['lat'] ?? null) ? (float) $d['lat'] : null,
            'lng' => is_numeric($d['lng'] ?? null) ? (float) $d['lng'] : null,
            'status' => 'menunggu',
        ]);
        $nama = User::where('id', $uid)->value('name') ?? ('#' . $uid);
        self::kabariAdmin($izin->divisi, AbsenIzin::JENIS[$izin->jenis] . ' ' . $nama . ' ' . $tanggal->format('d-m-Y') . ' menunggu persetujuan',
            $izin->alasan, 'izin', $uid, $tanggal);
        self::setelahBerubah($izin);

        return $izin;
    }

    /** Admin mencatat izin lewat telepon: langsung disetujui, boleh setelah kejadian. Izin berlaku lain dibatalkan. */
    public static function catatTelepon(int $oleh, int $uid, Carbon $tanggal, string $jenis, string $alasan, string $potongan): AbsenIzin
    {
        if (! isset(AbsenIzin::JENIS[$jenis]) || ! isset(AbsenIzin::POTONGAN[$potongan])) {
            throw new InvalidArgumentException('Jenis izin / potongan tidak dikenal.');
        }
        $j = Absensi::jadwalHari($uid, $tanggal);
        if (! $j || ! $j['kerja']) {
            throw new InvalidArgumentException('Orang ini tidak punya shift kerja pada ' . $tanggal->format('d-m-Y') . '.');
        }
        AbsenIzin::where('user_id', $uid)->whereDate('tanggal', $tanggal->toDateString())->whereIn('status', ['menunggu', 'disetujui'])
            ->update(['status' => 'batal', 'catatan_putus' => 'Diganti izin lewat telepon', 'updated_at' => now()]);
        $izin = AbsenIzin::create([
            'user_id' => $uid,
            'divisi' => Absensi::divisi($uid),
            'tanggal' => $tanggal->toDateString(),
            'jenis' => $jenis,
            'alasan' => mb_substr(trim($alasan), 0, 500),
            'status' => 'disetujui',
            'potongan' => $potongan,
            'dicatat_oleh' => $oleh,
            'putus_oleh' => $oleh,
            'putus_at' => now(),
        ]);
        $nama = User::where('id', $uid)->value('name') ?? ('#' . $uid);
        Audit::catat('absensi.izin', $izin, null, AbsenIzin::JENIS[$jenis] . ' lewat telepon dicatat untuk ' . $nama . ' ' . $tanggal->format('d-m-Y') . ' (' . AbsenIzin::POTONGAN[$potongan] . ')');
        self::kabariStaf($izin, AbsenIzin::JENIS[$jenis] . ' ' . $tanggal->format('d-m-Y') . ' dicatat admin', AbsenIzin::POTONGAN[$potongan] . '.');
        self::setelahBerubah($izin);

        return $izin;
    }

    public static function putuskan(AbsenIzin $izin, string $keputusan, ?string $potongan, ?string $catatan, int $oleh): void
    {
        if ($izin->status !== 'menunggu') {
            throw new InvalidArgumentException('Izin ini sudah diputuskan.');
        }
        if (! in_array($keputusan, ['disetujui', 'ditolak'], true) || ($keputusan === 'disetujui' && ! isset(AbsenIzin::POTONGAN[$potongan ?? '']))) {
            throw new InvalidArgumentException('Keputusan tidak dikenal.');
        }
        $izin->forceFill([
            'status' => $keputusan,
            'potongan' => $keputusan === 'disetujui' ? $potongan : null,
            'putus_oleh' => $oleh,
            'putus_at' => now(),
            'catatan_putus' => $catatan ? mb_substr($catatan, 0, 255) : null,
        ])->save();
        $nama = User::where('id', $izin->user_id)->value('name') ?? ('#' . $izin->user_id);
        $hasil = $keputusan === 'disetujui' ? 'disetujui (' . strtolower(AbsenIzin::POTONGAN[$potongan]) . ')' : 'ditolak';
        Audit::catat('absensi.izin', $izin, null, AbsenIzin::JENIS[$izin->jenis] . ' ' . $nama . ' ' . $izin->tanggal->format('d-m-Y') . ' ' . $hasil,
            ['status' => 'menunggu'], ['status' => $keputusan, 'potongan' => $izin->potongan]);
        self::kabariStaf($izin, AbsenIzin::JENIS[$izin->jenis] . ' ' . $izin->tanggal->format('d-m-Y') . ' ' . $hasil, $catatan);
        self::setelahBerubah($izin);
    }

    /** Staf membatalkan izin yang belum diputuskan. */
    public static function batal(AbsenIzin $izin, int $uid): void
    {
        if ((int) $izin->user_id !== $uid || $izin->status !== 'menunggu') {
            throw new InvalidArgumentException('Izin ini tidak bisa dibatalkan.');
        }
        $izin->forceFill(['status' => 'batal'])->save();
        self::setelahBerubah($izin);
    }

    /** Status absen & catatan disiplin hari itu dihitung ulang mengikuti izin terbaru. */
    public static function setelahBerubah(AbsenIzin $izin): void
    {
        try {
            $a = AbsensiModel::where('user_id', $izin->user_id)->whereDate('tanggal', $izin->tanggal->toDateString())->first();
            if ($a) {
                Absensi::hitungUlang($a);
            }
        } catch (\Throwable $e) {
            Log::warning('Hitung ulang absen setelah izin gagal: ' . $e->getMessage());
        }
        CatatanAbsen::sinkronAman((int) $izin->user_id, $izin->tanggal);
    }

    /** Kabari penyetuju lingkup orang itu (admin Skytama / PIC magang kantornya / admin magang) dengan tautan ke tab halaman Absensi. */
    public static function kabariAdmin(string $divisi, string $judul, ?string $isi, string $tab, ?int $uid = null, $tanggal = null): void
    {
        try {
            if ($divisi === 'magang') {
                [$ids, $rute] = PicMagang::penerima($uid, $tanggal);
                PushWeb::catat($ids, 'absensi', $judul, $isi,
                    route($rute, ['tab' => $tab]));
            } else {
                PushWeb::catat(Absensi::penyetuju()->pluck('id'), 'absensi', $judul, $isi, route('absensi.index', ['tab' => $tab]));
            }
        } catch (\Throwable $e) {
            Log::info('Notifikasi absensi gagal: ' . $e->getMessage());
        }
    }

    public static function urlStaf(int $uid): string
    {
        $u = User::find($uid, ['id', 'role']);

        return route(HakAkses::portal(HakAkses::peranUntuk($uid, $u?->role)) === 'admin' ? 'absen-saya-admin.index' : 'absen-saya.index');
    }

    private static function kabariStaf(AbsenIzin $izin, string $judul, ?string $isi): void
    {
        try {
            PushWeb::catat([$izin->user_id], 'absensi', $judul, $isi ?: null, self::urlStaf((int) $izin->user_id));
        } catch (\Throwable $e) {
            Log::info('Notifikasi izin absen gagal: ' . $e->getMessage());
        }
    }
}

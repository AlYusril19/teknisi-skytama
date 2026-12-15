<?php

namespace App\Services;

use App\Models\AbsenWajah as WajahModel;
use App\Models\Absensi as AbsensiModel;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Absensi tahap A2 (docs/RANCANGAN-ABSENSI.md): pendaftaran wajah, persetujuan admin, pencocokan, daftar ulang,
 * dan pembersihan selfie lama.
 *
 * - Browser HP menghitung ciri wajah (face-api, 128 angka). Server hanya menyimpan ciri terdaftar (terenkripsi)
 *   dan menghitung jaraknya; ciri terdaftar tidak pernah dikirim kembali ke browser.
 * - Cek kedip dilakukan di browser; hasilnya ikut dicatat. Selfie tetap disimpan sebagai bukti.
 * - Wajah tidak cocok / belum terdaftar / kedaluwarsa = absen tetap tercatat, menunggu persetujuan admin.
 * - Saklar absen_wajah_aktif mati secara default: absen berjalan seperti tahap A1.
 */
class AbsenWajah
{
    public const PANJANG_CIRI = 128;

    public const SAMPEL_MIN = 3;

    public const SAMPEL_MAKS = 5;

    private static ?bool $siap = null;

    public static function siap(): bool
    {
        try {
            return self::$siap ??= Absensi::siap() && Schema::hasTable('absen_wajah') && Schema::hasColumn('absensi', 'masuk_wajah');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function reset(): void
    {
        self::$siap = null;
    }

    /** Pencocokan wajah aktif: absensi aktif, tabel siap, saklar wajah menyala. */
    public static function aktif(): bool
    {
        return Absensi::aktif() && self::siap() && Absensi::get('absen_wajah_aktif') === '1';
    }

    public static function ambang(): float
    {
        $x = (float) Absensi::get('absen_wajah_ambang');

        return $x > 0 ? $x : 0.5;
    }

    // ================================================================ ciri wajah

    /**
     * Baca ciri wajah kiriman browser: satu sampel (array 128 angka) atau daftar sampel.
     *
     * @return array<int, array<int, float>> daftar sampel; kosong bila tidak terbaca
     */
    public static function bacaCiri(?string $json, int $maks = 1): array
    {
        if (! $json) {
            return [];
        }
        $data = json_decode($json, true);
        if (! is_array($data)) {
            return [];
        }
        if (isset($data[0]) && ! is_array($data[0])) {
            $data = [$data];
        }
        $hasil = [];
        foreach (array_slice($data, 0, $maks) as $s) {
            if (! is_array($s) || count($s) !== self::PANJANG_CIRI) {
                return [];
            }
            $baris = [];
            foreach ($s as $v) {
                if (! is_numeric($v) || ! is_finite((float) $v) || abs((float) $v) > 2) {
                    return [];
                }
                $baris[] = round((float) $v, 5);
            }
            $hasil[] = $baris;
        }

        return $hasil;
    }

    public static function jarak(array $a, array $b): float
    {
        $s = 0.0;
        for ($i = 0; $i < self::PANJANG_CIRI; $i++) {
            $d = ($a[$i] ?? 0) - ($b[$i] ?? 0);
            $s += $d * $d;
        }

        return sqrt($s);
    }

    // ================================================================ status pengguna

    /** Pendaftaran yang berlaku (disetujui), termasuk yang sudah kedaluwarsa. */
    public static function terdaftar(int $uid): ?WajahModel
    {
        return WajahModel::where('user_id', $uid)->where('status', 'disetujui')->orderByDesc('id')->first();
    }

    public static function menunggu(int $uid): ?WajahModel
    {
        return WajahModel::where('user_id', $uid)->where('status', 'menunggu')->orderByDesc('id')->first();
    }

    /**
     * Ringkasan untuk halaman staf.
     *
     * @return array{terdaftar: ?WajahModel, menunggu: ?WajahModel, ditolak: ?WajahModel, kedaluwarsa: bool, sisa_hari: ?int, segera: bool}
     */
    public static function statusPengguna(int $uid): array
    {
        $t = self::terdaftar($uid);
        $sisa = $t && $t->berlaku_sampai ? (int) today()->diffInDays($t->berlaku_sampai, false) : null;
        $tolak = WajahModel::where('user_id', $uid)->orderByDesc('id')->first();
        $hasil = [
            'terdaftar' => $t,
            'menunggu' => self::menunggu($uid),
            'ditolak' => $tolak && $tolak->status === 'ditolak' ? $tolak : null,
            'kedaluwarsa' => $t && $sisa !== null && $sisa < 0,
            'sisa_hari' => $sisa,
            'segera' => $t && $sisa !== null && $sisa >= 0 && $sisa <= Absensi::angka('absen_wajah_ingat_hari'),
        ];
        // rekam (ulang) hanya bila belum punya data wajah, ditolak / dihapus admin, atau sudah masa daftar ulang
        $hasil['boleh_daftar'] = ! $hasil['menunggu'] && (! $t || $hasil['ditolak'] || $hasil['kedaluwarsa'] || $hasil['segera']);

        return $hasil;
    }

    /**
     * Cocokkan ciri selfie dengan wajah terdaftar.
     *
     * @return array{0: string, 1: ?float} [hasil, jarak terdekat]
     */
    public static function cocokkan(int $uid, array $sampel): array
    {
        $t = self::terdaftar($uid);
        if (! $t || ! $t->ciri) {
            return ['belum_daftar', null];
        }
        if (! $sampel) {
            return ['tidak_terdeteksi', null];
        }
        $min = null;
        foreach ((array) $t->ciri as $c) {
            $j = self::jarak($sampel[0], (array) $c);
            $min = $min === null ? $j : min($min, $j);
        }
        if ($min === null) {
            return ['belum_daftar', null];
        }
        $min = round($min, 3);
        if ($t->berlaku_sampai && $t->berlaku_sampai->lt(today())) {
            return ['kedaluwarsa', $min];
        }

        return [$min <= self::ambang() ? 'cocok' : 'tidak_cocok', $min];
    }

    /** Alasan "menunggu persetujuan" dari hasil wajah & kedip. */
    public static function alasan(string $hasil, ?float $jarak, bool $kedip): array
    {
        $a = [];
        if ($hasil === 'tidak_cocok') {
            $a[] = 'wajah tidak cocok (jarak ' . number_format((float) $jarak, 2) . ', batas ' . number_format(self::ambang(), 2) . ')';
        } elseif ($hasil !== 'cocok') {
            $a[] = strtolower(AbsensiModel::WAJAH[$hasil] ?? $hasil);
        }
        if (! $kedip && $hasil !== 'tidak_terdeteksi') {
            $a[] = 'tanpa cek gerak wajah (kedip / toleh)';
        }

        return $a;
    }

    // ================================================================ pendaftaran

    /**
     * Staf mendaftarkan wajah. Pendaftaran menunggu sebelumnya diganti; pendaftaran lama yang berlaku tetap dipakai
     * sampai yang baru disetujui.
     *
     * @throws InvalidArgumentException
     */
    public static function daftar(int $uid, array $sampel, UploadedFile $foto): WajahModel
    {
        if (count($sampel) < self::SAMPEL_MIN) {
            throw new InvalidArgumentException('Sampel wajah kurang. Ulangi perekaman dengan wajah terlihat jelas.');
        }
        $f = KompresFoto::kompres($foto, 480);
        $path = 'absensi/wajah/' . $uid . '-' . now()->format('YmdHis') . '-' . bin2hex(random_bytes(6)) . '.' . $f['ext'];
        Storage::disk('local')->put($path, $f['biner']);
        try {
            $w = DB::transaction(function () use ($uid, $sampel, $path) {
                foreach (WajahModel::where('user_id', $uid)->where('status', 'menunggu')->lockForUpdate()->get() as $lama) {
                    self::hapusFoto($lama);
                    $lama->forceFill(['status' => 'diganti', 'ciri' => null])->save();
                }

                return WajahModel::create([
                    'user_id' => $uid,
                    'divisi' => Absensi::divisi($uid),
                    'ciri' => $sampel,
                    'jumlah_sampel' => count($sampel),
                    'foto' => $path,
                    'status' => 'menunggu',
                    'setuju_at' => now(),
                ]);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
        self::kabariMenunggu($w);

        return $w;
    }

    /** Admin menyetujui / menolak pendaftaran wajah. Foto cek dihapus setelah diputuskan. */
    public static function putuskan(WajahModel $w, string $keputusan, ?string $catatan, int $oleh): void
    {
        if (! in_array($keputusan, ['disetujui', 'ditolak'], true)) {
            throw new InvalidArgumentException('Keputusan tidak dikenal.');
        }
        if ($w->status !== 'menunggu') {
            throw new InvalidArgumentException('Pendaftaran wajah ini sudah diputuskan.');
        }
        DB::transaction(function () use ($w, $keputusan, $catatan, $oleh) {
            if ($keputusan === 'disetujui') {
                WajahModel::where('user_id', $w->user_id)->where('status', 'disetujui')->where('id', '!=', $w->id)
                    ->update(['status' => 'diganti', 'ciri' => null, 'updated_at' => now()]);
            }
            $w->forceFill([
                'status' => $keputusan,
                'ciri' => $keputusan === 'disetujui' ? $w->ciri : null,
                'berlaku_sampai' => $keputusan === 'disetujui' ? today()->addDays(max(1, Absensi::angka('absen_wajah_berlaku_hari'))) : null,
                'putus_oleh' => $oleh,
                'putus_at' => now(),
                'catatan_putus' => $catatan ? mb_substr($catatan, 0, 255) : null,
            ])->save();
        });
        self::hapusFoto($w);
        $w->forceFill(['foto' => null])->save();

        $nama = User::where('id', $w->user_id)->value('name') ?? ('#' . $w->user_id);
        Audit::catat('absensi.wajah', $w, null, 'Pendaftaran wajah ' . $nama . ' ' . ($keputusan === 'disetujui' ? 'disetujui' : 'ditolak'),
            ['status' => 'menunggu'], ['status' => $keputusan]);
        try {
            PushWeb::catat([$w->user_id], 'absensi', 'Pendaftaran wajah ' . ($keputusan === 'disetujui' ? 'disetujui' : 'ditolak'),
                $keputusan === 'disetujui' ? 'Berlaku sampai ' . $w->berlaku_sampai->format('d-m-Y') . '.' : ($catatan ?: 'Silakan daftar ulang.'),
                self::urlStaf($w->user_id));
        } catch (\Throwable $e) {
            Log::info('Notifikasi wajah gagal: ' . $e->getMessage());
        }
    }

    /** Admin menghapus pendaftaran wajah yang berlaku (mis. HP diganti / data salah). Staf harus mendaftar ulang. */
    public static function hapus(WajahModel $w, int $oleh): void
    {
        $lama = $w->status;
        self::hapusFoto($w);
        $w->forceFill(['status' => 'dihapus', 'ciri' => null, 'foto' => null, 'putus_oleh' => $oleh, 'putus_at' => now()])->save();
        $nama = User::where('id', $w->user_id)->value('name') ?? ('#' . $w->user_id);
        Audit::catat('absensi.wajah', $w, null, 'Data wajah ' . $nama . ' dihapus admin', ['status' => $lama], ['status' => 'dihapus']);
    }

    public static function urlStaf(int $uid): string
    {
        $u = User::find($uid, ['id', 'role']);

        return route(HakAkses::portal(HakAkses::peranUntuk($uid, $u?->role)) === 'admin' ? 'absen-saya-admin.wajah' : 'absen-saya.wajah');
    }

    private static function kabariMenunggu(WajahModel $w): void
    {
        try {
            $nama = User::where('id', $w->user_id)->value('name') ?? ('#' . $w->user_id);
            $judul = 'Pendaftaran wajah ' . $nama . ' menunggu persetujuan';
            if ($w->divisi === 'magang') {
                $p = DivisiMagang::pengelolaAktif();
                PushWeb::catat(($p->isNotEmpty() ? $p : DivisiMagang::evaluator())->pluck('id'), 'absensi', $judul, null,
                    route('magang-absensi.index', ['tab' => 'wajah']));
            } else {
                PushWeb::catat(Absensi::penyetuju()->pluck('id'), 'absensi', $judul, null, route('absensi.index', ['tab' => 'wajah']));
            }
        } catch (\Throwable $e) {
            Log::info('Notifikasi wajah gagal: ' . $e->getMessage());
        }
    }

    private static function hapusFoto(WajahModel $w): void
    {
        if ($w->foto) {
            try {
                Storage::disk('local')->delete($w->foto);
            } catch (\Throwable $e) {
                Log::info('Hapus foto wajah gagal: ' . $e->getMessage());
            }
        }
    }

    // ================================================================ pembersihan

    /**
     * Hapus selfie absen yang lebih tua dari absen_foto_simpan_hari (catatan absen tetap), data wajah akun nonaktif,
     * dan foto cek pendaftaran yang tertinggal.
     *
     * @return array{selfie: int, wajah: int}
     */
    public static function bersihkan(?Carbon $t = null): array
    {
        $t ??= now();
        $hasil = ['selfie' => 0, 'wajah' => 0];
        if (! Absensi::siap()) {
            return $hasil;
        }
        $hari = max(7, Absensi::angka('absen_foto_simpan_hari'));
        $batas = $t->copy()->startOfDay()->subDays($hari)->toDateString();
        $disk = Storage::disk('local');
        AbsensiModel::where('tanggal', '<', $batas)
            ->where(fn ($q) => $q->whereNotNull('masuk_foto')->orWhereNotNull('pulang_foto'))
            ->orderBy('id')->chunkById(200, function ($baris) use ($disk, &$hasil) {
                foreach ($baris as $a) {
                    $ubah = [];
                    foreach (['masuk', 'pulang'] as $j) {
                        if ($a->{$j . '_foto'}) {
                            try {
                                $disk->delete($a->{$j . '_foto'});
                            } catch (\Throwable $e) {
                                Log::info('Hapus selfie gagal: ' . $e->getMessage());
                            }
                            $ubah[$j . '_foto'] = null;
                            $hasil['selfie']++;
                        }
                    }
                    $a->forceFill($ubah)->saveQuietly();
                }
            });

        if (self::siap()) {
            $aktif = User::aktif()->pluck('id')->map(fn ($x) => (int) $x)->all();
            WajahModel::whereIn('status', ['menunggu', 'disetujui'])->whereNotIn('user_id', $aktif ?: [0])->get()
                ->each(function ($w) use (&$hasil) {
                    self::hapusFoto($w);
                    $w->forceFill(['status' => 'dihapus', 'ciri' => null, 'foto' => null, 'catatan_putus' => 'Akun nonaktif'])->save();
                    $hasil['wajah']++;
                });
            // foto cek yang tertinggal (mis. gagal hapus saat diputuskan)
            WajahModel::whereNotIn('status', ['menunggu'])->whereNotNull('foto')->get()->each(function ($w) {
                self::hapusFoto($w);
                $w->forceFill(['foto' => null])->save();
            });
        }

        return $hasil;
    }
}

<?php

namespace App\Services;

use App\Models\AbsenCatatan;
use App\Models\AbsenIzin;
use App\Models\Absensi as AbsensiModel;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Absensi tahap A3 (docs/RANCANGAN-ABSENSI.md): catatan disiplin absen + tanda urgensi.
 * - Catatan dibuat / diperbarui otomatis dari rekap (telat lewat toleransi, tidak hadir, lupa absen pulang, pulang cepat):
 *   saat absen, saat izin / absen diputuskan, dan tiap jam lewat perintah absen:catatan.
 * - Izin telat disetujui "tanpa potongan" = catatan telat otomatis dikecualikan; "potongan ringan" = bobot ringan.
 * - Staf mengajukan alasan; admin mengecualikan atau menyatakan tetap berlaku. Pengurangan KPI dihitung di tahap A5.
 */
class CatatanAbsen
{
    public const OTOMATIS = 'Izin telat tanpa potongan';

    private static ?bool $siap = null;

    public static function siap(): bool
    {
        try {
            return self::$siap ??= IzinAbsen::siap() && Schema::hasTable('absen_catatan');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function reset(): void
    {
        self::$siap = null;
    }

    /** sinkron() tanpa pernah menggagalkan alur pemanggil (absen tetap tercatat walau catatan gagal). */
    public static function sinkronAman(int $uid, Carbon $d, ?Carbon $t = null): void
    {
        try {
            self::sinkron($uid, $d, $t);
        } catch (\Throwable $e) {
            Log::warning('Sinkron catatan absen gagal: ' . $e->getMessage());
        }
    }

    /** Samakan catatan disiplin satu orang pada satu tanggal shift dengan keadaan absennya sekarang. */
    public static function sinkron(int $uid, Carbon $d, ?Carbon $t = null): void
    {
        if (! Absensi::aktif() || ! self::siap()) {
            return;
        }
        $t ??= now();
        $d = $d->copy()->startOfDay();
        $mulai = Absensi::get('absen_mulai');
        if ($mulai && $d->toDateString() < $mulai) {
            return;
        }
        $a = AbsensiModel::where('user_id', $uid)->whereDate('tanggal', $d->toDateString())->first();
        $x = Absensi::rekapOrang($uid, $d, $a, $t);

        $mau = []; // jenis => [menit, bobot, kecuali]
        if (in_array($x['keadaan'], ['hadir', 'menunggu'], true) && $a) {
            if ($a->status === 'telat') {
                $menit = max(1, $a->menit_telat - Absensi::angka('absen_toleransi_menit'));
                $izin = $a->izin_id ? AbsenIzin::find($a->izin_id) : null;
                $disetujui = $izin && $izin->status === 'disetujui';
                $mau['telat'] = [$menit, $disetujui && $izin->potongan === 'ringan' ? 'ringan' : 'penuh', $disetujui && $izin->potongan === 'tanpa'];
            }
            if ($x['lupa_pulang']) {
                $mau['lupa_pulang'] = [0, 'penuh', false];
            }
            if ($x['pulang_cepat']) {
                $mau['pulang_cepat'] = [(int) $a->menit_pulang_cepat, 'penuh', false];
            }
        }
        if ($x['keadaan'] === 'tidak_hadir') {
            $mau['tidak_hadir'] = [0, 'penuh', false];
        }

        $ada = AbsenCatatan::where('user_id', $uid)->whereDate('tanggal', $d->toDateString())->get()->keyBy('jenis');
        foreach ($ada as $jenis => $c) {
            if (! isset($mau[$jenis])) {
                $c->delete(); // keadaan berubah (izin disetujui, absen disetujui, dsb.)
            }
        }
        foreach ($mau as $jenis => [$menit, $bobot, $kecuali]) {
            $c = $ada[$jenis] ?? null;
            if (! $c) {
                $c = AbsenCatatan::create([
                    'user_id' => $uid, 'divisi' => Absensi::divisi($uid), 'absensi_id' => $a?->id, 'tanggal' => $d->toDateString(),
                    'jenis' => $jenis, 'menit' => $menit, 'bobot' => $bobot,
                    'status' => $kecuali ? 'dikecualikan' : 'aktif',
                    'catatan_putus' => $kecuali ? self::OTOMATIS : null,
                    'diputus_at' => $kecuali ? now() : null,
                ]);
                if (! $kecuali) {
                    self::kabariStaf($c);
                }
                continue;
            }
            $ubah = ['menit' => $menit, 'bobot' => $bobot, 'absensi_id' => $a?->id];
            $otomatis = $c->status === 'dikecualikan' && $c->catatan_putus === self::OTOMATIS && ! $c->putus_oleh;
            if ($kecuali && $c->status === 'aktif') {
                $ubah += ['status' => 'dikecualikan', 'catatan_putus' => self::OTOMATIS, 'diputus_at' => now()];
            } elseif (! $kecuali && $otomatis) {
                $ubah += ['status' => 'aktif', 'catatan_putus' => null, 'diputus_at' => null];
            }
            $c->forceFill($ubah)->save();
        }
    }

    /** Sinkronkan semua orang yang wajib absen untuk beberapa hari terakhir (perintah absen:catatan). */
    public static function sinkronSemua(int $hari = 2, ?Carbon $t = null): int
    {
        if (! Absensi::aktif() || ! self::siap()) {
            return 0;
        }
        $t ??= now();
        $n = 0;
        $pengguna = Absensi::wajibDalam('skytama')->concat(Absensi::wajibDalam('magang'))->unique('id');
        foreach ($pengguna as $u) {
            for ($i = $hari; $i >= 0; $i--) {
                self::sinkronAman((int) $u->id, $t->copy()->startOfDay()->subDays($i), $t);
                $n++;
            }
        }

        return $n;
    }

    /** Staf mengajukan alasan atas catatan. */
    public static function ajukan(AbsenCatatan $c, int $uid, string $alasan): void
    {
        if ((int) $c->user_id !== $uid || $c->status !== 'aktif') {
            throw new InvalidArgumentException('Catatan ini tidak bisa diajukan alasannya.');
        }
        $c->forceFill(['status' => 'diajukan', 'alasan' => mb_substr(trim($alasan), 0, 1000), 'diajukan_at' => now()])->save();
        $nama = User::where('id', $uid)->value('name') ?? ('#' . $uid);
        IzinAbsen::kabariAdmin($c->divisi, 'Alasan catatan absen ' . $nama . ': ' . $c->uraian() . ' (' . $c->tanggal->format('d-m-Y') . ')',
            $c->alasan, 'catatan', $uid, $c->tanggal);
    }

    /** Admin memutuskan alasan: dikecualikan (tidak mengurangi KPI) atau tetap berlaku. */
    public static function putuskan(AbsenCatatan $c, string $keputusan, ?string $catatan, int $oleh): void
    {
        if (! in_array($keputusan, ['dikecualikan', 'aktif'], true)) {
            throw new InvalidArgumentException('Keputusan tidak dikenal.');
        }
        if ($c->status !== 'diajukan') {
            throw new InvalidArgumentException('Catatan ini tidak sedang menunggu putusan.');
        }
        $c->forceFill(['status' => $keputusan, 'putus_oleh' => $oleh, 'diputus_at' => now(), 'catatan_putus' => $catatan ? mb_substr($catatan, 0, 255) : null])->save();
        $nama = User::where('id', $c->user_id)->value('name') ?? ('#' . $c->user_id);
        $hasil = $keputusan === 'dikecualikan' ? 'dikecualikan' : 'tetap berlaku';
        Audit::catat('absensi.catatan', $c, null, 'Catatan absen ' . $nama . ' ' . $c->tanggal->format('d-m-Y') . ' (' . $c->uraian() . ') ' . $hasil,
            ['status' => 'diajukan'], ['status' => $keputusan]);
        try {
            PushWeb::catat([$c->user_id], 'absensi', 'Catatan absen ' . $c->tanggal->format('d-m-Y') . ' ' . $hasil, $catatan ?: null, IzinAbsen::urlStaf((int) $c->user_id));
        } catch (\Throwable $e) {
            Log::info('Notifikasi catatan absen gagal: ' . $e->getMessage());
        }
    }

    /** Tandai / hapus tanda urgensi (staf diminta datang lebih awal). Boleh setelah kejadian. */
    public static function urgensi(AbsensiModel $a, bool $nyala, ?string $catatan, int $oleh): void
    {
        if (! $a->masuk_at) {
            throw new InvalidArgumentException('Belum ada absen masuk.');
        }
        $a->forceFill([
            'urgensi' => $nyala,
            'urgensi_oleh' => $nyala ? $oleh : null,
            'urgensi_at' => $nyala ? now() : null,
            'urgensi_catatan' => $nyala && $catatan ? mb_substr($catatan, 0, 255) : null,
        ])->save();
        $nama = User::where('id', $a->user_id)->value('name') ?? ('#' . $a->user_id);
        Audit::catat('absensi.urgensi', $a, null, 'Urgensi absen ' . $nama . ' ' . $a->tanggal->format('d-m-Y') . ($nyala ? ' ditandai' : ' dihapus'));
        if ($nyala) {
            try {
                PushWeb::catat([$a->user_id], 'absensi', 'Terima kasih sudah datang lebih awal ' . $a->tanggal->format('d-m-Y'),
                    $catatan ?: 'Absen Anda ditandai urgensi oleh admin.', IzinAbsen::urlStaf((int) $a->user_id));
            } catch (\Throwable $e) {
                Log::info('Notifikasi urgensi gagal: ' . $e->getMessage());
            }
        }
    }

    private static function kabariStaf(AbsenCatatan $c): void
    {
        try {
            PushWeb::catat([$c->user_id], 'absensi', 'Catatan absen ' . $c->tanggal->format('d-m-Y') . ': ' . $c->uraian(),
                'Bila ada kendala, ajukan alasan di halaman Absen Saya.', IzinAbsen::urlStaf((int) $c->user_id));
        } catch (\Throwable $e) {
            Log::info('Notifikasi catatan absen gagal: ' . $e->getMessage());
        }
    }
}

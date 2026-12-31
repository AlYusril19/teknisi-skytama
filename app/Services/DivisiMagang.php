<?php

namespace App\Services;

use App\Jobs\SendTelegramNotification;
use App\Models\MagangPengelola;
use App\Models\PeranUser;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Divisi magang: jadwal kerja, cuti, KPI & catatan disiplin anak magang dikelola sendiri oleh admin magang,
 * terpisah dari manajemen Skytama. Admin Skytama hanya menyetujui penunjukan admin magang dan menerima
 * info kasus garansi pelanggan yang melibatkan anak magang (evaluasi divisi).
 *
 * Anggota = pengguna dengan role efektif magang (teknisi) atau magang_admin.
 */
class DivisiMagang
{
    public const PERAN = ['magang', 'magang_admin'];

    public const PERAN_ADMIN = 'magang_admin';

    public const IZIN_KELOLA = 'magang.divisi';

    public const IZIN_SETUJUI = 'magang.setujui';

    /** Ubah role anggota magang (magang <-> magang_admin) tanpa harus superadmin. */
    public const IZIN_USER = 'magang.user';

    private static ?array $anggota = null;

    private static ?bool $siap = null;

    public static function siap(): bool
    {
        try {
            return self::$siap ??= Schema::hasTable('magang_pengelola');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function reset(): void
    {
        self::$anggota = null;
    }

    /** Id semua anggota divisi magang (role efektif magang / magang_admin, tanpa melihat status akun). @return int[] */
    public static function anggota(): array
    {
        if (self::$anggota === null) {
            try {
                $atur = PeranUser::pluck('peran_kode', 'user_id')->all();
            } catch (\Throwable $e) {
                $atur = [];
            }
            self::$anggota = User::where('role', '!=', 'mitra')->get(['id', 'role'])
                ->filter(fn ($u) => in_array($atur[$u->id] ?? $u->role, self::PERAN, true))
                ->pluck('id')->map(fn ($x) => (int) $x)->values()->all();
        }

        return self::$anggota;
    }

    public static function adalahAnggota($uid): bool
    {
        return $uid !== null && in_array((int) $uid, self::anggota(), true);
    }

    /** Batasi query user / id ke satu lingkup: 'magang' = hanya anggota, 'skytama' = tanpa anggota magang. */
    public static function saring(iterable $ids, string $lingkup): array
    {
        $m = self::anggota();

        return collect($ids)->map(fn ($x) => (int) $x)
            ->filter(fn ($x) => $lingkup === 'magang' ? in_array($x, $m, true) : ! in_array($x, $m, true))->values()->all();
    }

    public static function dalamLingkup($uid, string $lingkup): bool
    {
        return $lingkup === 'magang' ? self::adalahAnggota($uid) : ! self::adalahAnggota($uid);
    }

    // ================================================================ pengelola (admin magang)

    public static function penunjukan(?int $uid): ?MagangPengelola
    {
        if (! $uid || ! self::siap()) {
            return null;
        }

        return MagangPengelola::where('user_id', $uid)->first();
    }

    /** Pengguna yang sedang login boleh mengelola divisi magang. Role berizin penuh (*) tidak perlu persetujuan. */
    public static function bolehKelola(): bool
    {
        $kode = session('user_role');
        if ($kode === HakAkses::SUPERADMIN || in_array('*', HakAkses::peran($kode)['izin'] ?? [], true)) {
            return true;
        }
        if (! HakAkses::punya(self::IZIN_KELOLA)) {
            return false;
        }

        return self::penunjukan((int) session('user_id'))?->status === 'disetujui';
    }

    /** Admin magang yang sudah disetujui dan akunnya aktif. */
    public static function pengelolaAktif(): Collection
    {
        if (! self::siap()) {
            return collect();
        }
        $ids = MagangPengelola::where('status', 'disetujui')->pluck('user_id');

        return User::aktif()->whereIn('id', $ids)->get(['id', 'name', 'role', 'id_telegram'])
            ->filter(fn ($u) => HakAkses::punya(self::IZIN_KELOLA, HakAkses::peranUntuk($u->id, $u->role)))->values();
    }

    /** Admin Skytama penerima persetujuan & evaluasi divisi magang (izin magang.setujui, termasuk superadmin / owner). */
    public static function evaluator(): Collection
    {
        return User::aktif()->get(['id', 'name', 'role', 'id_telegram'])
            ->filter(function ($u) {
                $kode = HakAkses::peranUntuk($u->id, $u->role);

                return ! in_array($kode, self::PERAN, true) && HakAkses::punya(self::IZIN_SETUJUI, $kode);
            })->values();
    }

    public static function ajukan(int $uid, ?string $catatan): MagangPengelola
    {
        $p = MagangPengelola::firstOrNew(['user_id' => $uid]);
        if ($p->exists && in_array($p->status, ['menunggu', 'disetujui'], true)) {
            throw new InvalidArgumentException($p->status === 'disetujui' ? 'Anda sudah disetujui sebagai admin magang.' : 'Pengajuan Anda masih menunggu persetujuan.');
        }
        $p->fill(['status' => 'menunggu', 'catatan' => $catatan ? mb_substr($catatan, 0, 500) : null, 'diputus_oleh' => null, 'diputus_at' => null, 'catatan_putus' => null])->save();
        $nama = User::whereKey($uid)->value('name') ?? ('#' . $uid);
        Audit::catat('magang.pengelola_ajukan', $p, null, $nama . ' mengajukan diri sebagai admin magang');
        self::kabari(self::evaluator(), '🎓 Pengajuan admin magang: ' . $nama . ($catatan ? "\nCatatan: " . $catatan : ''), route('divisi-magang.evaluasi'));

        return $p;
    }

    /** Admin Skytama: setujui / tolak pengajuan, atau cabut penunjukan. */
    public static function putuskan(MagangPengelola $p, string $keputusan, ?string $catatan, bool $kabari = true): void
    {
        $boleh = ['setujui' => ['menunggu', 'ditolak', 'dicabut'], 'tolak' => ['menunggu'], 'cabut' => ['disetujui']];
        if (! isset($boleh[$keputusan]) || ! in_array($p->status, $boleh[$keputusan], true)) {
            throw new InvalidArgumentException('Keputusan tidak berlaku untuk status ' . (MagangPengelola::STATUS[$p->status][0] ?? $p->status) . '.');
        }
        if ($keputusan !== 'setujui' && blank($catatan)) {
            throw new InvalidArgumentException('Tulis alasannya.');
        }
        $status = ['setujui' => 'disetujui', 'tolak' => 'ditolak', 'cabut' => 'dicabut'][$keputusan];
        $p->update(['status' => $status, 'diputus_oleh' => session('user_id'), 'diputus_at' => now(), 'catatan_putus' => $catatan ? mb_substr($catatan, 0, 500) : null]);
        $p->loadMissing('user');
        Audit::catat('magang.pengelola_' . $keputusan, $p, null, 'Admin magang ' . ($p->user->name ?? '#' . $p->user_id) . ': ' . MagangPengelola::STATUS[$status][0] . ($catatan ? ' · ' . $catatan : ''));
        if ($kabari && $p->user) {
            self::kabari(collect([$p->user]), [
                'setujui' => '✅ Anda disetujui sebagai admin magang. Menu Divisi Magang (jadwal, cuti, KPI, catatan disiplin) sudah aktif.',
                'tolak' => '❌ Pengajuan admin magang ditolak.',
                'cabut' => '⚠️ Penunjukan Anda sebagai admin magang dicabut.',
            ][$keputusan] . ($catatan ? "\nCatatan: " . $catatan : ''), route('divisi-magang.index'));
        }
    }

    // ================================================================ kelola user magang

    /**
     * Pengguna yang sedang login boleh mengubah role anggota magang (izin magang.user).
     * Pemegang izin yang dirinya anggota magang (admin magang) harus sudah disetujui admin Skytama.
     */
    public static function bolehKelolaUser(): bool
    {
        if (! self::siap() || ! HakAkses::punya(self::IZIN_USER)) {
            return false;
        }

        return ! self::adalahAnggota(session('user_id')) || self::bolehKelola();
    }

    /**
     * Pindahkan anggota magang antara Magang (teknisi) dan Admin magang.
     * Hanya untuk anggota divisi magang yang aktif; role user lain tetap hanya bisa diubah superadmin.
     * Turun ke Magang: penunjukan admin magang yang masih menunggu / disetujui ikut ditutup supaya
     * tidak langsung aktif lagi tanpa persetujuan bila kelak dinaikkan kembali.
     */
    public static function aturPeran(User $user, string $kode): string
    {
        if (! in_array($kode, self::PERAN, true)) {
            throw new InvalidArgumentException('Role hanya boleh Magang atau Admin magang.');
        }
        if ((int) $user->id === (int) session('user_id')) {
            throw new InvalidArgumentException('Anda tidak bisa mengubah role Anda sendiri.');
        }
        if (! $user->isAktif()) {
            throw new InvalidArgumentException('Akun ' . $user->name . ' nonaktif, role-nya tidak bisa diubah.');
        }
        $lama = HakAkses::peranUntuk($user->id, $user->role);
        if (! in_array($lama, self::PERAN, true)) {
            throw new InvalidArgumentException($user->name . ' bukan anggota divisi magang. Role-nya hanya bisa diubah superadmin.');
        }
        if ($lama === $kode) {
            throw new InvalidArgumentException($user->name . ' sudah ber-role ' . HakAkses::peran($kode)['nama'] . '.');
        }
        $penunjukan = self::penunjukan((int) $user->id);
        // admin magang yang sudah disetujui hanya bisa diturunkan admin Skytama (sesama anggota magang tidak boleh)
        if ($lama === self::PERAN_ADMIN && $penunjukan?->status === 'disetujui' && self::adalahAnggota(session('user_id'))) {
            throw new InvalidArgumentException('Admin magang yang sudah disetujui hanya bisa diturunkan admin Skytama.');
        }

        if ($kode === $user->role) {
            PeranUser::where('user_id', $user->id)->delete(); // sama dengan role gudang: tidak perlu ditimpa
        } else {
            PeranUser::updateOrCreate(['user_id' => $user->id], ['peran_kode' => $kode, 'diubah_oleh' => session('user_id')]);
        }
        if ($kode === 'magang' && $penunjukan && in_array($penunjukan->status, ['menunggu', 'disetujui'], true)) {
            $penunjukan->update([
                'status' => $penunjukan->status === 'menunggu' ? 'ditolak' : 'dicabut',
                'diputus_oleh' => session('user_id'), 'diputus_at' => now(),
                'catatan_putus' => 'Role diubah ke Magang oleh ' . (session('user_name') ?: '#' . session('user_id')),
            ]);
        }
        if ($kode === self::PERAN_ADMIN && PicMagang::tersedia()) {
            \App\Models\PicMagang::where('user_id', $user->id)->get()->each->delete(); // tidak otomatis jadi PIC lagi bila kelak diturunkan
        }
        self::reset();
        PicMagang::lupakan();

        $namaLama = HakAkses::peran($lama)['nama'] ?? $lama;
        $namaBaru = HakAkses::peran($kode)['nama'] ?? $kode;
        Audit::catat('magang.atur_role', 'User', (int) $user->id, 'Role ' . $user->name . ': ' . $lama . ' → ' . $kode . ' (kelola user magang)', ['peran' => $lama], ['peran' => $kode]);
        self::kabari(collect([$user]), $kode === self::PERAN_ADMIN
            ? '🎓 Role Anda diubah menjadi Admin magang oleh ' . (session('user_name') ?: 'admin') . ". Buka menu Divisi Magang lalu ajukan persetujuan ke admin Skytama."
            : 'ℹ️ Role Anda diubah menjadi Magang (teknisi) oleh ' . (session('user_name') ?: 'admin') . '.', $kode === self::PERAN_ADMIN ? route('divisi-magang.index') : null);

        return $user->name . ': ' . $namaLama . ' → ' . $namaBaru . '.';
    }

    // ================================================================ notifikasi

    /** Kabari admin magang aktif (pengajuan cuti magang, catatan disiplin magang, dsb.). Tanpa admin magang: ke evaluator Skytama. */
    public static function kabariPengelola(string $pesan, ?string $url = null, ?string $token = null): void
    {
        $penerima = self::pengelolaAktif();
        self::kabari($penerima->isNotEmpty() ? $penerima : self::evaluator(), $pesan, $url, $token);
    }

    /** Kabari admin Skytama (evaluasi divisi magang, mis. kasus garansi). */
    public static function kabariEvaluator(string $pesan, ?string $url = null, ?string $token = null): void
    {
        self::kabari(self::evaluator(), $pesan, $url, $token);
    }

    private static function kabari(Collection $penerima, string $pesan, ?string $url, ?string $token = null): void
    {
        try {
            if ($penerima->isEmpty()) {
                return;
            }
            PusatNotifikasi::catat($penerima->pluck('id'), 'magang', strtok($pesan, "\n"), $pesan, $url);
            foreach ($penerima->pluck('id_telegram')->map(fn ($c) => trim((string) $c))->filter()->unique() as $chat) {
                SendTelegramNotification::dispatch('message', ['message' => e($pesan) . ($url ? "\n" . e($url) : ''), 'chat_id' => $chat], $token, false);
            }
        } catch (\Throwable $e) {
            Log::info('Notifikasi divisi magang gagal: ' . $e->getMessage());
        }
    }
}

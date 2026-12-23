<?php

namespace App\Services;

use App\Models\GajiDetailDefault;
use App\Models\User;
use App\Models\UserApi;
use Illuminate\Support\Collection;

/**
 * Pemilik baris `gaji_detail_default`: seorang user (teknisi_id) atau sebuah role (bawaan role).
 * Halaman Gaji Staff hanya mendapat teknisi & helper AKTIF dari Gudang; baris milik akun lain (nonaktif, pindah role,
 * sudah dihapus) tetap ada di tabel, jadi harus bisa ditemukan dari sini.
 */
class PemilikGaji
{
    /** Role yang tarif bawaannya bisa diatur dari halaman Gaji Staff. */
    public const ROLE = ['staff', 'magang'];

    /** Baris milik satu pemilik. Tanpa pemilik (dua-duanya null) tidak pernah cocok. */
    public static function baris(?int $teknisiId, ?string $role)
    {
        return GajiDetailDefault::query()
            ->when($teknisiId !== null, fn ($q) => $q->where('teknisi_id', $teknisiId))
            ->when($teknisiId === null, fn ($q) => $q->where('role', $role)->whereNotNull('role'));
    }

    public static function nama(?int $teknisiId, ?string $role): string
    {
        if ($teknisiId === null) {
            return $role === null ? 'tanpa pemilik' : "role {$role}";
        }

        return self::user($teknisiId)['name'];
    }

    /** Data user untuk ditampilkan; akun yang sudah tidak ada di Gudang tetap punya id & nama pengganti. */
    public static function user(int $id): array
    {
        try {
            $u = UserApi::getUserById($id);
        } catch (\Throwable $e) {
            $u = null;
        }
        $ada = is_array($u) && ! empty($u['id']);

        return ($ada ? $u : []) + ['id' => $id, 'name' => "User #{$id}", 'nohp' => null, 'ada' => $ada];
    }

    /**
     * Total yang berlaku: hanya baris aktif, tambah dikurangi potong (sama dengan yang dibaca tagihan).
     *
     * @return array{total: int, aktif: int, jumlah: int}
     */
    public static function ringkas(Collection $baris): array
    {
        $aktif = $baris->filter(fn ($b) => (bool) $b->aktif);

        return [
            'total' => (int) ($aktif->where('jenis', 'tambah')->sum('jumlah') - $aktif->where('jenis', 'potong')->sum('jumlah')),
            'aktif' => $aktif->count(),
            'jumlah' => $baris->count(),
        ];
    }

    /**
     * Pemilik di luar daftar halaman Gaji Staff ($idTampil), dengan sebabnya. Hanya membaca tabel users lokal.
     *
     * @return array<int, array{kunci: int|string, nama: string, sebab: string}>
     */
    public static function diLuarDaftar(Collection $semuaBaris, array $idTampil): array
    {
        $ids = $semuaBaris->pluck('teknisi_id')->filter()->unique()->diff($idTampil);
        $users = User::whereIn('id', $ids)->get()->keyBy('id');
        $hasil = $ids->sort()->map(function ($id) use ($users) {
            $u = $users[$id] ?? null;

            return ['kunci' => (int) $id, 'nama' => $u->name ?? "User #{$id}", 'sebab' => self::sebab($u)];
        })->values()->all();
        foreach ($semuaBaris->pluck('role')->filter()->unique()->diff(self::ROLE) as $role) {
            $hasil[] = ['kunci' => $role, 'nama' => "Role {$role}", 'sebab' => 'role lain'];
        }

        return $hasil;
    }

    private static function sebab(?User $u): string
    {
        return match (true) {
            $u === null => 'akun tidak ditemukan',
            ! $u->isAktif() => 'akun nonaktif',
            ! in_array($u->role, self::ROLE, true) => 'role ' . ($u->role ?: '-'),
            default => 'tidak ada di daftar teknisi Gudang',
        };
    }

    /** Siapa saja yang memakai item gaji ini, misalnya "role staff, Budi (akun nonaktif)". @return string[] */
    public static function pemakaiItem(int $itemId): array
    {
        $baris = GajiDetailDefault::where('item_gaji_id', $itemId)->get();
        $users = User::whereIn('id', $baris->pluck('teknisi_id')->filter())->get()->keyBy('id');

        return $baris->map(function ($b) use ($users) {
            if (! $b->teknisi_id) {
                return $b->role ? "role {$b->role}" : "baris #{$b->id} tanpa pemilik (hapus lewat perintah gaji:bersihkan-sisa)";
            }
            $u = $users[$b->teknisi_id] ?? null;
            $sebab = self::sebab($u);

            return ($u->name ?? "User #{$b->teknisi_id}") . (str_starts_with($sebab, 'tidak ada') ? '' : " ({$sebab})");
        })->unique()->values()->all();
    }
}

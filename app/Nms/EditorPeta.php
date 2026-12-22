<?php

namespace App\Nms;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Edit bersama di peta pelanggan (tanpa WebSocket): penanda versi data + daftar siapa yang sedang di mode edit.
 * Browser bertanya tiap beberapa detik; data peta hanya diambil ulang bila versinya berubah.
 */
class EditorPeta
{
    private const VERSI = 'nms:peta-pelanggan:versi';

    private const EDITOR = 'nms:peta-pelanggan:editor';

    /** Editor dianggap keluar bila tidak ada kabar selama ini (tab ditutup / disembunyikan). */
    public const BATAS_DETIK = 12;

    /** Penanda acak, berganti setiap ada simpan. Baca SEBELUM mengambil data supaya perubahan di tengahnya tidak terlewat. */
    public static function versi(): string
    {
        return Cache::rememberForever(self::VERSI, fn () => Str::random(12));
    }

    public static function tandaiBerubah(): void
    {
        Cache::forever(self::VERSI, Str::random(12));
    }

    /**
     * Catat (atau keluarkan) satu tab editor, lalu kembalikan editor lain yang masih aktif.
     *
     * @return list<array{id: int, nama: string, titik: ?int}>
     */
    public static function kabar(string $tab, int $userId, string $nama, bool $edit, ?int $titik): array
    {
        $aktif = fn () => array_filter((array) Cache::get(self::EDITOR, []), fn ($e) => $e['waktu'] > time() - self::BATAS_DETIK);
        $kunci = $userId . ':' . $tab;
        $daftar = $aktif();
        if ($edit || isset($daftar[$kunci])) {
            try {
                $daftar = Cache::lock(self::EDITOR . ':kunci', 5)->block(1, function () use ($aktif, $kunci, $edit, $userId, $nama, $titik) {
                    $daftar = $aktif();
                    unset($daftar[$kunci]);
                    if ($edit) {
                        $daftar[$kunci] = ['id' => $userId, 'nama' => $nama, 'titik' => $titik, 'waktu' => time()];
                    }
                    Cache::put(self::EDITOR, $daftar, 60);

                    return $daftar;
                });
            } catch (LockTimeoutException) {
                // ramai: kabar berikutnya (beberapa detik lagi) mencatat ulang
            }
        }
        unset($daftar[$kunci]);

        return array_values(array_map(fn ($e) => ['id' => $e['id'], 'nama' => $e['nama'], 'titik' => $e['titik']], $daftar));
    }
}

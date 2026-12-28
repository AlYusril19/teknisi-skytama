<?php

namespace App\Services;

use App\Models\LaporanKerja;
use App\Models\WorkOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Isian form laporan disimpan di HP teknisi (localStorage, public/js/simpan-isian.js) supaya tidak hilang saat sesi habis,
 * halaman tertutup, unggah gagal, atau isian ditolak server. Foto tidak ikut disimpan.
 *
 * Server tidak menyimpan isiannya. Server hanya mengingat id isian yang SUDAH berhasil disimpan, agar salinan di HP dihapus
 * dan tidak ditawarkan lagi (mencegah laporan ganda bila balasan server tidak sampai karena sinyal putus).
 */
class IsianLaporan
{
    public const SAKLAR = 'simpan_isian_laporan';

    public const HARI = 3; // umur salinan di HP

    private const MAKS_ID = 30;

    public static function aktif(): bool
    {
        return (string) PengaturanTagihan::get(self::SAKLAR) === '1';
    }

    /** Satu salinan per form: laporan yang diedit, WO asal, atau laporan baru. */
    public static function kunci(?LaporanKerja $laporan, ?WorkOrder $wo): string
    {
        return $laporan ? 'laporan-' . $laporan->id : ($wo ? 'wo-' . $wo->id : 'baru');
    }

    /** @return string[] id isian yang sudah tersimpan di server */
    public static function beres(): array
    {
        try {
            return array_values((array) Cache::get(self::kunciCache(), []));
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Dipanggil setelah laporan tersimpan. Tidak pernah menggagalkan simpan laporan. */
    public static function tandaiBeres(Request $request): void
    {
        $id = $request->input('isian_id');
        if (! is_string($id) || ! preg_match('/^[a-z0-9]{8,40}$/', $id)) {
            return;
        }
        try {
            $semua = array_slice(array_unique(array_merge(self::beres(), [$id])), -self::MAKS_ID);
            Cache::put(self::kunciCache(), array_values($semua), now()->addDays(self::HARI + 1));
        } catch (\Throwable $e) {
            Log::info('Penanda isian laporan gagal: ' . $e->getMessage());
        }
    }

    private static function kunciCache(): string
    {
        return 'isian_laporan_beres:' . session('user_id');
    }
}

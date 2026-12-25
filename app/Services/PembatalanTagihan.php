<?php

namespace App\Services;

use App\Models\LaporanKerja;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\Penjualan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * "Hapus tagihan" = batal (T1 docs/KEBUTUHAN-WEB-FINANCE.md): baris penagihan & pembayaran batalnya tetap ada untuk
 * web finance, sedangkan laporan kerja dan barangnya dilepas supaya bisa ditagih ulang.
 */
class PembatalanTagihan
{
    /** @throws ValidationException bila tagihan masih punya pembayaran yang belum dibatalkan */
    public static function batalkan(Penagihan $penagihan, ?string $alasan = null): Penagihan
    {
        $alasan = trim((string) $alasan) ?: null;

        return DB::transaction(function () use ($penagihan, $alasan) {
            $p = Penagihan::whereKey($penagihan->id)->lockForUpdate()->firstOrFail();
            if (Pembayaran::where('penagihan_id', $p->id)->where('status', '!=', 'cancel')->exists()) {
                throw ValidationException::withMessages(['tagihan' => 'Tagihan sudah punya pembayaran. Batalkan pembayarannya dulu.']);
            }

            // nilai aslinya harus tersimpan sebelum isi tagihan dilepas
            DiskonTagihan::bekukan($p, 'dibatalkan');
            if ($p->total_tagihan === null) {
                throw new RuntimeException('Total tagihan ' . $p->id . ' gagal dibekukan, pembatalan dihentikan.');
            }
            LaporanKerja::where('penagihan_id', $p->id)->update(['penagihan_id' => null]);
            Penjualan::where('penagihan_id', $p->id)->delete(); // tertinggal = barangnya dianggap sudah ditagih

            $p->forceFill([
                'dibatalkan_oleh' => session('user_id'),
                'dibatalkan_at' => now(),
                'alasan_batal' => $alasan ? mb_substr($alasan, 0, 255) : null,
            ])->save();
            $p->delete();
            Audit::catat('penagihan.batal', $p, null, 'Batalkan tagihan ' . $p->nomorInvoice() . ($alasan ? ' (' . $alasan . ')' : ''));

            return $p;
        });
    }
}

<?php

namespace App\Services;

use App\Models\WorkOrder;
use App\Models\WorkOrderBarang;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Barang dicatat selama work order dikerjakan, lalu ikut ke laporan saat WO selesai (DOKUMENTASI §10.8).
 *
 * - Satu baris per orang; tiap orang hanya mengubah barangnya sendiri.
 * - Hanya catatan: stok Gudang tetap baru dipotong saat admin Accept laporan.
 * - Nama barang ikut disimpan supaya halaman tugas tidak perlu memanggil Gudang.
 */
class BarangWorkOrder
{
    public const SAKLAR = 'catat_barang_wo';

    public static function aktif(): bool
    {
        return (string) PengaturanTagihan::get(self::SAKLAR) === '1' && Schema::hasTable('work_order_barang');
    }

    /** Boleh dicatat: WO sudah diambil dan belum selesai / batal. */
    public static function bisaDicatat(WorkOrder $wo): bool
    {
        return in_array($wo->status, AlurWorkOrder::BERJALAN, true);
    }

    /** Catatan semua orang yang ada isinya. */
    public static function semua(WorkOrder $wo): Collection
    {
        if (! self::aktif()) {
            return collect();
        }

        return WorkOrderBarang::where('work_order_id', $wo->id)->orderBy('id')->get()
            ->filter(fn ($b) => $b->barang || $b->barang_kembali)->values();
    }

    public static function sudahDicatat(WorkOrder $wo): bool
    {
        return self::semua($wo)->isNotEmpty();
    }

    /** Ganti catatan milik satu orang. $master = [keluar => [], kembali => []] daftar Gudang untuk nama barang. */
    public static function simpan(WorkOrder $wo, int $userId, Request $request, array $master): void
    {
        $keluar = KehadiranLaporan::barangOrang($request->barang_ids, $request->jumlah, (string) $userId,
            (array) $request->input('barang_kondisi', []), KehadiranLaporan::KONDISI_KELUAR);
        // laporan mitra tidak memakai barang kembali
        $kembali = PengajuanWo::mitra($wo) ? [] : KehadiranLaporan::barangOrang($request->barang_kembali_ids, $request->jumlah_kembali, (string) $userId,
            (array) $request->input('barang_kembali_kondisi', []), KehadiranLaporan::KONDISI_KEMBALI);

        DB::transaction(function () use ($wo, $userId, $keluar, $kembali, $master) {
            // dikunci: barang tidak boleh masuk setelah WO selesai karena draf laporannya sudah dibuat
            $segar = WorkOrder::whereKey($wo->id)->lockForUpdate()->firstOrFail();
            if (! self::bisaDicatat($segar)) {
                throw new InvalidArgumentException('Work order sudah tidak berjalan. Catat barangnya lewat laporan kerja.');
            }
            $baris = WorkOrderBarang::firstOrNew(['work_order_id' => $wo->id, 'user_id' => $userId]);
            $sebelum = self::ringkas($baris);
            $baris->barang = self::namai($keluar, $master['keluar'] ?? [], $baris->barang) ?: null;
            $baris->barang_kembali = self::namai($kembali, $master['kembali'] ?? [], $baris->barang_kembali) ?: null;
            if (self::ringkas($baris) === $sebelum) {
                return;
            }
            $baris->save();
            // status dikosongkan: TutupOtomatis menghitung lama status dari ke_status terakhir
            AlurWorkOrder::catat($segar, 'barang', null, null, self::ringkas($baris) ?: 'Catatan barang dikosongkan.');
        });
    }

    /** Baris barang untuk kolom laporan; barang pembuat laporan tanpa user_id (format laporan). */
    public static function untukLaporan(WorkOrder $wo, $pembuatId): array
    {
        $hasil = ['barang' => [], 'barang_kembali' => []];
        foreach (self::semua($wo) as $orang) {
            foreach (array_keys($hasil) as $kolom) {
                foreach ($orang->{$kolom} ?? [] as $b) {
                    $baris = ['id' => $b['id'], 'jumlah' => $b['jumlah']];
                    if ((string) $orang->user_id !== (string) $pembuatId) {
                        $baris['user_id'] = (string) $orang->user_id;
                    }
                    if (! empty($b['kondisi'])) {
                        $baris['kondisi'] = $b['kondisi'];
                    }
                    $hasil[$kolom][] = $baris;
                }
            }
        }
        if (PengajuanWo::mitra($wo)) {
            $hasil['barang_kembali'] = [];
        }

        return $hasil;
    }

    /** Isi awal popup barang di form laporan baru (draf otomatis dimatikan). */
    public static function untukForm(WorkOrder $wo): array
    {
        $isi = fn (string $kolom) => self::semua($wo)->flatMap(fn ($o) => self::tampil($o->{$kolom}, (string) $o->user_id))->all();

        return ['keluar' => $isi('barang'), 'kembali' => PengajuanWo::mitra($wo) ? [] : $isi('barang_kembali')];
    }

    /** Barang milik satu orang untuk popup di halaman catat barang. */
    public static function milik(WorkOrder $wo, int $userId): array
    {
        $b = WorkOrderBarang::where('work_order_id', $wo->id)->where('user_id', $userId)->first();

        return ['keluar' => self::tampil($b?->barang), 'kembali' => self::tampil($b?->barang_kembali)];
    }

    /** Teks singkat: "Keluar: Kabel x2. Kembali: Modem (rusak) x1." */
    public static function ringkas(WorkOrderBarang $b): string
    {
        $teks = fn ($daftar) => implode(', ', array_map(fn ($x) => $x['nama'] . ' x' . $x['jumlah'], self::tampil($daftar)));

        return trim(($b->barang ? 'Keluar: ' . $teks($b->barang) . '.' : '') . ($b->barang_kembali ? ' Kembali: ' . $teks($b->barang_kembali) . '.' : ''));
    }

    private static function tampil(?array $daftar, ?string $oleh = null): array
    {
        return array_map(fn ($b) => [
            'id' => $b['id'], 'jumlah' => $b['jumlah'], 'kondisi' => $b['kondisi'] ?? 'normal', 'oleh' => $oleh,
            'nama' => $b['nama'] . (! empty($b['kondisi']) ? ' (' . $b['kondisi'] . ')' : ''),
        ], $daftar ?? []);
    }

    /** Tambahkan nama dari daftar Gudang; barang yang tidak ada di daftar memakai nama yang sudah tersimpan. */
    private static function namai(array $baris, array $master, ?array $lama): array
    {
        $nama = collect($lama ?? [])->pluck('nama', 'id')->all();
        foreach ($master as $m) {
            if (is_array($m) && isset($m['id'], $m['nama_barang'])) {
                $nama[$m['id']] = $m['nama_barang'];
            }
        }

        return array_map(function ($b) use ($nama) {
            unset($b['user_id']);

            return $b + ['nama' => $nama[$b['id']] ?? 'Barang #' . $b['id']];
        }, $baris);
    }
}

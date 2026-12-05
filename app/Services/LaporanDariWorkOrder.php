<?php

namespace App\Services;

use App\Models\JenisPekerjaan;
use App\Models\LaporanKehadiran;
use App\Models\LaporanKerja;
use App\Models\Teknisi;
use App\Models\WorkOrder;
use App\Services\Kpi\HitungKpi;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * C4: draf laporan kerja otomatis saat work order selesai (docs/RANCANGAN-P1.md §4.1).
 *
 * - Status SELALU 'draft': teknisi memeriksa, melengkapi barang/foto/kendaraan, lalu mengirim sendiri.
 * - Tidak menyentuh tagihan, KPI, atau Gudang (barang kosong; tagihan & stok tetap saat admin Accept).
 * - Tidak dobel: WO dikunci, dan WO yang sudah punya laporan_kerja_id dilewati.
 * - Jam = segmen kerja terakhir (keputusan owner K-2). Segmen sebelumnya ditulis di keterangan.
 */
class LaporanDariWorkOrder
{
    public const SAKLAR = 'laporan_draf_otomatis_wo';

    public static function aktif(): bool
    {
        return (string) PengaturanTagihan::get(self::SAKLAR) === '1';
    }

    /** Buat draf untuk WO yang baru selesai. null = sudah ada laporan / WO belum selesai. */
    public static function buatDraf(WorkOrder $wo, $olehId = null): ?LaporanKerja
    {
        return DB::transaction(function () use ($wo, $olehId) {
            $segar = WorkOrder::with(['jenis', 'pelanggan', 'penugasan', 'log'])->whereKey($wo->id)->lockForUpdate()->first();
            if (! $segar || $segar->status !== 'selesai' || $segar->laporan_kerja_id) {
                return null;
            }
            $isi = self::isian($segar, $olehId);

            $data = [
                'user_id' => $isi['pic'],
                'jenis_kegiatan' => $isi['jenis_kegiatan'],
                'keterangan_kegiatan' => $isi['keterangan_kegiatan'],
                'alamat_kegiatan' => $isi['alamat_kegiatan'],
                'tanggal_kegiatan' => $isi['tanggal_kegiatan'],
                'jam_mulai' => $isi['jam_mulai'],
                'jam_selesai' => $isi['jam_selesai'],
                'tanggal_selesai' => $isi['tanggal_selesai'],
                'customer_id' => null, // WO = pelanggan Billing, bukan mitra Gudang
                'jenis_pekerjaan_mitra' => null,
                'barang' => json_encode(null), // sama dengan simpan form tanpa barang
                'barang_kembali' => json_encode(null),
                'status' => 'draft',
                'kendaraan_id' => null,
            ];
            if (! LaporanKerja::adaKolomJenisMitra()) {
                unset($data['jenis_pekerjaan_mitra']);
            }
            $laporan = LaporanKerja::create($data);

            foreach ($isi['rekan'] as $r) {
                Teknisi::create(['laporan_id' => $laporan->id, 'teknisi_id' => $r['user_id'], 'helper' => $r['helper']]);
            }
            if (KehadiranLaporan::tersedia()) {
                foreach ($isi['jam_orang'] as $j) {
                    LaporanKehadiran::create([
                        'laporan_id' => $laporan->id, 'user_id' => (string) $j['user_id'], 'mulai' => $j['mulai'], 'selesai' => $j['selesai'],
                        'alasan_keluar' => null, 'sumber' => 'wo', 'diinput_oleh' => $olehId ? (string) $olehId : null,
                    ]);
                }
            }

            $segar->update(['laporan_kerja_id' => $laporan->id]);
            AlurWorkOrder::catat($segar, 'laporan', $segar->status, $segar->status, 'Draf laporan kerja #' . $laporan->id . ' dibuat otomatis'
                . ($isi['periksa_jam'] ? ' (WO sempat ditunda: periksa jam).' : '.'));

            return $laporan;
        });
    }

    /** Isian laporan dari WO (tanpa menyimpan). */
    public static function isian(WorkOrder $wo, $olehId = null): array
    {
        $wo->loadMissing(['jenis', 'pelanggan', 'penugasan', 'log']);
        $segmen = self::segmen($wo);
        $terakhir = end($segmen) ?: null;
        $mulai = $terakhir['mulai'] ?? ($wo->mulai_at ?? $wo->selesai_at ?? now());
        $selesai = $wo->selesai_at ?? now();
        if ($selesai->copy()->startOfMinute()->lte($mulai->copy()->startOfMinute())) {
            // jam sama: aturan lama akan membacanya sebagai lewat tengah malam (24 jam). Beri 1 menit.
            $selesai = $mulai->copy()->startOfMinute()->addMinute();
        }
        $sebelumnya = array_slice($segmen, 0, -1);

        $keterangan = '[' . $wo->nomor . '] ' . ($wo->jenis->nama ?? '') . ' - ' . $wo->sasaran()
            . ($wo->pelanggan->isNotEmpty() ? ' (' . $wo->pelanggan->map(fn ($p) => $p->snapshot['kode'] ?? $p->snapshot['nama'] ?? '')->filter()->implode(', ') . ')' : '')
            . "\n" . $wo->deskripsi
            . ($wo->catatan_teknisi ? "\nHasil: " . $wo->catatan_teknisi : '');
        foreach ($sebelumnya as $s) {
            $keterangan .= "\nDikerjakan juga: " . $s['mulai']->translatedFormat('j M H:i') . '–' . ($s['selesai'] ? $s['selesai']->format('H:i') : '?')
                . ($s['alasan'] ? ' (ditunda: ' . $s['alasan'] . ')' : '');
        }

        // PIC: teknisi utama → yang pertama mengambil → yang menekan selesai
        $utama = $wo->penugasan->firstWhere('utama', true) ?? $wo->penugasan->sortBy('id')->first();
        $pic = $utama?->user_id ?? $olehId;
        $rekanIds = $wo->penugasan->pluck('user_id')->reject(fn ($id) => (string) $id === (string) $pic)->unique()->values()->all();
        $peran = HitungKpi::peran($rekanIds);
        $rekan = array_map(fn ($id) => ['user_id' => $id, 'helper' => ($peran[$id] ?? 'teknisi') === 'helper'], $rekanIds);

        // yang bergabung setelah jam mulai: jam sendiri dari waktu gabung sampai selesai
        $jamOrang = [];
        foreach ($wo->penugasan as $p) {
            if (! in_array($p->user_id, $rekanIds) || ! $p->created_at) {
                continue;
            }
            $gabung = $p->created_at->copy()->startOfMinute();
            if ($gabung->gt($mulai) && $gabung->lt($selesai)) {
                $jamOrang[] = ['user_id' => $p->user_id, 'mulai' => $gabung, 'selesai' => $selesai->copy()->startOfMinute()];
            }
        }

        $alamat = $wo->alamatTampil();

        return [
            'pic' => $pic,
            'jenis_kegiatan' => JenisPekerjaan::KEGIATAN_LAPORAN[$wo->jenis->kode ?? ''] ?? 'project',
            'tanggal_kegiatan' => $mulai->toDateString(),
            'jam_mulai' => $mulai->format('H:i'),
            'jam_selesai' => $selesai->format('H:i'),
            'tanggal_selesai' => LaporanKerja::tentukanTanggalSelesai($mulai->toDateString(), $mulai->format('H:i'), $selesai->format('H:i'), $selesai->toDateString()),
            'keterangan_kegiatan' => $keterangan,
            'alamat_kegiatan' => $alamat === '-' ? '' : $alamat,
            'rekan' => $rekan,
            'jam_orang' => $jamOrang,
            'periksa_jam' => count($segmen) > 1,
        ];
    }

    /** WO sempat ditunda lalu dilanjutkan (lebih dari satu segmen kerja): jam draf perlu diperiksa. */
    public static function perluPeriksaJam(WorkOrder $wo): bool
    {
        return $wo->log()->where('aksi', 'mulai')->count() > 1;
    }

    /**
     * Segmen kerja dari log WO: tiap 'mulai' membuka segmen, 'tunda'/'selesai'/'jadwal_ulang' menutupnya.
     *
     * @return array<int, array{mulai: Carbon, selesai: ?Carbon, alasan: ?string}>
     */
    private static function segmen(WorkOrder $wo): array
    {
        $hasil = [];
        $buka = null;
        foreach ($wo->log->sortBy('id') as $l) {
            if ($l->aksi === 'mulai') {
                $buka = $l->created_at;
            } elseif ($buka && in_array($l->aksi, ['tunda', 'selesai', 'jadwal_ulang'], true)) {
                $hasil[] = ['mulai' => $buka, 'selesai' => $l->created_at, 'alasan' => $l->aksi === 'selesai' ? null : $l->catatan];
                $buka = null;
            }
        }

        return $hasil;
    }
}

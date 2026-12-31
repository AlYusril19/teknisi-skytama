<?php

namespace App\Services;

use App\Models\Biaya;
use App\Models\Kendaraan;
use App\Models\LaporanKantor;
use App\Models\LaporanKerja;
use App\Models\Reimburse;
use App\Models\WorkOrder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Klaim reimburse kendaraan pribadi oleh admin (keputusan owner 29 Des 2026), kartu di halaman detail laporan.
 *
 * - Hanya laporan yang sudah disetujui. Tidak ada yang otomatis: admin menekan Klaim per kendaraan pribadi yang dibawa.
 * - Hitungan: jarak sekali jalan x 2 x (BBM per km + penyusutan per km). Tanpa toleransi, ganti waktu, maupun diskon mitra.
 *   Jarak = jarak dari kantor pembawanya yang dipakai saat laporan disetujui; bukan mitra = diisi admin.
 * - Hasilnya reimburse atas nama pembawa yang langsung "disetujui" (siap dicairkan). Tagihan mitra tidak berubah.
 * - Satu kendaraan hanya sekali per laporan: baris laporan dikunci dan reimburse.klaim_kunci unik.
 * - Laporan dibatalkan: klaim yang belum dicairkan ikut dihapus, yang sudah dicairkan tidak disentuh.
 */
class KlaimKendaraan
{
    public static function tersedia(): bool
    {
        if (! app()->bound('klaim.tersedia')) {
            try {
                $ada = KendaraanLaporan::tersedia() && Schema::hasColumn('reimburse', 'klaim_kunci');
            } catch (\Throwable $e) {
                $ada = false;
            }
            app()->instance('klaim.tersedia', $ada);
        }

        return (bool) app('klaim.tersedia');
    }

    /** [user_id, Kendaraan] pembawa kendaraan pribadi; kendaraan yang sama hanya sekali (yang lain "Bersama"). */
    private static function pembawa(LaporanKerja $laporan): Collection
    {
        if ($laporan->kendaraan_per_orang) {
            $daftar = KendaraanLaporan::daftar($laporan)->filter(fn ($o) => $o['kendaraan'] !== null)
                ->unique(fn ($o) => $o['kendaraan']->id)->map(fn ($o) => [$o['user_id'], $o['kendaraan']]);
        } else { // laporan mitra lama: hanya kendaraan pelapor yang tercatat
            $daftar = collect($laporan->jenis_kegiatan === 'mitra' && $laporan->kendaraan ? [[(string) $laporan->user_id, $laporan->kendaraan]] : []);
        }

        return $daftar->filter(fn ($p) => $p[1]->kepemilikan === 'pribadi')->values();
    }

    /**
     * Kendaraan pribadi di laporan ini beserta hitungan & keadaan klaimnya.
     *
     * @return Collection<int, array{user_id: string, nama: string, kendaraan: Kendaraan, km: ?float, kantor: ?string, cadangan: bool, tarif: float,
     *     bbm_per_km: float, sumber_bbm: string, penyusutan_per_km: float, nominal: ?float, keadaan: string, reimburse: ?Reimburse, rute: ?string}>
     *     keadaan: belum | diajukan (nota lama dari teknisi masih diperiksa) | sudah
     */
    public static function daftar(LaporanKerja $laporan): Collection
    {
        if (! self::tersedia() || $laporan->status !== 'selesai' || ($pembawa = self::pembawa($laporan))->isEmpty()) {
            return collect();
        }
        $reimburse = Reimburse::where('laporan_id', $laporan->id)->where('status', '!=', 'ditolak')->orderByDesc('id')->get();
        $kantor = KantorLaporan::tersedia() ? LaporanKantor::where('laporan_id', $laporan->id)->get()->keyBy(fn ($k) => (string) $k->user_id) : collect();
        $biaya = $laporan->customer_id ? Biaya::where('customer_id', $laporan->customer_id)->first() : null;
        $tujuan = self::titikTujuan($laporan, $biaya);

        return $pembawa->map(function ($p) use ($laporan, $reimburse, $kantor, $biaya, $tujuan) {
            [$uid, $k] = $p;
            $asal = $kantor->get($uid);
            $km = (float) ($asal?->jarak_km ?? $biaya?->jarak_tempuh ?? 0);
            $tarif = KendaraanLaporan::tarif($k);
            $penyusutan = max(0.0, (float) $k->penyusutan_per_km);
            $r = $reimburse->first(fn ($r) => $r->klaim_kunci === self::kunci($laporan, $k) || (string) $r->user_id === $uid);

            return [
                'user_id' => $uid, 'nama' => KehadiranLaporan::nama($uid), 'kendaraan' => $k,
                'km' => $km > 0 ? $km : null, 'kantor' => $asal?->nama, 'cadangan' => (bool) $asal?->jarak_cadangan,
                'bbm_per_km' => $tarif['bbm_per_km'], 'sumber_bbm' => $tarif['sumber_bbm'], 'penyusutan_per_km' => $penyusutan,
                'tarif' => $tarif['bbm_per_km'] + $penyusutan, 'nominal' => $km > 0 ? self::hitung($km, $tarif['bbm_per_km'] + $penyusutan) : null,
                'keadaan' => ! $r ? 'belum' : ($r->status === 'diajukan' ? 'diajukan' : 'sudah'), 'reimburse' => $r,
                'rute' => $tujuan ? KantorLaporan::tautanRute(KantorLaporan::kantorArea($asal?->area_id) ?? KantorLaporan::pusat(), ...$tujuan) : null,
            ];
        });
    }

    public static function hitung(float $km, float $tarifPerKm): float
    {
        return round($km * 2 * $tarifPerKm);
    }

    private static function kunci(LaporanKerja $laporan, Kendaraan $k): string
    {
        return $laporan->id . ':' . $k->id;
    }

    /** Titik lokasi laporan untuk tombol Lihat rute: titik mitra di menu Biaya, atau titik work order asalnya. */
    private static function titikTujuan(LaporanKerja $laporan, ?Biaya $biaya): ?array
    {
        if (! KantorLaporan::tersedia()) {
            return null;
        }
        if ($biaya?->lat !== null && $biaya?->lng !== null) {
            return [(float) $biaya->lat, (float) $biaya->lng];
        }
        try {
            $wo = WorkOrder::where('laporan_kerja_id', $laporan->id)->first();

            return $wo ? (DisiplinWorkOrder::titikSasaran($wo)[0] ?? null) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Buat klaim. Mengembalikan Reimburse, atau pesan kesalahan untuk admin.
     *
     * @param float $km jarak sekali jalan; @param float $nominal yang dibayar (boleh berbeda dari hitungan sistem)
     */
    public static function klaim(LaporanKerja $laporan, string $userId, float $km, float $nominal): Reimburse|string
    {
        try {
            return DB::transaction(function () use ($laporan, $userId, $km, $nominal) {
                // baris laporan dikunci: tombol tertekan dua kali / dua admin / laporan sedang dibatalkan
                $laporan = LaporanKerja::whereKey($laporan->id)->lockForUpdate()->firstOrFail();
                if ($laporan->status !== 'selesai') {
                    return 'Laporan ini belum disetujui, jadi kendaraannya belum bisa diklaim.';
                }
                $p = self::daftar($laporan)->firstWhere('user_id', $userId);
                if (! $p) {
                    return 'Orang ini tidak membawa kendaraan pribadi di laporan ini.';
                }
                if ($p['keadaan'] !== 'belum') {
                    return $p['keadaan'] === 'diajukan'
                        ? $p['nama'] . ' sudah mengajukan nota BBM untuk laporan ini. Proses pengajuan itu di menu Reimburse.' : 'Kendaraan ini sudah diklaim.';
                }
                $sistem = self::hitung($km, $p['tarif']);
                $r = Reimburse::create([
                    'laporan_id' => $laporan->id, 'user_id' => $userId, 'kendaraan_id' => $p['kendaraan']->id, 'jenis' => 'bbm',
                    'tanggal_beli' => $laporan->tanggal_kegiatan, 'nominal' => $sistem > 0 ? $sistem : $nominal, 'nominal_disetujui' => $nominal,
                    'keterangan' => 'Kendaraan pribadi, ' . BatasTransport::km($km) . ' km x 2' . ($p['kantor'] ? ' dari ' . $p['kantor'] : ''),
                    'status' => 'disetujui', 'diproses_oleh' => session('user_name'), 'diproses_pada' => now(),
                    'klaim' => ['km' => $km, 'km_sistem' => $p['km'], 'kantor' => $p['kantor'], 'bbm_per_km' => round($p['bbm_per_km'], 2),
                        'penyusutan_per_km' => $p['penyusutan_per_km'], 'hitungan' => $sistem, 'oleh' => session('user_id')],
                    'klaim_kunci' => self::kunci($laporan, $p['kendaraan']),
                ]);
                Audit::catat('reimburse.klaim', $r, null, 'Klaim kendaraan pribadi ' . $p['nama'] . ' (' . $p['kendaraan']->nama . ') dari laporan #' . $laporan->id . ': ' . formatRupiah($nominal),
                    null, ['laporan_id' => $laporan->id, 'km' => $km, 'hitungan' => $sistem, 'nominal' => $nominal]);

                return $r;
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                return 'Kendaraan ini sudah diklaim.';
            }
            throw $e;
        }
    }

    /** Batalkan satu klaim yang belum dicairkan (kendaraannya bisa diklaim lagi dari laporan). */
    public static function batalkan(Reimburse $klaim, string $alasan): bool
    {
        return DB::transaction(function () use ($klaim, $alasan) {
            $r = Reimburse::with('kendaraan')->whereKey($klaim->id)->lockForUpdate()->first();
            if (! $r || ! $r->klaim || $r->status === 'dicairkan' || $r->pencairan_id) {
                return false;
            }
            $r->delete();
            KomentarReimburse::catatTerhapus($r);
            Audit::catat('reimburse.klaim_batal', $r, null, 'Klaim kendaraan pribadi #' . $r->id . ' dibatalkan: ' . $alasan, ['laporan_id' => $r->laporan_id, 'user_id' => $r->user_id, 'nominal' => $r->nominal_disetujui], null);

            return true;
        });
    }

    /** Laporan dibatalkan: klaimnya ikut batal. Nota yang diajukan teknisi dan klaim yang sudah dicairkan tidak disentuh. */
    public static function laporanDibatalkan(LaporanKerja $laporan): string
    {
        if (! self::tersedia()) {
            return '';
        }
        $hasil = Reimburse::where('laporan_id', $laporan->id)->whereNotNull('klaim')->get()->map(fn ($r) => self::batalkan($r, 'laporan #' . $laporan->id . ' dibatalkan'));

        return ($hasil->contains(true) ? ' Klaim kendaraan pribadinya ikut dibatalkan.' : '')
            . ($hasil->contains(false) ? ' Klaim kendaraan pribadi yang sudah dicairkan tetap tercatat.' : '');
    }
}

<?php

namespace App\Services;

use App\Models\KpiPeriode;
use App\Models\LaporanJeda;
use App\Models\LaporanKehadiran;
use App\Models\LaporanKendaraan;
use App\Models\LaporanKerja;
use App\Models\Reimburse;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderBarang;
use App\Models\WorkOrderCatatan;
use App\Models\WorkOrderTeknisi;
use App\Services\Kpi\HitungKpi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Admin mengganti satu orang di tim WO: yang mengambil ternyata bukan yang mengerjakan.
 *
 * - WO berjalan: status tidak berubah. Jam kerja pengganti dihitung sejak pergantian (LaporanDariWorkOrder).
 * - WO selesai: nama di WO dan laporannya dikoreksi bersama, jam laporan tetap. Ditolak bila laporannya sudah
 *   disetujui atau KPI bulan itu sudah dikunci.
 * - Pengganti tidak mendapat nilai kecepatan ambil maupun bonus luar jam: ia tidak mengambil WO itu dari antrean.
 * - Pengganti yang sudah ada di tim: orang lama dikeluarkan, perannya (teknisi utama) diteruskan.
 */
class GantiTeknisi
{
    public const AKSI = 'ganti_teknisi';

    /** Alasan WO ini tidak bisa diganti teknisinya; null = bisa. */
    public static function alasanTidakBisa(WorkOrder $wo): ?string
    {
        if (in_array($wo->status, AlurWorkOrder::BERJALAN, true)) {
            return null;
        }
        if ($wo->status !== 'selesai') {
            return $wo->status === 'baru' ? 'Work order belum diambil teknisi.' : 'Work order sudah dibatalkan.';
        }
        $laporan = $wo->laporan_kerja_id ? LaporanKerja::find($wo->laporan_kerja_id) : null;
        if ($laporan && ($laporan->status === 'selesai' || $laporan->penagihan_id)) {
            return 'Laporan kerjanya sudah disetujui. Batalkan persetujuan laporannya dulu.';
        }
        if ($laporan && $laporan->status === PengajuanWo::LAPORAN_DITUTUP) {
            return 'Laporan kerjanya sudah ditutup.';
        }
        if ($wo->selesai_at && KpiPeriode::where('periode', $wo->selesai_at->format('Y-m'))->where('status', 'terkunci')->exists()) {
            return 'KPI periode ' . $wo->selesai_at->format('Y-m') . ' sudah dikunci.';
        }

        return null;
    }

    /** @return string[] hal yang perlu diperiksa admin setelah pergantian */
    public static function ganti(WorkOrder $wo, int $dari, int $ke, string $alasan): array
    {
        $alasan = trim($alasan);
        if (mb_strlen($alasan) < 5) {
            throw new InvalidArgumentException('Tulis alasan pergantian agar kedua teknisi tahu.');
        }
        if ($dari === $ke) {
            throw new InvalidArgumentException('Pilih pengganti yang berbeda.');
        }
        $nama = User::whereIn('id', [$dari, $ke])->pluck('name', 'id');
        [$namaDari, $namaKe] = [$nama[$dari] ?? "#$dari", $nama[$ke] ?? "#$ke"];

        [$laporan, $periksa] = DB::transaction(function () use ($wo, $dari, $ke, $alasan, $namaDari, $namaKe) {
            $segar = WorkOrder::whereKey($wo->id)->lockForUpdate()->first();
            // laporan dikunci lebih dulu supaya tidak disetujui di tengah pergantian
            $laporan = $segar->status === 'selesai' && $segar->laporan_kerja_id
                ? LaporanKerja::whereKey($segar->laporan_kerja_id)->lockForUpdate()->first() : null;
            if ($tolak = self::alasanTidakBisa($segar)) {
                throw new InvalidArgumentException($tolak);
            }
            $lama = WorkOrderTeknisi::where('work_order_id', $segar->id)->where('user_id', $dari)->first();
            if (! $lama) {
                throw new InvalidArgumentException($namaDari . ' sudah tidak ada di tim work order ini.');
            }
            $selesai = $segar->status === 'selesai';
            $baru = WorkOrderTeknisi::where('work_order_id', $segar->id)->where('user_id', $ke)->first();
            $utama = (bool) $lama->utama;
            $lama->delete();
            if ($baru) {
                $baru->update(['utama' => $baru->utama || $utama]);
            } else {
                WorkOrderTeknisi::create(['work_order_id' => $segar->id, 'user_id' => $ke, 'utama' => $utama, 'ditugaskan_oleh' => session('user_id')]
                    + ($selesai ? ['created_at' => $lama->created_at] : [])); // koreksi setelah selesai: tetap di bulan pengerjaannya
            }

            $periksa = [];
            if ($selesai) {
                self::pindahGaransi($segar->id, $dari, $ke);
                if ($laporan) {
                    self::pindahLaporan($laporan, $dari, $ke);
                    $periksa[] = 'jam, barang, dan kendaraan di laporan #' . $laporan->id;
                    if (Reimburse::where('laporan_id', $laporan->id)->where('user_id', (string) $dari)->where('status', '!=', 'ditolak')->exists()) {
                        $periksa[] = 'reimburse ' . $namaDari . ' di laporan itu (tidak ikut dipindah)';
                    }
                }
            } elseif (self::pindahBarang($segar->id, $dari, $ke)) {
                $periksa[] = 'barang yang dicatat ' . $namaDari . ' (sekarang atas nama ' . $namaKe . ')';
            }
            AlurWorkOrder::catat($segar, self::AKSI, $segar->status, $segar->status, "{$namaDari} digantikan {$namaKe}. {$alasan}");
            $wo->setRawAttributes($segar->getAttributes(), true);

            return [$laporan, $periksa];
        });
        $wo->unsetRelation('penugasan')->unsetRelation('log')->unsetRelation('laporan');
        if ($laporan) {
            KantorLaporan::catat($laporan->fresh());
        }
        Audit::catat('work_order.ganti_teknisi', $wo, null, "{$wo->nomor}: {$namaDari} digantikan {$namaKe}. {$alasan}",
            ['user_id' => $dari], ['user_id' => $ke, 'laporan_id' => $laporan?->id]);

        AlurWorkOrder::kabari($wo, [$dari], "Anda tidak lagi tercatat di work order ini, digantikan {$namaKe}. Alasan: {$alasan}");
        AlurWorkOrder::kabari($wo, [$ke], "Anda tercatat menggantikan {$namaDari}. Alasan: {$alasan}" . match (true) {
            $wo->status === 'selesai' => $laporan && $laporan->status !== 'draft' ? '' : '. Lengkapi laporan kerja',
            $wo->status === 'dikerjakan' => '. Jam kerja Anda dihitung mulai sekarang',
            default => '',
        });

        return $periksa;
    }

    /** Waktu orang ini masuk menggantikan di tengah pekerjaan; null = tidak ada pergantian, atau ia ada sejak awal. */
    public static function mulaiPengganti(WorkOrder $wo, ?WorkOrderTeknisi $orang, $mulai, $selesai): ?\Carbon\Carbon
    {
        if (! $orang || ! $orang->created_at || ! $mulai || ! $wo->log->contains('aksi', self::AKSI)) {
            return null;
        }
        $masuk = $orang->created_at->copy()->startOfMinute();

        return $masuk->gt($mulai) && $masuk->lt($selesai) ? $masuk : null;
    }

    /** Catatan garansi menilai siapa yang mengerjakan; catatan status (telat mulai, dsb.) tetap pada pemegang WO saat itu. */
    private static function pindahGaransi(int $woId, int $dari, int $ke): void
    {
        if (! DisiplinWorkOrder::siap()) {
            return;
        }
        $q = fn (int $uid) => WorkOrderCatatan::where('work_order_id', $woId)->where('jenis', 'garansi')->where('user_id', $uid);
        $q($ke)->exists() ? $q($dari)->delete() : $q($dari)->update(['user_id' => $ke]);
    }

    /** Barang yang dicatat selama WO berjalan ikut pindah, supaya masuk ke draf laporan pengganti. */
    private static function pindahBarang(int $woId, int $dari, int $ke): bool
    {
        if (! Schema::hasTable('work_order_barang')) {
            return false;
        }
        $lama = WorkOrderBarang::where('work_order_id', $woId)->where('user_id', $dari)->first();
        if (! $lama) {
            return false;
        }
        $ada = $lama->barang || $lama->barang_kembali;
        $baru = WorkOrderBarang::where('work_order_id', $woId)->where('user_id', $ke)->first();
        if (! $baru) {
            $lama->update(['user_id' => $ke]);

            return $ada;
        }
        foreach (['barang', 'barang_kembali'] as $kolom) {
            $baru->{$kolom} = self::jumlahkan(array_merge($baru->{$kolom} ?? [], $lama->{$kolom} ?? [])) ?: null;
        }
        $baru->save();
        $lama->delete();

        return $ada;
    }

    private static function pindahLaporan(LaporanKerja $laporan, int $dari, int $ke): void
    {
        [$asal, $tujuan] = [(string) $dari, (string) $ke];
        $pelapor = (string) $laporan->user_id;
        $pic = $pelapor === $asal ? $tujuan : $pelapor;

        foreach (['barang', 'barang_kembali'] as $kolom) {
            $isi = json_decode((string) $laporan->{$kolom}, true);
            if (! is_array($isi) || ! $isi) {
                continue;
            }
            $laporan->{$kolom} = json_encode(self::jumlahkan(array_map(function ($b) use ($pelapor, $asal, $tujuan, $pic) {
                if (! is_array($b)) {
                    return $b;
                }
                $pemilik = (string) ($b['user_id'] ?? $pelapor);
                $pemilik = $pemilik === $asal ? $tujuan : $pemilik;
                unset($b['user_id']); // barang pembuat laporan disimpan tanpa user_id

                return $pemilik === $pic ? $b : $b + ['user_id' => $pemilik];
            }, $isi)));
        }
        $laporan->user_id = $pic;
        $laporan->save();

        // rekan yang di-tag: orang lama keluar, pengganti masuk sekali (pembuat laporan tidak di-tag)
        $rekan = Teknisi::where('laporan_id', $laporan->id);
        $diTag = (clone $rekan)->where('teknisi_id', $asal)->exists();
        (clone $rekan)->where('teknisi_id', $asal)->delete();
        if ($pic === $tujuan) {
            (clone $rekan)->where('teknisi_id', $tujuan)->delete();
        } elseif ($diTag && ! (clone $rekan)->where('teknisi_id', $tujuan)->exists()) {
            Teknisi::create(['laporan_id' => $laporan->id, 'teknisi_id' => $tujuan, 'helper' => (HitungKpi::peran([$ke])[$ke] ?? 'teknisi') === 'helper']);
        }

        // jam & tunda: milik pengganti sendiri didahulukan, selebihnya mewarisi jam orang lama
        $punyaJam = KehadiranLaporan::tersedia() && LaporanKehadiran::where('laporan_id', $laporan->id)->where('user_id', $tujuan)->exists();
        $tabel = array_filter([
            LaporanKehadiran::class => KehadiranLaporan::tersedia(),
            LaporanJeda::class => JedaLaporan::tersedia(),
        ]);
        foreach (array_keys($tabel) as $model) {
            $baris = $model::where('laporan_id', $laporan->id)->where('user_id', $asal);
            $punyaJam ? $baris->delete() : $baris->update(['user_id' => $tujuan]);
        }
        if (KendaraanLaporan::tersedia()) {
            $baris = LaporanKendaraan::where('laporan_id', $laporan->id)->where('user_id', $asal);
            LaporanKendaraan::where('laporan_id', $laporan->id)->where('user_id', $tujuan)->exists() ? $baris->delete() : $baris->update(['user_id' => $tujuan]);
            LaporanKendaraan::where('laporan_id', $laporan->id)->where('user_id', $tujuan)->update(['peran' => $pic === $tujuan ? 'pelapor'
                : ((HitungKpi::peran([$ke])[$ke] ?? 'teknisi') === 'helper' ? 'helper' : 'teknisi')]);
        }
    }

    /** Gabungkan baris barang yang sama persis selain jumlahnya. */
    private static function jumlahkan(array $daftar): array
    {
        $hasil = [];
        foreach ($daftar as $b) {
            if (! is_array($b) || ! isset($b['id'], $b['jumlah'])) {
                $hasil[] = $b;
                continue;
            }
            $kunci = 'k' . $b['id'] . '|' . ($b['kondisi'] ?? '') . '|' . ($b['user_id'] ?? '');
            isset($hasil[$kunci]) ? $hasil[$kunci]['jumlah'] += $b['jumlah'] : $hasil[$kunci] = $b;
        }

        return array_values($hasil);
    }
}

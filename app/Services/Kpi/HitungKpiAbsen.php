<?php

namespace App\Services\Kpi;

use App\Models\AbsenCatatan;
use App\Models\AbsenIzin;
use App\Models\Absensi as AbsensiModel;
use App\Models\User;
use App\Services\Absensi;
use App\Services\CatatanAbsen;
use App\Services\IzinAbsen;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * KPI kehadiran (absensi tahap A5, docs/RANCANGAN-ABSENSI.md §4). Data per pengguna untuk keluarga tanggung jawab
 * "kehadiran" (komponen kehadiran & ketepatan), dinilai di HitungKpi::nilaiSkema.
 *
 * - Hanya hari sejak absensi pertama kali dinyalakan (absen_mulai); izin telat / setengah hari / cuti / sakit yang
 *   disetujui tidak dihitung hari wajib (ikut Absensi::rekapBulan).
 * - Catatan disiplin absen yang dikecualikan admin tidak mengurangi. Izin telat "tanpa potongan" = tidak telat,
 *   "potongan ringan" = pengurangan ringan.
 * - Absen yang masih menunggu persetujuan dihitung hadir (ditolak = kembali tidak hadir saat dihitung ulang).
 */
class HitungKpiAbsen
{
    /**
     * @param  int[]  $uids  pengguna yang skemanya memuat keluarga kehadiran
     * @param  callable(int): array  $param  aturan nilai skema pengguna
     * @return array<int, array>
     */
    public static function kumpulkan(Carbon $awal, Carbon $akhir, array $uids, callable $param): array
    {
        try {
            $mulai = Absensi::siap() ? Absensi::get('absen_mulai') : null;
            if (! $uids || ! $mulai || $mulai > $akhir->toDateString()) {
                return [];
            }
            $pengguna = User::whereIn('id', $uids)->get(['id']);
            $rekap = Absensi::rekapBulan($pengguna, $awal);
            $dari = max($awal->toDateString(), $mulai);
            $sampai = min($akhir->toDateString(), today()->toDateString());
            $baris = AbsensiModel::whereIn('user_id', $uids)->whereBetween('tanggal', [$dari, $sampai])->orderBy('tanggal')->get();
            $catatan = CatatanAbsen::siap()
                ? AbsenCatatan::whereIn('user_id', $uids)->whereBetween('tanggal', [$dari, $sampai])->orderBy('tanggal')->get()
                : collect();
            $peta = $catatan->keyBy(fn ($c) => $c->user_id . '|' . $c->tanggal->toDateString() . '|' . $c->jenis);
            $izin = IzinAbsen::siap() ? AbsenIzin::whereIn('id', $baris->pluck('izin_id')->filter()->unique())->get()->keyBy('id') : collect();
        } catch (\Throwable $e) {
            Log::warning('KPI: data absensi tidak terbaca: ' . $e->getMessage());

            return [];
        }

        $hasil = [];
        foreach ($pengguna as $u) {
            $uid = (int) $u->id;
            $r = $rekap[$uid] ?? null;
            if (! $r || $r['wajib'] < 1) {
                continue;
            }
            $p = $param($uid);
            $kecuali = fn (string $jenis) => $catatan->where('user_id', $uid)->where('jenis', $jenis)->where('status', 'dikecualikan')->count();
            $d = [
                'wajib' => $r['wajib'],
                'hadir' => $r['hadir'] + $r['menunggu'],
                'menunggu' => $r['menunggu'],
                'alpa' => max(0, $r['tidak_hadir'] - $kecuali('tidak_hadir')),
                'lupa_pulang' => max(0, $r['lupa_pulang'] - $kecuali('lupa_pulang')),
                'pulang_cepat' => max(0, $r['pulang_cepat'] - $kecuali('pulang_cepat')),
                'telat' => 0, 'menit_telat' => 0, 'telat_ringan' => 0, 'awal' => 0, 'urgensi' => 0,
                'daftar' => [],
            ];
            $toleransi = (int) $p['kpi_absen_toleransi_menit'];
            foreach ($baris->where('user_id', $uid) as $a) {
                if (! $a->masuk_at || $a->masuk_sah === 'ditolak') {
                    continue;
                }
                $tgl = $a->tanggal->toDateString();
                if ($a->urgensi) {
                    $d['urgensi']++;
                    $d['daftar'][] = ['tanggal' => $a->tanggal->format('d-m-Y'), 'jenis' => 'Urgensi (diminta datang)', 'ket' => $a->urgensi_catatan, 'status' => 'bonus'];
                }
                if ($a->status === 'awal' && $a->menit_awal >= (int) $p['kpi_absen_awal_min'] && $a->menit_awal <= (int) $p['kpi_absen_awal_maks']) {
                    $d['awal']++;
                }
                if ($a->status !== 'telat') {
                    continue;
                }
                $menit = (int) $a->menit_telat - $toleransi;
                $c = $peta[$uid . '|' . $tgl . '|telat'] ?? null;
                if ($menit <= 0 || ($c && $c->status === 'dikecualikan')) {
                    continue;
                }
                $iz = $a->izin_id ? ($izin[$a->izin_id] ?? null) : null;
                $setuju = $iz && $iz->status === 'disetujui';
                if (! $c && $setuju && $iz->potongan === 'tanpa') {
                    continue;
                }
                $ringan = $c ? $c->bobot === 'ringan' : ($setuju && $iz->potongan === 'ringan');
                if ($ringan) {
                    $d['telat_ringan']++;
                } else {
                    $d['telat']++;
                    $d['menit_telat'] += $menit;
                }
                $d['daftar'][] = ['tanggal' => $a->tanggal->format('d-m-Y'), 'jenis' => 'Telat ' . $menit . ' menit' . ($ringan ? ' (izin, potongan ringan)' : ''),
                    'ket' => null, 'status' => $c->status ?? 'aktif'];
            }
            foreach ($catatan->where('user_id', $uid)->whereIn('jenis', ['tidak_hadir', 'lupa_pulang', 'pulang_cepat'])->where('status', '!=', 'dikecualikan') as $c) {
                $d['daftar'][] = ['tanggal' => $c->tanggal->format('d-m-Y'), 'jenis' => $c->uraian(), 'ket' => $c->alasan, 'status' => $c->status];
            }
            usort($d['daftar'], fn ($x, $y) => strcmp(Carbon::createFromFormat('d-m-Y', $x['tanggal'])->toDateString(), Carbon::createFromFormat('d-m-Y', $y['tanggal'])->toDateString()));
            $d['daftar'] = array_slice($d['daftar'], 0, 60);
            $hasil[$uid] = $d;
        }

        return $hasil;
    }
}

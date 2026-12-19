<?php

namespace App\Services\Kpi;

use App\Models\AuditLog;
use App\Models\GangguanJaringan;
use App\Models\Tiket;
use App\Models\User;
use App\Services\JadwalKerja;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * KPI operator / admin piket (docs/RANCANGAN-FSM.md bagian Tahap 3).
 *
 * Tugas yang dinilai:
 *  - Gangguan jaringan (pelanggan / router down dari pemantau): sejak terdeteksi down sampai ditindak
 *    (buat tiket, tautkan WO, atau "bukan gangguan").
 *  - Tiket keluhan pelanggan: sejak dicatat sampai ditangani (dibuatkan / ditautkan WO, atau ditutup).
 * Waktu dihitung hanya di dalam jam kantor. Tugas yang selesai sendiri (pelanggan pulih) sebelum target tidak dinilai.
 * Tugas yang tidak ditindak sama sekali melewati target = "terlewat", dibagi rata ke operator piket
 * (pengguna yang skema KPI-nya memuat tugas kantor). Nilai dihitung HitungKpi::nilaiSkema.
 *
 * Tahap 5: "sengaja dimatikan" = tindakan biasa. "Dijadwalkan" (pelanggan tidak di rumah): penjadwalan = tanggapan pertama,
 * lalu bila sampai jam jadwal pelanggan masih down, tindak lanjutnya dinilai lagi mulai jam jadwal.
 * Gangguan yang dikecualikan otomatis (suspend / profile / paket / pengecualian di muka) tidak dinilai.
 *
 * Tahap 5b: waktu dihitung menurut jadwal kerja (shift) MASING-MASING pelaku (JadwalKerja); pengguna tanpa jadwal
 * memakai jam kantor global seperti sebelumnya. Tugas terlewat hanya dibebankan ke operator piket yang sedang bekerja
 * selama tugas itu terbuka, sebanding dengan menit kerjanya di rentang itu (shift yang sudah habis / belum datang tidak kena).
 */
class HitungKpiOperator
{
    /**
     * @param  callable(int): array  $param  aturan nilai skema pengguna (target per pelaku)
     * @param  int[]  $piket  pengguna yang menanggung tugas terlewat
     */
    public static function kumpulkan(Carbon $awal, Carbon $akhir, array $p, ?callable $param = null, array $piket = []): array
    {
        $kosong = fn () => ['tindakan' => 0, 'tepat' => 0, 'telat' => 0, 'luar_kantor' => 0, 'terlewat' => 0.0, 'tutup_ulang' => 0, 'telat_daftar' => [],
            'wo_terlantar' => 0, 'tiket_terlantar' => 0, 'terlantar_daftar' => []];
        $param ??= fn ($uid) => $p;
        $d = [];
        $tambah = function ($uid) use (&$d, $kosong) {
            $d[$uid] ??= $kosong();

            return $uid;
        };
        $terlewat = [];
        $calon = []; // tugas tak ditindak: [label, mulai, ujung, target]
        JadwalKerja::reset();
        $batasAkhir = now()->min($akhir->copy()->endOfDay()->addDays(7)); // tugas akhir bulan masih diberi waktu

        $nilaiTugas = function (Carbon $mulai, ?Carbon $ditindak, $oleh, ?Carbon $selesaiSendiri, string $kunciTarget, string $label) use (&$d, $tambah, &$calon, $batasAkhir, $param, $p) {
            if ($ditindak) {
                if (! $oleh) {
                    return; // ditindak otomatis (tiket sudah ada sebelum gangguan terdeteksi)
                }
                $u = $tambah((int) $oleh);
                $target = (int) $param($u)[$kunciTarget];
                $d[$u]['tindakan']++;
                $menit = JadwalKerja::menit($u, $mulai, $ditindak);
                if ($menit <= $target) {
                    $d[$u]['tepat']++;
                } else {
                    $d[$u]['telat']++;
                    if (count($d[$u]['telat_daftar']) < 50) {
                        $d[$u]['telat_daftar'][] = ['tugas' => $label, 'menit' => $menit, 'target' => $target];
                    }
                }
                if (! JadwalKerja::dalam($u, $ditindak)) {
                    $d[$u]['luar_kantor']++;
                }

                return;
            }
            $ujung = $selesaiSendiri ? $selesaiSendiri->min($batasAkhir) : $batasAkhir;
            $calon[] = [$label, $mulai->copy(), $ujung->copy(), (int) $p[$kunciTarget]];
        };

        $kecuali = [];
        try {
            foreach (GangguanJaringan::whereBetween('down_at', [$awal, $akhir])->get() as $g) {
                $label = 'Down: ' . $g->sasaran();
                if (in_array($g->tindakan, ['sengaja', 'dikecualikan'], true) || $g->jadwal_at) {
                    $kecuali[] = [
                        'sasaran' => $g->sasaran(),
                        'jenis' => $g->jadwal_at && ! in_array($g->tindakan, ['sengaja', 'dikecualikan'], true)
                            ? 'Dijadwalkan ' . $g->jadwal_at->format('d-m H:i') : (GangguanJaringan::TINDAKAN[$g->tindakan] ?? $g->tindakan),
                        'alasan' => $g->jadwal_at && ! $g->tindakan_catatan ? $g->jadwal_alasan : $g->tindakan_catatan,
                    ];
                }
                if ($g->respon_at) {
                    // dijadwalkan: penjadwalan = tanggapan pertama
                    $nilaiTugas($g->down_at, $g->respon_at, $g->respon_oleh, $g->up_at, 'kpi_op_target_gangguan', $label);
                    $j = $g->jadwal_at;
                    if ($j && $j->lte($batasAkhir) && (! $g->up_at || $g->up_at->gt($j)) && (! $g->tindakan_at || $g->tindakan_at->gt($j))) {
                        $nilaiTugas($j, $g->tindakan_at, $g->tindakan_oleh, $g->up_at, 'kpi_op_target_gangguan', $label . ' (tindak lanjut jadwal ' . $j->format('d-m H:i') . ')');
                    }
                    continue;
                }
                $nilaiTugas($g->down_at, $g->tindakan_at, $g->tindakan_oleh, $g->up_at, 'kpi_op_target_gangguan', $label);
            }
        } catch (\Throwable $e) {
            Log::warning('KPI operator: gangguan tidak terbaca: ' . $e->getMessage());
        }

        try {
            foreach (Tiket::whereBetween('created_at', [$awal, $akhir])->where('kanal', '!=', 'pemantau')->get() as $t) {
                $selesai = in_array($t->status, Tiket::AKTIF, true) ? null : ($t->ditutup_at ?? $t->updated_at);
                $nilaiTugas($t->created_at, $t->ditangani_at, $t->ditangani_oleh, $t->ditangani_at ? null : $selesai, 'kpi_op_target_tiket', 'Tiket ' . $t->nomor);
            }
        } catch (\Throwable $e) {
            Log::warning('KPI operator: tiket tidak terbaca: ' . $e->getMessage());
        }

        // kualitas: tiket ditutup tanpa WO lalu dibuka kembali ≤ N hari
        try {
            $hari = (int) $p['kpi_hari_buka_ulang'];
            foreach (AuditLog::where('aksi', 'tiket.buka')->whereBetween('created_at', [$awal, $akhir])->get() as $a) {
                $s = $a->sebelum ?? [];
                if (($s['status'] ?? null) === 'ditutup' && ! empty($s['ditutup_oleh']) && ! empty($s['ditutup_at'])
                    && Carbon::parse($s['ditutup_at'])->diffInDays($a->created_at) <= $hari) {
                    $d[$tambah((int) $s['ditutup_oleh'])]['tutup_ulang']++;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('KPI operator: tiket dibuka kembali tidak terbaca: ' . $e->getMessage());
        }

        // tutup otomatis: WO belum diambil dibatalkan → admin pembuat; tiket terbuka ditutup → admin pencatat (TutupOtomatis)
        try {
            if (\App\Services\TutupOtomatis::siap()) {
                foreach (\App\Models\WorkOrder::where('tutup_otomatis', 'baru')->whereBetween('tutup_otomatis_at', [$awal, $akhir])->whereNotNull('dibuat_oleh')->get() as $wo) {
                    $u = $tambah((int) $wo->dibuat_oleh);
                    $d[$u]['wo_terlantar']++;
                    if (count($d[$u]['terlantar_daftar']) < 50) {
                        $d[$u]['terlantar_daftar'][] = ['tugas' => $wo->nomor . ' belum diambil, dibatalkan otomatis', 'tanggal' => $wo->tutup_otomatis_at->format('d-m-Y H:i')];
                    }
                }
                foreach (Tiket::whereNotNull('tutup_otomatis_at')->whereBetween('tutup_otomatis_at', [$awal, $akhir])->whereNotNull('dibuat_oleh')->get() as $t) {
                    $u = $tambah((int) $t->dibuat_oleh);
                    $d[$u]['tiket_terlantar']++;
                    if (count($d[$u]['terlantar_daftar']) < 50) {
                        $d[$u]['terlantar_daftar'][] = ['tugas' => 'Tiket ' . $t->nomor . ' tanpa tindakan, ditutup otomatis', 'tanggal' => $t->tutup_otomatis_at->format('d-m-Y H:i')];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('KPI operator: tutup otomatis tidak terbaca: ' . $e->getMessage());
        }

        // tugas terlewat: hanya bila operator piket (gabungan jadwalnya) sempat bekerja > target selama tugas terbuka;
        // dibagi ke yang bekerja di rentang itu, sebanding menit kerjanya (tanpa jadwal: jam kantor global = dibagi rata)
        if ($calon) {
            if (! $piket) {
                $piket = array_keys($d); // tidak ada skema bertugas kantor: dibagi ke operator yang aktif bulan ini
            }
            $piket = array_values(array_unique(array_map('intval', $piket)));
            foreach ($calon as [$label, $mulai, $ujung, $target]) {
                if (JadwalKerja::menitGabungan($piket, $mulai, $ujung) <= $target) {
                    continue;
                }
                $terlewat[] = $label;
                $porsi = [];
                foreach ($piket as $uid) {
                    $porsi[$uid] = JadwalKerja::menit($uid, $mulai, $ujung);
                }
                $total = array_sum($porsi);
                foreach ($porsi as $uid => $m) {
                    if ($total > 0 && $m > 0) {
                        $d[$tambah($uid)]['terlewat'] += $m / $total;
                    }
                }
            }
        }

        return ['data' => $d, 'terlewat' => array_slice($terlewat, 0, 100), 'jumlah_terlewat' => count($terlewat),
            'kecuali' => array_slice($kecuali, 0, 50), 'jumlah_kecuali' => count($kecuali)];
    }
}

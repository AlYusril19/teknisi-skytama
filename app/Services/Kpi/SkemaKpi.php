<?php

namespace App\Services\Kpi;

use App\Models\KpiSkema;
use App\Models\KpiSkemaUser;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Skema KPI: siapa dibebani tanggung jawab apa, dengan aturan nilai apa.
 *
 * Skema efektif satu pengguna = pengecualian per pengguna (kpi_skema_user) bila ada,
 * selain itu skema aktif yang memuat role-nya. Tanpa skema = tidak dinilai KPI.
 * Aturan nilai skema = pengaturan KPI global, ditimpa isian skema yang diisi.
 */
class SkemaKpi
{
    /** Tanggung jawab yang bisa dibebankan. keluarga menentukan data & pengurangan yang ikut dinilai. */
    public const KOMPONEN = [
        'kecepatan' => ['label' => 'Kecepatan ambil work order', 'keluarga' => 'lapangan',
            'ket' => 'WO yang diambil sendiri ≤ target (menit di dalam jam kerja shift)'],
        'penyelesaian' => ['label' => 'Penyelesaian work order', 'keluarga' => 'lapangan',
            'ket' => 'Poin WO selesai (bobot jenis × kesulitan × porsi tim) dibanding tertinggi'],
        'jadwal' => ['label' => 'Tepat jadwal', 'keluarga' => 'lapangan',
            'ket' => 'WO berjadwal yang selesai ≤ jadwal + durasi standar'],
        'kualitas' => ['label' => 'Kualitas pekerjaan', 'keluarga' => 'lapangan',
            'ket' => 'Tanpa tiket dibuka kembali, revisi laporan, aduan mitra'],
        'respon' => ['label' => 'Kecepatan tindakan gangguan & tiket', 'keluarga' => 'kantor',
            'ket' => 'Pelanggan down / tiket ditindak ≤ target (menit jam kantor)'],
        'volume' => ['label' => 'Jumlah tindakan', 'keluarga' => 'kantor',
            'ket' => 'Jumlah gangguan / tiket yang ditindak dibanding tertinggi'],
        'kualitas_op' => ['label' => 'Kualitas administrasi', 'keluarga' => 'kantor',
            'ket' => 'Tanpa aduan mitra terbukti & tiket ditutup lalu dibuka kembali'],
        'kehadiran' => ['label' => 'Kehadiran', 'keluarga' => 'kehadiran',
            'ket' => 'Hari hadir ÷ hari wajib menurut absensi (izin / cuti / sakit disetujui tidak dihitung wajib)'],
        'ketepatan' => ['label' => 'Ketepatan waktu masuk', 'keluarga' => 'kehadiran',
            'ket' => 'Hari masuk tanpa telat (lewat toleransi) ÷ hari hadir'],
    ];

    public const KELUARGA = [
        'lapangan' => 'Pekerjaan lapangan (work order)',
        'kantor' => 'Tugas kantor (gangguan jaringan & tiket)',
        'kehadiran' => 'Kehadiran (absensi)',
    ];

    /** Aturan nilai yang boleh diatur per skema (kosong = ikut pengaturan global). */
    public const NILAI = [
        'Insentif & bonus' => ['kpi_rupiah_per_poin', 'kpi_bonus_maks', 'kpi_bonus_luar_jam', 'kpi_op_bonus_luar_kantor'],
        'Target lapangan (menit jam kerja)' => ['kpi_target_urgen', 'kpi_target_massal', 'kpi_target_diutamakan', 'kpi_target_lain'],
        'Target kantor (menit jam kantor)' => ['kpi_op_target_gangguan', 'kpi_op_target_tiket'],
        'Pengurangan' => ['kpi_kurang_telat', 'kpi_kurang_telat_urgen', 'kpi_kurang_buka_ulang', 'kpi_kurang_revisi',
            'kpi_op_kurang_telat', 'kpi_op_kurang_terlewat', 'kpi_op_kurang_tutup_ulang', 'kpi_kurang_aduan',
            'kpi_kurang_garansi', 'kpi_kurang_telat_mulai', 'kpi_kurang_lama_kerja', 'kpi_kurang_sekaligus', 'kpi_kurang_lokasi', 'kpi_kurang_laporan',
            'kpi_kurang_tutup_kerja', 'kpi_kurang_tutup_tunda', 'kpi_op_kurang_wo_terlantar', 'kpi_op_kurang_tiket_terlantar'],
        'Absensi (kehadiran)' => ['kpi_absen_toleransi_menit', 'kpi_absen_kurang_telat', 'kpi_absen_kurang_telat_menit', 'kpi_absen_kurang_telat_ringan',
            'kpi_absen_kurang_alpa', 'kpi_absen_kurang_lupa_pulang', 'kpi_absen_kurang_pulang_cepat', 'kpi_absen_bonus_awal', 'kpi_absen_awal_min',
            'kpi_absen_awal_maks', 'kpi_absen_bonus_awal_maks', 'kpi_absen_bonus_urgensi'],
    ];

    private static ?Collection $aktif = null;

    private static ?array $peta = null;

    /** Skema aktif. */
    public static function aktif(): Collection
    {
        if (self::$aktif === null) {
            try {
                self::$aktif = KpiSkema::where('aktif', true)->orderBy('id')->get()->keyBy('id');
            } catch (\Throwable $e) {
                Log::warning('Tabel skema KPI belum siap: ' . $e->getMessage());
                self::$aktif = collect();
            }
        }

        return self::$aktif;
    }

    /**
     * Skema efektif semua pengguna (kecuali mitra).
     *
     * @return array<int, array{skema: ?KpiSkema, sumber: string, alasan: ?string}>  sumber: role | pengguna | -
     */
    public static function peta(): array
    {
        if (self::$peta === null) {
            $aktif = self::aktif();
            $perRole = [];
            foreach ($aktif as $s) {
                foreach ((array) $s->peran as $r) {
                    $perRole[$r] ??= $s;
                }
            }
            $kecuali = [];
            try {
                $kecuali = KpiSkemaUser::get()->keyBy('user_id')->all();
            } catch (\Throwable $e) {
            }
            self::$peta = [];
            foreach (User::where('role', '!=', 'mitra')->get(['id', 'role']) as $u) {
                if (isset($kecuali[$u->id])) {
                    $k = $kecuali[$u->id];
                    self::$peta[$u->id] = ['skema' => $k->kpi_skema_id ? $aktif->get($k->kpi_skema_id) : null, 'sumber' => 'pengguna', 'alasan' => $k->alasan];
                } else {
                    self::$peta[$u->id] = ['skema' => $perRole[$u->role] ?? null, 'sumber' => isset($perRole[$u->role]) ? 'role' : '-', 'alasan' => null];
                }
            }
        }

        return self::$peta;
    }

    /**
     * Apakah pengguna perlu melihat menu "KPI Saya": punya skema efektif, atau pernah punya nilai KPI.
     * Ringan (tanpa memuat semua pengguna). Gagal membaca = tampilkan (aman).
     */
    public static function dinilai($userId): bool
    {
        try {
            $uid = (int) $userId;
            if (! $uid) {
                return false;
            }
            $k = KpiSkemaUser::where('user_id', $uid)->first();
            if ($k) {
                $ada = $k->kpi_skema_id && KpiSkema::whereKey($k->kpi_skema_id)->where('aktif', true)->exists();
            } else {
                $role = (string) User::whereKey($uid)->value('role');
                $ada = $role !== '' && self::aktif()->contains(fn ($s) => in_array($role, (array) $s->peran, true));
            }

            return $ada || \App\Models\KpiNilai::where('user_id', $uid)->exists();
        } catch (\Throwable $e) {
            return true;
        }
    }

    public static function untuk($userId): ?KpiSkema
    {
        return self::peta()[(int) $userId]['skema'] ?? null;
    }

    /** Aturan nilai skema: pengaturan global ditimpa isian skema. */
    public static function param(?KpiSkema $s): array
    {
        $p = PengaturanKpi::semua();
        foreach ((array) ($s?->nilai ?? []) as $k => $v) {
            if ($v !== null && $v !== '' && array_key_exists($k, $p)) {
                $p[$k] = (string) $v;
            }
        }

        return $p;
    }

    /** Keluarga tanggung jawab yang dimuat skema: lapangan / kantor. */
    public static function keluarga(?KpiSkema $s): array
    {
        return collect(array_keys((array) ($s?->komponen ?? [])))
            ->map(fn ($k) => self::KOMPONEN[$k]['keluarga'] ?? null)->filter()->unique()->values()->all();
    }

    public static function reset(): void
    {
        self::$aktif = null;
        self::$peta = null;
    }
}

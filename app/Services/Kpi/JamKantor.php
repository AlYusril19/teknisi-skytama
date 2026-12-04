<?php

namespace App\Services\Kpi;

use App\Models\HariLibur;
use Carbon\Carbon;

/**
 * Jam kantor operator (Pengaturan KPI): jam mulai–selesai pada hari kerja, kecuali tanggal di menu Hari Libur.
 * Keterlambatan operator hanya dihitung dari menit di dalam jam kantor.
 */
class JamKantor
{
    /** @return int[] hari kerja ISO (1 = Senin … 7 = Minggu) */
    public static function hari(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) PengaturanKpi::get('kpi_kantor_hari'))), fn ($h) => $h >= 1 && $h <= 7));
    }

    /** Apakah waktu ini di dalam jam kantor. */
    public static function dalam(Carbon $t): bool
    {
        if (! in_array($t->dayOfWeekIso, self::hari(), true) || HariLibur::pada($t)) {
            return false;
        }
        [$a, $b] = self::jendela($t);

        return $t->gte($a) && $t->lt($b);
    }

    /** Menit di dalam jam kantor antara dua waktu. */
    public static function menit(Carbon $dari, Carbon $sampai): int
    {
        if ($sampai->lte($dari)) {
            return 0;
        }
        $mulai = $dari->copy()->startOfDay();
        if ($mulai->diffInDays($sampai) > 62) {
            $mulai = $sampai->copy()->subDays(62)->startOfDay();
        }
        $hari = self::hari();
        $libur = [];
        try {
            $libur = HariLibur::whereBetween('tanggal', [$mulai->toDateString(), $sampai->toDateString()])
                ->pluck('tanggal')->map(fn ($t) => Carbon::parse($t)->toDateString())->flip()->all();
        } catch (\Throwable $e) {
        }
        $detik = 0;
        for ($d = $mulai->copy(); $d->lte($sampai); $d->addDay()) {
            if (! in_array($d->dayOfWeekIso, $hari, true) || isset($libur[$d->toDateString()])) {
                continue;
            }
            [$a, $b] = self::jendela($d);
            $a = $a->max($dari);
            $b = $b->min($sampai);
            if ($b->gt($a)) {
                $detik += $b->getTimestamp() - $a->getTimestamp();
            }
        }

        return intdiv($detik, 60);
    }

    public static function label(): string
    {
        $nama = [1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

        return implode(', ', array_map(fn ($h) => $nama[$h], self::hari())) . ' ' . PengaturanKpi::get('kpi_kantor_mulai') . '–' . PengaturanKpi::get('kpi_kantor_selesai');
    }

    /** Jendela jam kantor global pada satu hari, atau null bila bukan hari kantor / hari libur. Dipakai JadwalKerja sebagai cadangan. */
    public static function rentangHari(Carbon $hari, ?array $libur = null): ?array
    {
        if (! in_array($hari->dayOfWeekIso, self::hari(), true)) {
            return null;
        }
        if ($libur !== null ? isset($libur[$hari->toDateString()]) : HariLibur::pada($hari)) {
            return null;
        }

        return self::jendela($hari->copy()->startOfDay());
    }

    private static function jendela(Carbon $hari): array
    {
        $a = $hari->copy()->setTimeFromTimeString((string) PengaturanKpi::get('kpi_kantor_mulai'));
        $b = $hari->copy()->setTimeFromTimeString((string) PengaturanKpi::get('kpi_kantor_selesai'));
        if ($b->lte($a)) {
            $b->addDay();
        }

        return [$a, $b];
    }
}

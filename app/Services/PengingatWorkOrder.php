<?php

namespace App\Services;

use App\Jobs\SendTelegramNotification;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Kpi\PengaturanKpi;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Pengingat WO belum diambil: WO berstatus "baru" tanpa teknisi selama N menit (Pengaturan KPI) dikabarkan
 * ke semua pemegang izin Work Order lewat Telegram + pusat notifikasi, hanya di jam pengingat (bawaan 08:00–21:00).
 * Admin bisa menjeda per WO (durasi + alasan).
 *
 * Dijalankan setelah respons web terkirim (TolakAkunNonaktif, paling sering sekali per menit), memakai token
 * user yang sedang login: API Telegram Gudang butuh token, jadi tidak bisa dari cron. Lonceng tetap memuat
 * jumlah WO terlambat secara langsung (tanpa token).
 */
class PengingatWorkOrder
{
    private const KUNCI_CEK = 'fsm:pengingat-wo:cek';

    /** Kolom pengingat sudah dimigrasi? (dicek sekali per proses) */
    private static ?bool $siap = null;

    /** Paling sering sekali per menit (dipanggil di setiap request web). */
    public static function perluCek(): bool
    {
        return self::batasMenit() > 0 && Cache::add(self::KUNCI_CEK, 1, 60);
    }

    public static function batasMenit(): int
    {
        return max(0, (int) PengaturanKpi::get('kpi_wo_ingat_menit'));
    }

    public static function ulangMenit(): int
    {
        return max(0, (int) PengaturanKpi::get('kpi_wo_ingat_ulang'));
    }

    /** Di dalam jam pengingat? (mulai > selesai = melewati tengah malam) */
    public static function dalamJam(?Carbon $waktu = null): bool
    {
        $waktu = $waktu ?? now();
        $mulai = (string) (PengaturanKpi::get('kpi_wo_ingat_mulai') ?: '08:00');
        $selesai = (string) (PengaturanKpi::get('kpi_wo_ingat_selesai') ?: '21:00');
        $jam = $waktu->format('H:i');

        return $mulai <= $selesai ? ($jam >= $mulai && $jam < $selesai) : ($jam >= $mulai || $jam < $selesai);
    }

    /** Hitungan menunggu dimulai saat masuk antrean, atau saat jadwalnya bila WO dijadwalkan lebih lambat. */
    public static function mulaiHitung(WorkOrder $wo): Carbon
    {
        $antre = $wo->antre_at ?? $wo->created_at ?? now();

        return $wo->jadwal && $wo->jadwal->gt($antre) ? $wo->jadwal->copy() : $antre->copy();
    }

    public static function menitMenunggu(WorkOrder $wo, ?Carbon $waktu = null): int
    {
        return max(0, (int) self::mulaiHitung($wo)->diffInMinutes($waktu ?? now(), false));
    }

    public static function dijeda(WorkOrder $wo, ?Carbon $waktu = null): bool
    {
        return $wo->pengingat_jeda_sampai && $wo->pengingat_jeda_sampai->gt($waktu ?? now());
    }

    /** WO baru tanpa teknisi, belum dijeda, yang sudah melewati batas menunggu. */
    public static function terlambat(?Carbon $waktu = null): Collection
    {
        $waktu = $waktu ?? now();
        $batas = self::batasMenit();
        if ($batas <= 0 || ! (self::$siap ??= Schema::hasColumn('work_order', 'pengingat_at'))) {
            return collect();
        }

        return WorkOrder::where('status', 'baru')->whereDoesntHave('penugasan')
            ->where(fn ($q) => $q->whereNull('pengingat_jeda_sampai')->orWhere('pengingat_jeda_sampai', '<=', $waktu))
            ->orderByDesc('urgen')->orderBy('id')->get()
            ->filter(fn (WorkOrder $wo) => self::menitMenunggu($wo, $waktu) >= $batas)
            ->values();
    }

    /** Yang perlu dikabari sekarang: belum pernah diingatkan, atau pengingat terakhir sudah lewat jeda ulang. */
    public static function perluDikabari(?Carbon $waktu = null): Collection
    {
        $waktu = $waktu ?? now();
        $ulang = self::ulangMenit();

        return self::terlambat($waktu)->filter(fn (WorkOrder $wo) => ! $wo->pengingat_at
            || ($ulang > 0 && $wo->pengingat_at->lte($waktu->copy()->subMinutes($ulang))))->values();
    }

    /** Penerima: akun aktif yang perannya memegang izin Work Order (superadmin / owner selalu). */
    public static function penerima(): Collection
    {
        return User::aktif()->get(['id', 'role', 'id_telegram'])
            ->filter(fn ($u) => HakAkses::punya('work_order', HakAkses::peranUntuk($u->id, $u->role)))
            ->values();
    }

    /** Kirim pengingat. Mengembalikan jumlah WO yang dikabarkan. */
    public static function jalankan(?string $token = null, ?Carbon $waktu = null): int
    {
        $waktu = $waktu ?? now();
        try {
            if (self::batasMenit() <= 0 || ! self::dalamJam($waktu)) {
                return 0;
            }
            $wo = self::perluDikabari($waktu);
            if ($wo->isEmpty()) {
                return 0;
            }
            $penerima = self::penerima();

            $baris = $wo->take(10)->map(fn (WorkOrder $w) => ($w->urgen ? '🚨 ' : '• ') . $w->nomor . ' · ' . \Illuminate\Support\Str::limit($w->sasaran(), 50)
                . ' · ' . self::durasi(self::menitMenunggu($w, $waktu)));
            $judul = '⏳ ' . $wo->count() . ' work order belum diambil teknisi';
            $url = $wo->count() === 1 ? route('work-order.show', $wo->first()->id) : route('work-order.index', ['status' => 'baru']);
            $isi = $baris->implode("\n") . ($wo->count() > 10 ? "\n… dan " . ($wo->count() - 10) . ' lainnya' : '')
                . "\n\nTugaskan langsung, atau jeda pengingat dengan alasan di halaman WO.";

            PusatNotifikasi::catat($penerima->pluck('id'), 'wo', $judul, $isi, $url);

            $pesan = '<b>' . e($judul) . "</b>\n" . e($isi) . "\n" . e($url);
            foreach ($penerima->pluck('id_telegram')->map(fn ($c) => trim((string) $c))->filter()->unique() as $chat) {
                // riwayat sudah dicatat di atas untuk semua penerima (termasuk yang tanpa Telegram)
                SendTelegramNotification::dispatch('message', ['message' => $pesan, 'chat_id' => $chat], $token, false);
            }

            WorkOrder::whereIn('id', $wo->pluck('id'))->update(['pengingat_at' => $waktu]);

            return $wo->count();
        } catch (\Throwable $e) {
            Log::warning('Pengingat WO belum diambil gagal: ' . $e->getMessage());

            return 0;
        }
    }

    /** Admin menjeda pengingat satu WO. */
    public static function jeda(WorkOrder $wo, int $menit, string $alasan): void
    {
        $sampai = now()->addMinutes($menit);
        $wo->update([
            'pengingat_jeda_sampai' => $sampai,
            'pengingat_jeda_alasan' => $alasan,
            'pengingat_jeda_oleh' => session('user_id'),
            'pengingat_at' => null, // setelah jeda berakhir langsung diingatkan lagi bila masih belum diambil
        ]);
        AlurWorkOrder::catat($wo, 'jeda_pengingat', $wo->status, $wo->status,
            'Pengingat dijeda ' . self::durasi($menit) . ' (sampai ' . $sampai->format('d-m H:i') . ").\nAlasan: " . $alasan);
        Audit::catat('work_order.jeda_pengingat', $wo, null, $wo->nomor . ' pengingat dijeda ' . self::durasi($menit), null,
            ['sampai' => $sampai->toDateTimeString(), 'alasan' => $alasan]);
    }

    public static function lanjutkan(WorkOrder $wo): void
    {
        $wo->update(['pengingat_jeda_sampai' => null, 'pengingat_jeda_alasan' => null, 'pengingat_jeda_oleh' => null, 'pengingat_at' => null]);
        AlurWorkOrder::catat($wo, 'pengingat_dilanjutkan', $wo->status, $wo->status, 'Jeda pengingat dihentikan.');
        Audit::catat('work_order.lanjutkan_pengingat', $wo, null, $wo->nomor . ' jeda pengingat dihentikan');
    }

    public static function durasi(int $menit): string
    {
        $jam = intdiv($menit, 60);
        $sisa = $menit % 60;

        return trim(($jam ? $jam . ' jam ' : '') . ($sisa || ! $jam ? $sisa . ' menit' : ''));
    }
}

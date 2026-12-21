<?php

namespace App\Nms;

use App\Nms\Models\Perangkat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Satu putaran pengumpulan NMS (dipanggil scheduler nms:kumpulkan tiap 5 menit, bukan saat halaman dibuka). */
class Pengumpul
{
    public const KUNCI_TERAKHIR = 'nms:putaran-terakhir';

    public static function aktif(): bool
    {
        return (bool) config('nms.aktif') && Perangkat::tersedia();
    }

    public function jalankan(?Carbon $waktu = null): array
    {
        if (! self::aktif()) {
            return ['aktif' => false];
        }
        $putaran = new Putaran($waktu);
        $perangkat = Perangkat::where('aktif', true)->orderBy('id')->limit(max(1, (int) config('nms.maks_perangkat', 200)))->get();

        foreach ((array) config('nms.probe', []) as $kelas) {
            try {
                app($kelas)->jalankan($perangkat, $putaran);
            } catch (\Throwable $e) {
                $putaran->catat("Probe {$kelas} gagal: " . $e->getMessage());
                Log::info('NMS probe gagal: ' . $kelas . ' ' . $e->getMessage());
            }
        }
        $analisis = app(Analisis::class)->jalankan($perangkat, $putaran);
        try {
            // peta pelanggan OLT/PON/ODC/ODP (saklar NMS_PETA_PELANGGAN), setelah status router putaran ini diketahui
            $analisis += app(AnalisisTitik::class)->jalankan($putaran);
        } catch (\Throwable $e) {
            $putaran->catat('Analisis peta pelanggan gagal: ' . $e->getMessage());
            Log::info('NMS analisis titik gagal: ' . $e->getMessage());
        }
        try {
            $notif = app(NotifikasiNms::class)->jalankan($putaran->waktu);
        } catch (\Throwable $e) {
            $notif = ['terkirim' => 0];
            Log::info('NMS notifikasi gagal: ' . $e->getMessage());
        }

        $hasil = [
            'aktif' => true,
            'waktu' => $putaran->waktu->toIso8601String(),
            'perangkat' => $perangkat->count(),
            'lama_detik' => $putaran->lama(),
            'snmp_gagal' => count($putaran->snmpGagal),
            'catatan' => $putaran->catatan,
            'notifikasi' => $notif['terkirim'] ?? 0,
            // lingkungan proses yang menjalankan putaran (scheduler = PHP CLI), untuk Status Server
            'lingkungan' => ['sapi' => PHP_SAPI, 'snmp' => extension_loaded('snmp'), 'ping' => \App\Nms\Probe\PingSistem::biner() !== 'ping'],
        ] + $analisis;
        Cache::forever(self::KUNCI_TERAKHIR, $hasil);

        return $hasil;
    }

    public static function terakhir(): ?array
    {
        return Cache::get(self::KUNCI_TERAKHIR);
    }
}

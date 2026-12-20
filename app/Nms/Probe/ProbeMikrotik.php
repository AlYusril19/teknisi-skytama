<?php

namespace App\Nms\Probe;

use App\Nms\Putaran;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tahap 1b: uji internet per ISP. Untuk tiap router induk yang hidup, satu koneksi API lalu /ping ke target
 * lewat jalur masing-masing ISP (routing-table / interface / src-address). Hasil: internet_ok/ms/loss di ISP,
 * sampel sensor "inet", dan Putaran::$internetIsp untuk Analisis (gateway hidup tapi internet gagal = ISP down).
 */
class ProbeMikrotik implements Probe
{
    public function __construct(private PengujiMikrotik $penguji) {}

    public function kode(): string
    {
        return 'mikrotik';
    }

    public static function aktif(): bool
    {
        return (bool) config('nms.mikrotik.aktif') && filled(\App\Nms\KredensialNms::ambil('mikrotik_user'));
    }

    public function jalankan(Collection $perangkat, Putaran $putaran): void
    {
        if (! self::aktif()) {
            return;
        }
        $target = (string) config('nms.mikrotik.target', '8.8.8.8');
        $jumlah = max(1, (int) config('nms.mikrotik.jumlah', 3));
        $byId = $perangkat->keyBy('id');
        $isp = $perangkat->filter(fn ($p) => $p->jenis === 'isp' && $p->induk_id && $p->uji_lewat && filled($p->uji_nilai));
        $sampel = [];

        foreach ($isp->groupBy('induk_id') as $indukId => $daftar) {
            $router = $byId->get($indukId);
            if (! $router || ! filled($router->ip) || ($putaran->pingOk[$indukId] ?? null) === false) {
                continue; // router induk mati: ISP-nya sudah "terdampak"
            }
            if ($putaran->waktuHabis()) {
                $putaran->catat("Uji internet ISP di {$router->nama} dilewati: batas waktu putaran habis.");
                continue;
            }
            try {
                $hasil = $this->penguji->ping($router, $daftar->mapWithKeys(fn ($p) => [$p->id => ['lewat' => $p->uji_lewat, 'nilai' => $p->uji_nilai]])->all(), $target, $jumlah);
            } catch (\Throwable $e) {
                $putaran->catat("API MikroTik {$router->nama}: " . $e->getMessage());
                Log::info("NMS API MikroTik {$router->nama} gagal: " . $e->getMessage());
                foreach ($daftar as $p) {
                    $p->forceFill(['internet_ok' => null, 'internet_error' => mb_substr('API router: ' . $e->getMessage(), 0, 200), 'internet_at' => $putaran->waktu])->save();
                }
                continue;
            }
            foreach ($daftar as $p) {
                $h = $hasil[$p->id] ?? null;
                if (! $h) {
                    continue;
                }
                $putaran->internetIsp[$p->id] = (bool) $h['ok'];
                $p->forceFill([
                    'internet_ok' => (bool) $h['ok'], 'internet_ms' => $h['latensi_ms'], 'internet_loss' => $h['loss_persen'],
                    'internet_at' => $putaran->waktu, 'internet_error' => $h['error'] ? mb_substr($h['error'], 0, 200) : null,
                ])->save();
                $sampel[] = ['sensor' => 'inet', 'perangkat_id' => $p->id, 'interface_id' => null, 'waktu' => $putaran->waktu,
                    'nilai1' => $h['ok'] ? $h['latensi_ms'] : null, 'nilai2' => $h['loss_persen']];
            }
        }
        if ($sampel) {
            DB::table('nms_sampel')->insert($sampel);
        }
    }
}

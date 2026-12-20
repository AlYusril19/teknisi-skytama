<?php

namespace App\Nms;

use App\Nms\Models\Kejadian;
use Illuminate\Support\Carbon;

/**
 * Menyamakan kejadian terbuka di nms_kejadian dengan kondisi putaran ini:
 * kondisi baru → kejadian dibuka, kondisi yang hilang → kejadian ditutup (selesai = waktu putaran).
 * Hanya kejadian milik perangkat / tautan yang ikut diperiksa putaran ini yang boleh ditutup.
 */
class PencatatKejadian
{
    /**
     * @param  array<string, array{jenis: string, perangkat_id: ?int, tautan_id: ?int, keterangan: ?string}>  $aktif  kunci = jenis:perangkat:tautan
     * @param  int[]  $perangkatDiperiksa
     * @param  int[]  $tautanDiperiksa
     * @return array{buka: int, tutup: int}
     */
    public static function sinkron(array $aktif, Carbon $waktu, array $perangkatDiperiksa, array $tautanDiperiksa): array
    {
        $buka = 0;
        $tutup = 0;
        $terbuka = Kejadian::terbuka()->get()->keyBy(fn ($k) => self::kunci($k->jenis, $k->perangkat_id, $k->tautan_id));

        foreach ($aktif as $kunci => $k) {
            if ($ada = $terbuka->get($kunci)) {
                if ($k['keterangan'] && $ada->keterangan !== $k['keterangan']) {
                    $ada->update(['keterangan' => mb_substr($k['keterangan'], 0, 255)]);
                }
                continue;
            }
            Kejadian::create([
                'jenis' => $k['jenis'], 'perangkat_id' => $k['perangkat_id'], 'tautan_id' => $k['tautan_id'],
                'mulai' => $waktu, 'keterangan' => $k['keterangan'] ? mb_substr($k['keterangan'], 0, 255) : null,
            ]);
            $buka++;
        }

        foreach ($terbuka as $kunci => $k) {
            if (isset($aktif[$kunci])) {
                continue;
            }
            $milikPutaran = $k->tautan_id
                ? in_array($k->tautan_id, $tautanDiperiksa, true)
                : ($k->perangkat_id === null || in_array($k->perangkat_id, $perangkatDiperiksa, true));
            if ($milikPutaran) {
                $k->update(['selesai' => $waktu]);
                $tutup++;
            }
        }

        return ['buka' => $buka, 'tutup' => $tutup];
    }

    public static function kunci(string $jenis, ?int $perangkatId, ?int $tautanId): string
    {
        return $jenis . ':' . ($perangkatId ?? '-') . ':' . ($tautanId ?? '-');
    }
}

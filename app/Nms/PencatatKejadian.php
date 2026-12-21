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
     * @param  int[]  $mitraDiperiksa  mitra dedicated yang statusnya ditentukan putaran ini (kunci $aktif memuat mitra_id)
     * @return array{buka: int, tutup: int}
     */
    public static function sinkron(array $aktif, Carbon $waktu, array $perangkatDiperiksa, array $tautanDiperiksa, array $mitraDiperiksa = []): array
    {
        $buka = 0;
        $tutup = 0;
        $terbuka = Kejadian::terbuka()->get()->keyBy(fn ($k) => self::kunci($k->jenis, $k->perangkat_id, $k->tautan_id, $k->mitra_id ?? null, $k->titik_id ?? null));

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
            ] + (! empty($k['mitra_id']) ? ['mitra_id' => $k['mitra_id']] : []));
            $buka++;
        }

        foreach ($terbuka as $kunci => $k) {
            if (isset($aktif[$kunci])) {
                continue;
            }
            $milikPutaran = match (true) {
                ! empty($k->titik_id) => false, // kejadian titik peta pelanggan diurus AnalisisTitik::sinkron
                ! empty($k->mitra_id) => in_array((int) $k->mitra_id, $mitraDiperiksa, true),
                (bool) $k->tautan_id => in_array($k->tautan_id, $tautanDiperiksa, true),
                default => $k->perangkat_id === null || in_array($k->perangkat_id, $perangkatDiperiksa, true),
            };
            if ($milikPutaran) {
                $k->update(['selesai' => $waktu]);
                $tutup++;
            }
        }

        return ['buka' => $buka, 'tutup' => $tutup];
    }

    public static function kunci(string $jenis, ?int $perangkatId, ?int $tautanId, ?int $mitraId = null, ?int $titikId = null): string
    {
        return $jenis . ':' . ($perangkatId ?? '-') . ':' . ($tautanId ?? '-') . ($mitraId ? ':m' . $mitraId : '') . ($titikId ? ':t' . $titikId : '');
    }
}

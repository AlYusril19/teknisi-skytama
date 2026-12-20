<?php

namespace App\Nms;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Data grafik gaya MRTG. 1 jam & 1 hari dari sampel mentah (5 menit), 1 minggu & 1 bulan dari rollup per jam
 * (rata-rata + maksimum, seperti garis rata-rata dan puncak di MRTG).
 */
class Grafik
{
    public const RENTANG = [
        '1j' => ['label' => '1 jam', 'menit' => 60, 'sumber' => 'mentah'],
        '1h' => ['label' => '1 hari', 'menit' => 1440, 'sumber' => 'mentah'],
        '1m' => ['label' => '1 minggu', 'menit' => 10080, 'sumber' => 'jam'],
        '1b' => ['label' => '1 bulan', 'menit' => 43200, 'sumber' => 'jam'],
    ];

    public const SENSOR = ['ping', 'if', 'sistem', 'inet', 'link'];

    /**
     * @return array{rentang: string, sumber: string, titik: list<array{0:int,1:?float,2:?float,3:?float,4:?float}>}
     *               titik: [waktu ms, nilai1, nilai2, maks1, maks2]
     */
    public function seri(string $sensor, int $perangkatId, ?int $interfaceId, string $rentang, ?Carbon $kini = null): array
    {
        $r = self::RENTANG[$rentang] ?? self::RENTANG['1h'];
        $kini = ($kini ?? now())->copy();
        $dari = $kini->copy()->subMinutes($r['menit']);

        if ($r['sumber'] === 'mentah') {
            // sensor "link": interface_id = id link, dibaca per link (router sumber bisa berganti)
            $q = DB::table('nms_sampel')->where('sensor', $sensor)->when($sensor !== 'link', fn ($q) => $q->where('perangkat_id', $perangkatId))
                ->where('waktu', '>=', $dari)->orderBy('waktu');
            in_array($sensor, ['if', 'link'], true) ? $q->where('interface_id', $interfaceId) : $q->whereNull('interface_id');
            $titik = $q->get(['waktu', 'nilai1', 'nilai2'])->map(fn ($b) => [
                Carbon::parse($b->waktu)->getTimestampMs(), self::angka($b->nilai1), self::angka($b->nilai2), null, null,
            ])->all();
        } else {
            $titik = DB::table('nms_rollup')->where('tingkat', 'jam')->where('sensor', $sensor)->when($sensor !== 'link', fn ($q) => $q->where('perangkat_id', $perangkatId))
                ->where('interface_id', in_array($sensor, ['if', 'link'], true) ? (int) $interfaceId : 0)
                ->where('waktu', '>=', $dari->copy()->startOfHour())->orderBy('waktu')
                ->get(['waktu', 'avg1', 'avg2', 'max1', 'max2'])->map(fn ($b) => [
                    Carbon::parse($b->waktu)->getTimestampMs(), self::angka($b->avg1), self::angka($b->avg2), self::angka($b->max1), self::angka($b->max2),
                ])->all();
        }

        return ['rentang' => $rentang, 'sumber' => $r['sumber'], 'titik' => array_values($titik)];
    }

    /**
     * Grafik pelanggan PPPoE. titik: [waktu ms, unduh bps, unggah bps, ping ms, loss %, unduh maks, unggah maks]
     */
    public function seriPppoe(int $pppoeId, string $rentang, ?Carbon $kini = null, string $awalan = 'nms_pppoe', string $kolomId = 'pppoe_id'): array
    {
        $r = self::RENTANG[$rentang] ?? self::RENTANG['1h'];
        $kini = ($kini ?? now())->copy();
        $dari = $kini->copy()->subMinutes($r['menit']);
        if ($r['sumber'] === 'mentah') {
            $titik = DB::table($awalan . '_sampel')->where($kolomId, $pppoeId)->where('waktu', '>=', $dari)->orderBy('waktu')
                ->get()->map(fn ($b) => [Carbon::parse($b->waktu)->getTimestampMs(), self::angka($b->unduh_bps), self::angka($b->unggah_bps),
                    self::angka($b->ping_ms), self::angka($b->ping_loss), null, null])->all();
        } else {
            $titik = DB::table($awalan . '_rollup')->where('tingkat', 'jam')->where($kolomId, $pppoeId)->where('waktu', '>=', $dari->copy()->startOfHour())
                ->orderBy('waktu')->get()->map(fn ($b) => [Carbon::parse($b->waktu)->getTimestampMs(), self::angka($b->unduh_avg), self::angka($b->unggah_avg),
                    self::angka($b->ping_ms), self::angka($b->ping_loss), self::angka($b->unduh_max), self::angka($b->unggah_max)])->all();
        }

        return ['rentang' => $rentang, 'sumber' => $r['sumber'], 'titik' => array_values($titik)];
    }

    /** Grafik mitra dedicated: bentuk titik sama dengan seriPppoe. */
    public function seriMitra(int $mitraId, string $rentang, ?Carbon $kini = null): array
    {
        return $this->seriPppoe($mitraId, $rentang, $kini, 'nms_mitra', 'mitra_id');
    }

    private static function angka($v): ?float
    {
        return $v === null ? null : round((float) $v, 2);
    }
}

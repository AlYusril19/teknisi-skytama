<?php

namespace App\Nms;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rollup supaya tabel tidak membengkak:
 *  - sampel mentah (tiap 5 menit) → rata-rata & maksimum per jam (nms_rollup tingkat 'jam')
 *  - rollup jam → per hari (tingkat 'hari')
 *  - hapus mentah > simpan_mentah_jam, jam > simpan_jam_hari, hari > simpan_harian_hari.
 * Aman dijalankan berulang (upsert pada kunci unik).
 */
class Rangkuman
{
    public function jalankan(?Carbon $kini = null): array
    {
        $kini = ($kini ?? now())->copy();
        $jamSelesai = $kini->copy()->startOfHour();           // jam berjalan belum dirangkum
        $mulaiJam = $kini->copy()->subHours(max(2, (int) config('nms.simpan_mentah_jam', 48)))->startOfHour();
        $terakhirJam = DB::table('nms_rollup')->where('tingkat', 'jam')->max('waktu');
        if ($terakhirJam && Carbon::parse($terakhirJam)->gt($mulaiJam)) {
            $mulaiJam = Carbon::parse($terakhirJam)->startOfHour(); // jam terakhir dihitung ulang (sampel susulan)
        }
        $jam = $this->rangkumMentah($mulaiJam, $jamSelesai);

        $hariSelesai = $kini->copy()->startOfDay();
        $mulaiHari = $kini->copy()->subDays(max(2, (int) config('nms.simpan_jam_hari', 35)))->startOfDay();
        $terakhirHari = DB::table('nms_rollup')->where('tingkat', 'hari')->max('waktu');
        if ($terakhirHari && Carbon::parse($terakhirHari)->gt($mulaiHari)) {
            $mulaiHari = Carbon::parse($terakhirHari)->startOfDay();
        }
        $hari = $this->rangkumJam($mulaiHari, $hariSelesai);

        $hapus = [
            'mentah' => DB::table('nms_sampel')->where('waktu', '<', $kini->copy()->subHours((int) config('nms.simpan_mentah_jam', 48)))->delete(),
            'jam' => DB::table('nms_rollup')->where('tingkat', 'jam')->where('waktu', '<', $kini->copy()->subDays((int) config('nms.simpan_jam_hari', 35)))->delete(),
            'hari' => DB::table('nms_rollup')->where('tingkat', 'hari')->where('waktu', '<', $kini->copy()->subDays((int) config('nms.simpan_harian_hari', 400)))->delete(),
        ];

        $pppoe = \App\Nms\Models\Pppoe::tersedia() ? $this->rangkumPppoe($kini) : null;
        // mitra dedicated: struktur tabel sama dengan PPPoE, lama simpan ikut nms.pppoe
        $mitra = \App\Nms\Models\Mitra::tersedia() ? $this->rangkumPppoe($kini, 'nms_mitra', 'mitra_id') : null;

        return ['jam' => $jam, 'hari' => $hari, 'hapus' => $hapus, 'pppoe' => $pppoe, 'mitra' => $mitra];
    }

    /**
     * Rollup sampel pelanggan (PPPoE Tahap 2/3, juga mitra dedicated): per jam (bps rata-rata & puncak, byte, ping) lalu per hari;
     * hapus data lama. Tabel {$awalan}_sampel & {$awalan}_rollup, kolom id = $kolomId.
     */
    private function rangkumPppoe(Carbon $kini, string $awalan = 'nms_pppoe', string $kolomId = 'pppoe_id'): array
    {
        $sampel = $awalan . '_sampel';
        $rollup = $awalan . '_rollup';
        $c = config('nms.pppoe');
        $mulai = $kini->copy()->subHours(max(2, (int) $c['simpan_mentah_jam']))->startOfHour();
        $terakhir = DB::table($rollup)->where('tingkat', 'jam')->max('waktu');
        if ($terakhir && Carbon::parse($terakhir)->gt($mulai)) {
            $mulai = Carbon::parse($terakhir)->startOfHour();
        }
        $jam = 0;
        if ($mulai->lt($kini->copy()->startOfHour())) {
            $baris = DB::table($sampel)->where('waktu', '>=', $mulai)->where('waktu', '<', $kini->copy()->startOfHour())
                ->selectRaw("{$kolomId} as kid, DATE_FORMAT(waktu, '%Y-%m-%d %H:00:00') as ember,
                    AVG(unduh_bps) as unduh_avg, MAX(unduh_bps) as unduh_max, AVG(unggah_bps) as unggah_avg, MAX(unggah_bps) as unggah_max,
                    COALESCE(SUM(byte_unduh), 0) as byte_unduh, COALESCE(SUM(byte_unggah), 0) as byte_unggah,
                    AVG(ping_ms) as ping_ms, AVG(ping_loss) as ping_loss, COUNT(unduh_bps) as jumlah, COUNT(ping_loss) as jumlah_ping")
                ->groupBy($kolomId, 'ember')->get();
            $jam = $this->simpanPppoe('jam', $baris, $rollup, $kolomId);
        }

        $mulaiHari = $kini->copy()->subDays(max(2, (int) $c['simpan_jam_hari']))->startOfDay();
        $terakhirHari = DB::table($rollup)->where('tingkat', 'hari')->max('waktu');
        if ($terakhirHari && Carbon::parse($terakhirHari)->gt($mulaiHari)) {
            $mulaiHari = Carbon::parse($terakhirHari)->startOfDay();
        }
        $hari = 0;
        if ($mulaiHari->lt($kini->copy()->startOfDay())) {
            $baris = DB::table($rollup)->where('tingkat', 'jam')->where('waktu', '>=', $mulaiHari)->where('waktu', '<', $kini->copy()->startOfDay())
                ->selectRaw("{$kolomId} as kid, DATE_FORMAT(waktu, '%Y-%m-%d 00:00:00') as ember,
                    SUM(unduh_avg * jumlah) / NULLIF(SUM(CASE WHEN unduh_avg IS NULL THEN 0 ELSE jumlah END), 0) as unduh_avg, MAX(unduh_max) as unduh_max,
                    SUM(unggah_avg * jumlah) / NULLIF(SUM(CASE WHEN unggah_avg IS NULL THEN 0 ELSE jumlah END), 0) as unggah_avg, MAX(unggah_max) as unggah_max,
                    SUM(byte_unduh) as byte_unduh, SUM(byte_unggah) as byte_unggah,
                    SUM(ping_ms * jumlah_ping) / NULLIF(SUM(CASE WHEN ping_ms IS NULL THEN 0 ELSE jumlah_ping END), 0) as ping_ms,
                    SUM(ping_loss * jumlah_ping) / NULLIF(SUM(jumlah_ping), 0) as ping_loss,
                    SUM(jumlah) as jumlah, SUM(jumlah_ping) as jumlah_ping")
                ->groupBy($kolomId, 'ember')->get();
            $hari = $this->simpanPppoe('hari', $baris, $rollup, $kolomId);
        }

        return ['jam' => $jam, 'hari' => $hari, 'hapus' => [
            'mentah' => DB::table($sampel)->where('waktu', '<', $kini->copy()->subHours((int) $c['simpan_mentah_jam']))->delete(),
            'jam' => DB::table($rollup)->where('tingkat', 'jam')->where('waktu', '<', $kini->copy()->subDays((int) $c['simpan_jam_hari']))->delete(),
            'hari' => DB::table($rollup)->where('tingkat', 'hari')->where('waktu', '<', $kini->copy()->subDays((int) $c['simpan_harian_hari']))->delete(),
        ]];
    }

    private function simpanPppoe(string $tingkat, $baris, string $rollup = 'nms_pppoe_rollup', string $kolomId = 'pppoe_id'): int
    {
        $kolom = ['unduh_avg', 'unduh_max', 'unggah_avg', 'unggah_max', 'byte_unduh', 'byte_unggah', 'ping_ms', 'ping_loss', 'jumlah', 'jumlah_ping'];
        $data = $baris->map(fn ($b) => ['tingkat' => $tingkat, $kolomId => $b->kid, 'waktu' => $b->ember]
            + collect($kolom)->mapWithKeys(fn ($k) => [$k => in_array($k, ['byte_unduh', 'byte_unggah', 'jumlah', 'jumlah_ping'], true) ? (int) $b->$k : $b->$k])->all())->all();
        foreach (array_chunk($data, 500) as $potong) {
            DB::table($rollup)->upsert($potong, ['tingkat', $kolomId, 'waktu'], $kolom);
        }

        return count($data);
    }

    private function rangkumMentah(Carbon $dari, Carbon $sampai): int
    {
        if ($dari->gte($sampai)) {
            return 0;
        }
        $baris = DB::table('nms_sampel')
            ->where('waktu', '>=', $dari)->where('waktu', '<', $sampai)
            ->selectRaw("sensor, perangkat_id, COALESCE(interface_id, 0) as interface_id, DATE_FORMAT(waktu, '%Y-%m-%d %H:00:00') as ember,
                AVG(nilai1) as avg1, MAX(nilai1) as max1, AVG(nilai2) as avg2, MAX(nilai2) as max2, COUNT(*) as jumlah")
            ->groupBy('sensor', 'perangkat_id', DB::raw('COALESCE(interface_id, 0)'), 'ember')
            ->get();

        return $this->simpan('jam', $baris);
    }

    private function rangkumJam(Carbon $dari, Carbon $sampai): int
    {
        if ($dari->gte($sampai)) {
            return 0;
        }
        $baris = DB::table('nms_rollup')->where('tingkat', 'jam')
            ->where('waktu', '>=', $dari)->where('waktu', '<', $sampai)
            ->selectRaw("sensor, perangkat_id, interface_id, DATE_FORMAT(waktu, '%Y-%m-%d 00:00:00') as ember,
                SUM(avg1 * jumlah) / NULLIF(SUM(CASE WHEN avg1 IS NULL THEN 0 ELSE jumlah END), 0) as avg1, MAX(max1) as max1,
                SUM(avg2 * jumlah) / NULLIF(SUM(CASE WHEN avg2 IS NULL THEN 0 ELSE jumlah END), 0) as avg2, MAX(max2) as max2,
                SUM(jumlah) as jumlah")
            ->groupBy('sensor', 'perangkat_id', 'interface_id', 'ember')
            ->get();

        return $this->simpan('hari', $baris);
    }

    private function simpan(string $tingkat, $baris): int
    {
        $data = $baris->map(fn ($b) => [
            'tingkat' => $tingkat, 'sensor' => $b->sensor, 'perangkat_id' => $b->perangkat_id, 'interface_id' => (int) $b->interface_id,
            'waktu' => $b->ember, 'avg1' => $b->avg1, 'max1' => $b->max1, 'avg2' => $b->avg2, 'max2' => $b->max2, 'jumlah' => (int) $b->jumlah,
        ])->all();
        foreach (array_chunk($data, 500) as $potong) {
            DB::table('nms_rollup')->upsert($potong, ['tingkat', 'sensor', 'perangkat_id', 'interface_id', 'waktu'], ['avg1', 'max1', 'avg2', 'max2', 'jumlah']);
        }

        return count($data);
    }
}

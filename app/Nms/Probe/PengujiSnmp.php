<?php

namespace App\Nms\Probe;

use App\Nms\Models\Perangkat;

/** Driver SNMP (hanya baca). Produksi: SnmpExt (ekstensi php-snmp). Tes: driver palsu. */
interface PengujiSnmp
{
    /**
     * @return array{
     *   sistem: array{nama: ?string, deskripsi: ?string, uptime_detik: ?int},
     *   cpu_persen: ?float, mem_persen: ?float,
     *   interfaces: array<int, array{nama: string, alias: ?string, kecepatan_mbps: ?int, oper_status: ?int, in: ?string, out: ?string}>,
     *   ip?: list<array{if_index: int, ip: string, mask: string}>  (IPv4 per interface; hanya saat nms.mitra.aktif)
     * }
     *
     * @throws \RuntimeException bila perangkat tidak menjawab / SNMP tidak tersedia
     */
    public function baca(Perangkat $perangkat): array;

    /**
     * Counter satu interface (grafik live per pelanggan PPPoE). nama dipakai memastikan ifIndex masih milik sesi yang sama.
     *
     * @return array{nama: ?string, in: ?string, out: ?string}
     *
     * @throws \RuntimeException
     */
    public function counter(Perangkat $perangkat, int $ifIndex): array;

    /**
     * Counter beberapa interface sekaligus dalam satu sesi SNMP (mode live peta). Hanya GET, tanpa walk.
     *
     * @param  int[]  $ifIndex
     * @return array<int, array{nama: ?string, in: ?string, out: ?string}> per ifIndex
     *
     * @throws \RuntimeException
     */
    public function counterBanyak(Perangkat $perangkat, array $ifIndex): array;
}

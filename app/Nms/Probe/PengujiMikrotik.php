<?php

namespace App\Nms\Probe;

use App\Nms\Models\Perangkat;

/** Uji internet lewat router MikroTik (Tahap 1b). Diganti palsu di tes. */
interface PengujiMikrotik
{
    /**
     * Satu koneksi API ke router, lalu /ping ke target untuk tiap jalur ISP.
     *
     * @param  array<int|string, array{lewat: ?string, nilai: ?string, target?: string}>  $jalur  kunci bebas => jalur;
     *         target per entri menimpa $target (ping antar-link), lewat null = tanpa paksa jalur
     * @return array<int|string, array{ok: bool, latensi_ms: ?float, loss_persen: float, error: ?string}>
     *
     * @throws \RuntimeException bila router tidak bisa dihubungi / login ditolak
     */
    public function ping(Perangkat $router, array $jalur, string $target, int $jumlah): array;

    /**
     * Uji login API: nama identitas router (/system/identity/print).
     *
     * @throws \RuntimeException
     */
    public function identitas(Perangkat $router): string;

    /**
     * Daftar interface VLAN router (/interface/vlan/print, hanya baca).
     *
     * @return array<int, array{nama: string, vlan_id: ?int, induk: ?string}>
     *
     * @throws \RuntimeException
     */
    public function vlan(Perangkat $router): array;
}

<?php

namespace App\Nms\Probe;

/** Driver ping. Produksi: PingSistem (binary ping Linux). Tes: driver palsu. */
interface PengujiPing
{
    /**
     * @param  array<int|string, string>  $ip  kunci bebas => alamat IP
     * @param  int|null  $jumlah  paket per target (null = config nms.ping.jumlah)
     * @param  int|null  $paralel  proses bersamaan (null = config nms.ping.paralel)
     * @return array<int|string, array{ok: bool, latensi_ms: float|null, loss_persen: float, error: string|null}>
     */
    public function ping(array $ip, ?int $jumlah = null, ?int $paralel = null): array;
}

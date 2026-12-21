<?php

namespace App\Nms;

use App\Nms\Models\InterfaceNms;
use App\Nms\Models\Perangkat;
use App\Nms\Models\Tautan;
use Illuminate\Support\Collection;

/**
 * Menentukan status akhir tiap perangkat & link dari hasil probe, lalu mencatat kejadian.
 *
 * Aturan (docs/RANCANGAN-NMS.md §4):
 *  - Router: ping berhasil = up (peringatan bila latensi/loss di atas ambang). Ping gagal = down, KECUALI semua
 *    tetangganya di peta juga tidak hidup → terdampak (tak terjangkau akibat perangkat lain). Di ring, satu link
 *    putus tidak membuat router mana pun terdampak karena masih ada jalur lain.
 *  - Link: down bila salah satu ujung down/terdampak atau interface-nya (SNMP) down.
 *    Link putus sementara semua router masih hidup = "ring terbuka" (redundansi hilang).
 *  - ISP: ping gateway + status interface WAN di router induk. Router induk mati = terdampak.
 *    ISP utama tidak membawa trafik sementara backup membawa = failover.
 *  - Internet putus = semua IP acuan gagal di-ping.
 */
class Analisis
{
    /**
     * @param  Collection<int, Perangkat>  $perangkat
     * @return array{ring_terbuka: bool, tautan_putus: int, internet: ?bool, kejadian: array{buka: int, tutup: int}}
     */
    public function jalankan(Collection $perangkat, Putaran $putaran): array
    {
        $byId = $perangkat->keyBy('id');
        $ids = $byId->keys()->all();
        $ambangLatensi = (float) config('nms.ambang_latensi_ms', 100);
        $ambangLoss = (float) config('nms.ambang_loss_persen', 20);
        $ambangTrafik = (float) config('nms.ambang_trafik_isp_kbps', 64) * 1000;

        $interfaces = InterfaceNms::whereIn('perangkat_id', $ids)->get()->keyBy(fn ($i) => $i->perangkat_id . '|' . $i->nama);
        $operIf = function (?int $perangkatId, ?string $nama) use ($interfaces, $putaran): ?int {
            if (! $perangkatId || ! $nama) {
                return null;
            }
            $if = $interfaces->get($perangkatId . '|' . $nama);
            // status port basi (SNMP router itu gagal/dilewati putaran ini, atau port sudah tidak ada) = tidak dipakai,
            // supaya link/ISP tidak tertahan "down" dari data lama
            if ($if?->terlihat_at && $if->terlihat_at->lt($putaran->waktu)) {
                return null;
            }

            return $if?->oper_status !== null ? (int) $if->oper_status : null;
        };

        // 1. status mentah: true hidup, false mati, null belum ada data
        $mentah = [];
        foreach ($byId as $id => $p) {
            if ($p->jenis === 'server') {
                $mentah[$id] = true;
            } elseif ($p->jenis === 'isp') {
                $ping = filled($p->ip) ? ($putaran->pingOk[$id] ?? null) : null;
                $wan = $operIf($p->induk_id, $p->if_wan);
                $mentah[$id] = ($ping === false || $wan === 2) ? false : (($ping === true || $wan === 1) ? true : null);
                if ($mentah[$id] === true && ($putaran->internetIsp[$id] ?? null) === false) {
                    $mentah[$id] = false; // Tahap 1b: gateway menjawab tapi internet lewat ISP ini gagal
                }
            } else {
                $mentah[$id] = $putaran->pingOk[$id] ?? null;
            }
        }
        $kualitas = function (Perangkat $p) use ($ambangLatensi, $ambangLoss): string {
            return (($p->latensi_ms !== null && $p->latensi_ms > $ambangLatensi) || ((float) $p->loss_persen >= $ambangLoss && (float) $p->loss_persen < 100))
                ? 'peringatan' : 'up';
        };

        // 2. simpul (server & router) memakai peta link
        $simpulIds = $byId->filter(fn ($p) => $p->adalahSimpul())->keys()->all();
        $tautan = Tautan::whereIn('a_perangkat_id', $simpulIds)->whereIn('b_perangkat_id', $simpulIds)->get();
        $tetangga = [];
        foreach ($tautan as $t) {
            $tetangga[$t->a_perangkat_id][] = $t->b_perangkat_id;
            $tetangga[$t->b_perangkat_id][] = $t->a_perangkat_id;
        }
        $status = [];
        foreach ($simpulIds as $id) {
            $m = $mentah[$id];
            if ($m === true) {
                $status[$id] = $byId[$id]->jenis === 'server' ? 'up' : $kualitas($byId[$id]);
            } elseif ($m === false) {
                $adaHidup = collect($tetangga[$id] ?? [])->contains(fn ($n) => ($mentah[$n] ?? null) === true);
                $status[$id] = (! empty($tetangga[$id]) && ! $adaHidup) ? 'terdampak' : 'down';
            } else {
                $status[$id] = 'unknown';
            }
        }

        // 3. ISP & acuan
        foreach ($byId as $id => $p) {
            if ($p->jenis === 'isp') {
                $indukStatus = $p->induk_id ? ($status[$p->induk_id] ?? null) : null;
                // kabel ISP masuk lewat perangkat lain (mis. CRS): perangkat itu mati = ISP ikut tak terjangkau
                $lewatStatus = $p->lewat_id ? ($status[$p->lewat_id] ?? null) : null;
                if (in_array($indukStatus, ['down', 'terdampak'], true) || in_array($lewatStatus, ['down', 'terdampak'], true)) {
                    $status[$id] = 'terdampak';
                } else {
                    $status[$id] = match ($mentah[$id]) { true => $kualitas($p), false => 'down', default => 'unknown' };
                }
            } elseif ($p->jenis === 'acuan') {
                $status[$id] = match ($mentah[$id]) { true => $kualitas($p), false => 'down', default => 'unknown' };
            }
        }

        $aktif = [];
        $tambah = function (string $jenis, ?int $perangkatId, ?int $tautanId, ?string $ket) use (&$aktif) {
            $aktif[PencatatKejadian::kunci($jenis, $perangkatId, $tautanId)] = ['jenis' => $jenis, 'perangkat_id' => $perangkatId, 'tautan_id' => $tautanId, 'keterangan' => $ket];
        };

        // 4. kejadian perangkat + simpan status
        foreach ($byId as $id => $p) {
            $s = $status[$id] ?? 'unknown';
            if ($s === 'terdampak') {
                $akar = $p->jenis === 'isp'
                    ? array_values(array_filter([$p->induk_id, $p->lewat_id], fn ($a) => $a && in_array($status[$a] ?? null, ['down', 'terdampak'], true)))
                    : $this->akar($id, $tetangga, $status);
                $nama = collect($akar)->map(fn ($a) => $byId[$a]->nama ?? null)->filter()->implode(', ');
                $tambah('terdampak', $id, null, 'Tak terjangkau' . ($nama ? ", akibat {$nama} down" : ''));
            } elseif ($s === 'down' && $p->jenis !== 'acuan') {
                $tambah($p->jenis === 'isp' ? 'isp_down' : 'down', $id, null, $p->jenis === 'isp'
                    ? $this->ketIsp($p, $byId) . (($putaran->internetIsp[$id] ?? null) === false && ($putaran->pingOk[$id] ?? null) !== false ? ': gateway menjawab, uji internet gagal' : '')
                    : null);
            } elseif ($s === 'peringatan' && $p->jenis !== 'acuan') {
                $tambah('peringatan', $id, null, 'Latensi ' . ($p->latensi_ms ?? '-') . ' ms, loss ' . ((float) $p->loss_persen) . '%');
            }
            if ($p->status !== $s) {
                $p->status = $s;
                $p->status_sejak = $putaran->waktu;
            }
            $p->save();
        }

        // 5. link
        $putus = 0;
        foreach ($tautan as $t) {
            $sa = $status[$t->a_perangkat_id] ?? 'unknown';
            $sb = $status[$t->b_perangkat_id] ?? 'unknown';
            $ifMati = $operIf($t->a_perangkat_id, $t->a_if) === 2 || $operIf($t->b_perangkat_id, $t->b_if) === 2;
            $ujungMati = in_array($sa, ['down', 'terdampak'], true) || in_array($sb, ['down', 'terdampak'], true);
            $hidup = fn ($s) => in_array($s, ['up', 'peringatan'], true);
            // ping antar-link gagal padahal kedua ujung menjawab server (lewat jalur ring lain) = link ini putus
            $pingPutus = ($putaran->linkPing[$t->id] ?? null) === false && $hidup($sa) && $hidup($sb);
            $st = ($ujungMati || $ifMati || $pingPutus) ? 'down' : (($hidup($sa) && $hidup($sb)) ? 'up' : 'unknown');
            if ($st === 'down') {
                $putus++;
                $tambah('tautan_putus', null, $t->id, $t->nama() . (! $ujungMati ? ($ifMati ? ' (interface down)' : ($pingPutus ? ' (ping antar router gagal)' : '')) : ''));
            }
            if ($t->status !== $st) {
                $t->status = $st;
                $t->status_sejak = $putaran->waktu;
                $t->save();
            }
        }
        $routerBermasalah = collect($simpulIds)->contains(fn ($id) => in_array($status[$id], ['down', 'terdampak'], true));
        $ringTerbuka = $putus > 0 && ! $routerBermasalah;

        // 6. failover ISP per router
        foreach ($byId->filter(fn ($p) => $p->jenis === 'isp' && $p->induk_id)->groupBy('induk_id') as $indukId => $daftar) {
            if (! isset($byId[$indukId]) || in_array($status[$indukId] ?? null, ['down', 'terdampak'], true)) {
                continue;
            }
            $daftar = $daftar->sortBy('urutan')->values();
            $bawa = $daftar->filter(function ($isp) use ($interfaces, $ambangTrafik, $status) {
                $if = $interfaces->get($isp->induk_id . '|' . $isp->if_wan);
                $hidup = in_array($status[$isp->id] ?? null, ['up', 'peringatan'], true);

                return $hidup && $if && ((float) $if->in_bps + (float) $if->out_bps) > $ambangTrafik;
            });
            $utama = $daftar->first();
            $utamaMati = in_array($status[$utama->id] ?? null, ['down'], true);
            $utamaDiam = ! $bawa->contains('id', $utama->id) && $interfaces->has($utama->induk_id . '|' . $utama->if_wan);
            $backup = $bawa->first(fn ($isp) => $isp->id !== $utama->id);
            if ($daftar->count() > 1 && $backup && ($utamaMati || $utamaDiam)) {
                $tambah('failover', (int) $indukId, null, "Berjalan di {$backup->nama} (utama {$utama->nama} " . ($utamaMati ? 'down' : 'tidak membawa trafik') . ')');
            }
        }

        // 7. internet (acuan)
        $acuan = $byId->filter(fn ($p) => $p->jenis === 'acuan');
        $internet = null;
        if ($acuan->isNotEmpty()) {
            $hasil = $acuan->map(fn ($p) => $mentah[$p->id])->filter(fn ($v) => $v !== null);
            if ($hasil->isNotEmpty()) {
                $internet = $hasil->contains(true);
                if (! $internet) {
                    $tambah('internet_putus', null, null, 'Semua IP acuan internet gagal di-ping');
                }
            }
        }

        // 8. mitra dedicated (ProbeMitra): VLAN down / IP tidak membalas saat router hidup
        foreach ($putaran->mitraDown as $mitraId => $ket) {
            $aktif[PencatatKejadian::kunci('mitra_down', null, null, $mitraId)] = ['jenis' => 'mitra_down', 'perangkat_id' => null, 'tautan_id' => null,
                'mitra_id' => $mitraId, 'keterangan' => $ket];
        }

        $kejadian = PencatatKejadian::sinkron($aktif, $putaran->waktu, $ids, $tautan->pluck('id')->all(), $putaran->mitraDiperiksa);

        return ['ring_terbuka' => $ringTerbuka, 'tautan_putus' => $putus, 'internet' => $internet, 'kejadian' => $kejadian];
    }

    /** Router down terdekat yang bersebelahan dengan router hidup (sumber putusnya jalur). */
    private function akar(int $id, array $tetangga, array $status): array
    {
        $antre = [$id];
        $lihat = [$id => true];
        $akar = [];
        while ($antre) {
            $n = array_shift($antre);
            foreach ($tetangga[$n] ?? [] as $m) {
                if (isset($lihat[$m])) {
                    continue;
                }
                $lihat[$m] = true;
                if (($status[$m] ?? null) === 'down') {
                    $akar[] = $m;
                } elseif (($status[$m] ?? null) === 'terdampak') {
                    $antre[] = $m;
                }
            }
        }

        return $akar;
    }

    private function ketIsp(Perangkat $isp, Collection $byId): string
    {
        $induk = $byId[$isp->induk_id] ?? null;

        return trim(($isp->peran_isp === 'backup' ? 'ISP backup' : 'ISP utama') . ($induk ? " di {$induk->nama}" : ''));
    }
}

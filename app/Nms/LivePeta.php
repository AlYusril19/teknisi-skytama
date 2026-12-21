<?php

namespace App\Nms;

use App\Nms\Models\InterfaceNms;
use App\Nms\Models\Perangkat;
use App\Nms\Models\Tautan;
use App\Nms\Probe\PengujiSnmp;
use Illuminate\Support\Facades\Cache;

/**
 * Mode live peta: baca counter interface link & WAN ISP lewat SNMP GET, hitung bps dari selisih pembacaan sebelumnya.
 *
 * Hasil dibagi semua penonton (cache singkat), dan hanya satu pembacaan berjalan dalam satu waktu (lock), jadi
 * banyak tab terbuka tidak menambah beban router. Tidak ada yang disimpan ke database.
 */
class LivePeta
{
    private const HASIL = 'nms:peta-live:hasil';

    private const COUNTER = 'nms:peta-live:counter';

    /** Umur minimum hasil sebelum router dibaca lagi (pilihan interval terpendek 5 detik). */
    private const SEGAR_DETIK = 4;

    public static function aktif(): bool
    {
        return Pengumpul::aktif() && (bool) config('nms.peta_live.aktif');
    }

    public function __construct(private PengujiSnmp $snmp) {}

    /** @return array{waktu: int, interface: array<int, array{in: ?float, out: ?float}>, gagal: string[], siap: bool} */
    public function ambil(): array
    {
        $lama = Cache::get(self::HASIL);
        if ($lama && self::detik() - $lama['_t'] < self::SEGAR_DETIK) {
            return $this->bersih($lama);
        }
        $kunci = Cache::lock('nms:peta-live:kunci', 20);
        if (! $kunci->get()) {
            // pembacaan lain sedang berjalan: kembalikan hasil terakhir (bila ada)
            return $lama ? $this->bersih($lama) : ['waktu' => (int) (self::detik() * 1000), 'interface' => [], 'gagal' => [], 'siap' => false];
        }
        try {
            $hasil = $this->baca();
            Cache::put(self::HASIL, $hasil, 120);

            return $this->bersih($hasil);
        } finally {
            $kunci->release();
        }
    }

    private function baca(): array
    {
        // interface yang tampil di peta: ujung link + WAN ISP
        $perangkat = Perangkat::where('aktif', true)->get();
        $pasang = collect();
        foreach (Tautan::all() as $t) {
            $pasang->push([$t->a_perangkat_id, $t->a_if], [$t->b_perangkat_id, $t->b_if], [$t->trafik_perangkat_id, $t->trafik_if]);
        }
        foreach ($perangkat->where('jenis', 'isp') as $isp) {
            $pasang->push([$isp->induk_id, $isp->if_wan]);
        }
        $pasang = $pasang->filter(fn ($p) => $p[0] && filled($p[1]));
        // + VLAN yang induknya interface link (rincian jalur VLAN di peta)
        $interfaces = $pasang->isEmpty() ? collect() : InterfaceNms::whereIn('perangkat_id', $pasang->pluck(0)->unique())->whereNotNull('if_index')->get()
            ->filter(fn ($i) => $pasang->contains(fn ($p) => $p[0] == $i->perangkat_id && ($p[1] === $i->nama || ($i->vlan_id !== null && $p[1] === $i->induk_if))));

        $kini = self::detik();
        $sebelum = Cache::get(self::COUNTER, []);
        $counter = [];
        $hasil = [];
        $gagal = [];
        $byId = $perangkat->keyBy('id');
        config(['nms.snmp.timeout_ms' => (int) config('nms.peta_live.timeout_ms', 800), 'nms.snmp.retry' => 0]);
        foreach ($interfaces->groupBy('perangkat_id') as $pid => $daftar) {
            $p = $byId->get($pid);
            // router yang sedang down / tak terjangkau / tanpa SNMP dilewati supaya tidak menunggu timeout
            if (! $p || ! $p->snmp_aktif || in_array($p->status, ['down', 'terdampak'], true)) {
                continue;
            }
            try {
                $c = $this->snmp->counterBanyak($p, $daftar->pluck('if_index')->all());
            } catch (\Throwable) {
                $gagal[] = $p->nama;

                continue;
            }
            foreach ($daftar as $i) {
                $baris = $c[$i->if_index] ?? null;
                // ifIndex bisa bergeser setelah router reboot / interface dibuat ulang: nama harus tetap sama
                if (! $baris || (string) $baris['nama'] !== $i->nama || $baris['in'] === null || $baris['out'] === null) {
                    continue;
                }
                $counter[$i->id] = [$kini, $baris['in'], $baris['out']];
                $s = $sebelum[$i->id] ?? null;
                $dt = $s ? $kini - $s[0] : 0;
                if ($s && $dt >= 1 && $dt <= 180) {
                    $hasil[$i->id] = ['in' => $this->bps($s[1], $baris['in'], $dt), 'out' => $this->bps($s[2], $baris['out'], $dt)];
                }
            }
        }
        Cache::put(self::COUNTER, $counter + array_filter($sebelum, fn ($s) => $kini - $s[0] < 180), 600);

        return ['_t' => $kini, 'waktu' => (int) floor($kini * 1000), 'interface' => $hasil, 'gagal' => $gagal, 'siap' => $hasil !== []];
    }

    private static function detik(): float
    {
        return (float) now()->format('U.u');
    }

    /** bps dari selisih counter 64-bit; counter turun (reboot / reset) = tidak dihitung. */
    private function bps(string $a, string $b, float $dt): ?float
    {
        $d = (float) $b - (float) $a;

        return $d < 0 ? null : round($d * 8 / $dt);
    }

    private function bersih(array $h): array
    {
        unset($h['_t']);

        return $h;
    }
}

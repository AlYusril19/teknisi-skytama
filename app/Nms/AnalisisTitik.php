<?php

namespace App\Nms;

use App\Nms\Models\Kejadian;
use App\Nms\Models\Perangkat;
use App\Nms\Models\Pppoe;
use App\Nms\Models\Titik;
use App\Nms\Models\TitikPelanggan;
use App\Nms\Probe\PengujiPing;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Peta pelanggan PPPoE (docs/RANCANGAN-NMS-PETA-PELANGGAN.md §4). Dijalankan Pengumpul setelah Analisis router:
 * status pelanggan per username, isi subtree tiap titik, titik "padam" (semua pelanggan dipantau offline),
 * akar gangguan (titik padam paling hulu yang bercabang), terdampak di bawahnya, ping OLT, kejadian {jenis}_down.
 */
class AnalisisTitik
{
    public function __construct(private PengujiPing $ping, private BillingNms $billing) {}

    public function jalankan(Putaran $putaran): array
    {
        if (! Titik::aktif()) {
            $this->tutupSemua($putaran);

            return [];
        }
        $titik = Titik::where('aktif', true)->get()->keyBy('id');
        if ($titik->isEmpty()) {
            $this->tutupSemua($putaran);

            return ['titik_down' => 0];
        }

        $this->perbaruiStateBilling($putaran);
        $statusPelanggan = $this->statusPelanggan($titik, $putaran);
        $this->pingOlt($titik, $putaran);

        // --- isi subtree per titik ---
        $anak = [];
        foreach ($titik as $t) {
            if ($t->induk_id && isset($titik[$t->induk_id]) && $t->induk_id !== $t->id) {
                $anak[$t->induk_id][] = $t->id;
            }
        }
        $langsung = [];
        foreach ($statusPelanggan as $p) {
            $langsung[$p['titik_id']][$p['status']] = ($langsung[$p['titik_id']][$p['status']] ?? 0) + 1;
        }
        $isi = [];
        $hitung = function (int $id, array $jejak) use (&$hitung, &$isi, $anak, $langsung) {
            if (isset($isi[$id])) {
                return $isi[$id];
            }
            $l = $langsung[$id] ?? [];
            $r = ['on' => $l['online'] ?? 0, 'off' => $l['offline'] ?? 0, 'tt' => $l['tak_tahu'] ?? 0,
                'langsung' => ($l['online'] ?? 0) + ($l['offline'] ?? 0), 'cabang' => 0];
            foreach ($anak[$id] ?? [] as $a) {
                if (isset($jejak[$a])) {
                    continue; // induk melingkar: diabaikan
                }
                $c = $hitung($a, $jejak + [$a => true]);
                $r['on'] += $c['on'];
                $r['off'] += $c['off'];
                $r['tt'] += $c['tt'];
                if ($c['on'] + $c['off'] > 0) {
                    $r['cabang']++;
                }
            }

            return $isi[$id] = $r;
        };
        foreach ($titik as $t) {
            $hitung($t->id, [$t->id => true]);
        }

        $min = max(1, (int) config('nms.titik.min_pelanggan', 2));
        $butuhPutaran = max(1, (int) config('nms.titik.putaran', 2));
        $padam = [];
        foreach ($titik as $t) {
            $r = $isi[$t->id];
            $pantau = $r['on'] + $r['off'];
            $t->padam_putaran = ($pantau >= $min && $r['off'] === $pantau) ? min(1000, $t->padam_putaran + 1) : 0;
            $padam[$t->id] = $t->padam_putaran >= $butuhPutaran;
        }

        // --- status & akar dari hulu ke hilir ---
        $status = [];
        $akarDari = [];
        $akar = [];
        $turun = function (int $id, ?int $akarAtas, array $jejak) use (&$turun, &$status, &$akarDari, &$akar, $titik, $anak, $isi, $padam) {
            $t = $titik[$id];
            $r = $isi[$id];
            $pantau = $r['on'] + $r['off'];
            $akarBawah = $akarAtas;
            if ($akarAtas !== null) {
                $status[$id] = 'terdampak';
                $akarDari[$id] = $akarAtas;
            } elseif ($t->jenis === 'olt' && filled($t->ip) && $t->ping_ok === false) {
                $status[$id] = 'down';
                $akar[$id] = 'ping';
                $akarBawah = $id;
            } elseif ($padam[$id] && ($r['langsung'] > 0 || $r['cabang'] >= 2)) {
                $status[$id] = 'down';
                $akar[$id] = 'padam';
                $akarBawah = $id;
            } elseif ($pantau === 0) {
                $status[$id] = $r['tt'] > 0 ? 'unknown' : 'kosong';
            } else {
                $status[$id] = $r['off'] > 0 ? 'sebagian' : 'up';
            }
            foreach ($anak[$id] ?? [] as $a) {
                if (! isset($jejak[$a])) {
                    $turun($a, $akarBawah, $jejak + [$a => true]);
                }
            }
        };
        foreach ($titik as $t) {
            if (! $t->induk_id || ! isset($titik[$t->induk_id]) || $t->induk_id === $t->id) {
                $turun($t->id, null, [$t->id => true]);
            }
        }

        foreach ($titik as $t) {
            $s = $status[$t->id] ?? 'unknown'; // titik dalam lingkaran induk tanpa akar
            $r = $isi[$t->id];
            if ($t->status !== $s) {
                $t->status = $s;
                $t->status_sejak = $putaran->waktu;
            }
            $t->jml_pantau = $r['on'] + $r['off'];
            $t->jml_offline = $r['off'];
            $t->jml_tak_tahu = $r['tt'];
            if ($t->isDirty()) {
                $t->save();
            }
        }

        // --- kejadian per akar ---
        $aktif = [];
        foreach ($akar as $id => $sebab) {
            $t = $titik[$id];
            $turunan = collect(array_keys($akarDari, $id, true))->map(fn ($x) => $titik[$x]);
            $odp = $turunan->where('jenis', 'odp');
            $r = $isi[$id];
            $ket = $sebab === 'ping'
                ? 'OLT tidak menjawab ping'
                : "{$r['off']}/" . ($r['on'] + $r['off']) . ' pelanggan offline';
            if ($sebab === 'ping' && $r['on'] + $r['off'] > 0) {
                $ket .= ' · ' . ($r['on'] + $r['off']) . ' pelanggan terdampak';
            }
            if ($odp->isNotEmpty()) {
                $ket .= ' · ' . $odp->count() . ' ODP terdampak (' . $odp->take(5)->pluck('nama')->implode(', ') . ($odp->count() > 5 ? ', …' : '') . ')';
            }
            $induk = $t->induk_id ? $titik->get($t->induk_id) : null;
            $lewat = implode(' → ', array_map(fn ($l) => $l->namaLengkap(), $t->rantaiLewat($titik)));
            $ket .= $induk ? ' · cek kabel dari ' . $induk->namaLengkap() . ' ke ' . $t->nama . ($lewat ? " (lewat box {$lewat})" : '') : ' · cek di titik ini';
            $aktif[$t->jenis . '_down:' . $id] = ['jenis' => $t->jenis . '_down', 'titik_id' => $id, 'keterangan' => mb_substr($ket, 0, 255)];
        }
        $kejadian = self::sinkron($aktif, $putaran);

        return ['titik_down' => count($akar), 'kejadian_titik' => $kejadian];
    }

    /** Buka/tutup kejadian titik. Hanya menyentuh kejadian ber-titik_id. */
    public static function sinkron(array $aktif, Putaran $putaran): array
    {
        if (! Schema::hasColumn('nms_kejadian', 'titik_id')) {
            return ['buka' => 0, 'tutup' => 0];
        }
        $buka = 0;
        $tutup = 0;
        $terbuka = Kejadian::terbuka()->whereNotNull('titik_id')->get()->keyBy(fn ($k) => $k->jenis . ':' . $k->titik_id);
        foreach ($aktif as $kunci => $k) {
            if ($ada = $terbuka->get($kunci)) {
                if ($ada->keterangan !== $k['keterangan']) {
                    $ada->update(['keterangan' => $k['keterangan']]);
                }
                continue;
            }
            Kejadian::create(['jenis' => $k['jenis'], 'titik_id' => $k['titik_id'], 'mulai' => $putaran->waktu, 'keterangan' => $k['keterangan']]);
            $buka++;
        }
        foreach ($terbuka as $kunci => $k) {
            if (! isset($aktif[$kunci])) {
                $k->update(['selesai' => $putaran->waktu]);
                $tutup++;
            }
        }

        return ['buka' => $buka, 'tutup' => $tutup];
    }

    /** Saklar dimatikan: kejadian titik yang masih terbuka ditutup supaya tidak menggantung. */
    private function tutupSemua(Putaran $putaran): void
    {
        try {
            if (Titik::tersedia() && Schema::hasColumn('nms_kejadian', 'titik_id')) {
                Kejadian::terbuka()->whereNotNull('titik_id')->update(['selesai' => $putaran->waktu]);
            }
        } catch (\Throwable) {
        }
    }

    /** Simpan state Billing terakhir per username (isolir = not_monitored). Billing gagal = state lama tetap dipakai. */
    private function perbaruiStateBilling(Putaran $putaran): void
    {
        try {
            $peta = $this->billing->petaPppoe();
        } catch (\Throwable $e) {
            $putaran->catat('Peta pelanggan: state Billing gagal dibaca, memakai state terakhir (' . $e->getMessage() . ').');

            return;
        }
        if (! $peta) {
            return;
        }
        $perState = [];
        foreach (TitikPelanggan::pluck('billing_state', 'username') as $u => $lama) {
            $baru = $peta[mb_strtolower($u)]['state'] ?? null;
            if ($baru !== null && $baru !== $lama) {
                $perState[$baru][] = $u;
            }
        }
        foreach ($perState as $state => $user) {
            TitikPelanggan::whereIn('username', $user)->update(['billing_state' => $state]);
        }
    }

    /** @return list<array{titik_id: int, status: string}> */
    private function statusPelanggan($titik, Putaran $putaran): array
    {
        $routerHidup = Perangkat::whereIn('status', ['up', 'peringatan'])->pluck('id')->flip();
        $sesi = [];
        foreach (Pppoe::get(['username', 'perangkat_id', 'online']) as $p) {
            $sesi[mb_strtolower($p->username)][] = $p;
        }
        $hasil = [];
        foreach (TitikPelanggan::whereIn('titik_id', $titik->keys())->get() as $tp) {
            $rows = $sesi[mb_strtolower($tp->username)] ?? [];
            $terbaca = fn ($p) => array_key_exists($p->perangkat_id, $putaran->dinamis) && isset($routerHidup[$p->perangkat_id]);
            if (in_array($tp->billing_state, TitikPelanggan::STATE_ABAIKAN, true) || ! $rows) {
                $s = 'abaikan';
            } elseif (collect($rows)->contains(fn ($p) => $p->online && $terbaca($p))) {
                $s = 'online';
            } elseif (collect($rows)->contains(fn ($p) => ! $terbaca($p))) {
                $s = 'tak_tahu';
            } else {
                $s = 'offline';
            }
            if ($tp->status !== $s) {
                $tp->update(['status' => $s, 'status_sejak' => $putaran->waktu]);
            }
            if ($s !== 'abaikan') {
                $hasil[] = ['titik_id' => (int) $tp->titik_id, 'status' => $s];
            }
        }

        return $hasil;
    }

    private function pingOlt($titik, Putaran $putaran): void
    {
        $olt = $titik->filter(fn ($t) => $t->jenis === 'olt' && filled($t->ip));
        if ($olt->isEmpty()) {
            return;
        }
        try {
            $hasil = $this->ping->ping($olt->pluck('ip', 'id')->all());
        } catch (\Throwable $e) {
            Log::info('NMS ping OLT gagal: ' . $e->getMessage());

            return;
        }
        foreach ($olt as $t) {
            if (! isset($hasil[$t->id])) {
                continue;
            }
            $t->ping_ok = (bool) $hasil[$t->id]['ok'];
            $t->ping_ms = $hasil[$t->id]['ok'] ? $hasil[$t->id]['latensi_ms'] : null;
            $t->ping_at = $putaran->waktu;
        }
    }
}

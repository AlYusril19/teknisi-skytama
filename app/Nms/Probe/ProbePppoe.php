<?php

namespace App\Nms\Probe;

use App\Nms\BillingNms;
use App\Nms\Models\Pppoe;
use App\Nms\Putaran;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tahap 2: bandwidth per pelanggan PPPoE. Memakai interface dinamis <pppoe-username> yang sudah dibaca ProbeSnmp
 * di putaran yang sama (tidak ada permintaan SNMP tambahan). Dicocokkan lewat username, bukan ifIndex
 * (ifIndex berganti tiap reconnect). Di sisi router: keluar = unduh pelanggan, masuk = unggah pelanggan.
 */
class ProbePppoe implements Probe
{
    public function __construct(private BillingNms $billing) {}

    public function kode(): string
    {
        return 'pppoe';
    }

    public static function aktif(): bool
    {
        return (bool) config('nms.pppoe.aktif') && Pppoe::tersedia();
    }

    public function jalankan(Collection $perangkat, Putaran $putaran): void
    {
        if (! self::aktif() || ! $putaran->dinamis) {
            return;
        }
        try {
            $peta = $this->billing->petaPppoe();
        } catch (\Throwable $e) {
            $peta = [];
            $putaran->catat('Data pelanggan Billing untuk PPPoE gagal: ' . $e->getMessage());
        }
        $intervalMaks = (int) config('nms.interval_menit', 5) * 60 * 3;

        foreach ($putaran->dinamis as $perangkatId => $interfaces) {
            $lama = Pppoe::where('perangkat_id', $perangkatId)->get()->keyBy(fn ($p) => mb_strtolower($p->username));
            $terlihat = [];
            $sampel = [];
            foreach ($interfaces as $idx => $if) {
                if (! preg_match('/^<pppoe-(.+)>$/', $if['nama'], $m)) {
                    continue;
                }
                $user = mb_substr($m[1], 0, 64);
                $kunci = mb_strtolower($user);
                $terlihat[$kunci] = true;
                $p = $lama->get($kunci) ?? new Pppoe(['perangkat_id' => $perangkatId, 'username' => $user]);

                [$unduh, $unggah, $bUnduh, $bUnggah] = [null, null, null, null];
                if ($p->exists && $p->counter_at && (int) $p->if_index === (int) $idx) {
                    $detik = $p->counter_at->diffInSeconds($putaran->waktu, false);
                    if ($detik > 0 && $detik <= $intervalMaks) {
                        $dOut = self::selisih($p->counter_out, $if['out']);
                        $dIn = self::selisih($p->counter_in, $if['in']);
                        $bUnduh = $dOut;
                        $bUnggah = $dIn;
                        $unduh = $dOut === null ? null : round($dOut * 8 / $detik, 1);
                        $unggah = $dIn === null ? null : round($dIn * 8 / $detik, 1);
                    }
                }
                $b = $peta[$kunci] ?? null;
                $p->fill([
                    'if_index' => (int) $idx, 'online' => true,
                    'counter_in' => $if['in'], 'counter_out' => $if['out'], 'counter_at' => $putaran->waktu,
                    'unduh_bps' => $unduh, 'unggah_bps' => $unggah, 'terlihat_at' => $putaran->waktu,
                ]);
                if ($b) {
                    $p->fill(['pelanggan_kode' => $b['kode'], 'pelanggan_nama' => $b['nama'] ? mb_substr($b['nama'], 0, 120) : null,
                        'paket' => $b['paket'] ? mb_substr($b['paket'], 0, 80) : null, 'ip' => $b['ip']]);
                }
                $p->save();
                if ($unduh !== null || $unggah !== null) {
                    $sampel[] = ['pppoe_id' => $p->id, 'waktu' => $putaran->waktu, 'unduh_bps' => $unduh, 'unggah_bps' => $unggah,
                        'byte_unduh' => $bUnduh, 'byte_unggah' => $bUnggah];
                }
            }
            // sesi yang tidak terlihat lagi di router ini = offline (status down resmi tetap dari Billing)
            $hilang = $lama->filter(fn ($p, $k) => $p->online && ! isset($terlihat[$k]))->pluck('id');
            if ($hilang->isNotEmpty()) {
                Pppoe::whereIn('id', $hilang)->update(['online' => false, 'unduh_bps' => null, 'unggah_bps' => null, 'kualitas' => null]);
            }
            foreach (array_chunk($sampel, 500) as $potong) {
                DB::table('nms_pppoe_sampel')->upsert($potong, ['pppoe_id', 'waktu'], ['unduh_bps', 'unggah_bps', 'byte_unduh', 'byte_unggah']);
            }
            Log::debug("NMS PPPoE router {$perangkatId}: " . count($terlihat) . ' sesi');
        }
    }

    /** Selisih counter 64-bit; turun (reset) = null. */
    private static function selisih($dulu, $kini): ?int
    {
        if ($dulu === null || $kini === null || $dulu === '' || $kini === '') {
            return null;
        }
        $d = (float) $kini - (float) $dulu;

        return $d < 0 ? null : (int) round($d);
    }
}

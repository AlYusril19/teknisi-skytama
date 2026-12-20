<?php

namespace App\Nms\Probe;

use App\Nms\Models\Pppoe;
use App\Nms\Putaran;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tahap 3: ping kualitas ke IP PPPoE pelanggan yang online (IP dari Billing). Paralel, dibatasi jumlah & waktu putaran.
 * Hasil = indikator kualitas (baik / buruk / tidak membalas), BUKAN status down: banyak modem memblokir ICMP.
 */
class ProbePingPelanggan implements Probe
{
    public function __construct(private PengujiPing $penguji) {}

    public function kode(): string
    {
        return 'ping_pelanggan';
    }

    public static function aktif(): bool
    {
        return (bool) config('nms.ping_pelanggan.aktif') && ProbePppoe::aktif();
    }

    public function jalankan(Collection $perangkat, Putaran $putaran): void
    {
        if (! self::aktif()) {
            return;
        }
        if ($putaran->waktuHabis()) {
            $putaran->catat('Ping pelanggan dilewati: batas waktu putaran habis.');

            return;
        }
        $c = config('nms.ping_pelanggan');
        $target = Pppoe::where('online', true)->whereNotNull('ip')->orderBy('id')->limit(max(1, (int) $c['maks']))->pluck('ip', 'id')->all();
        if (! $target) {
            return;
        }
        $hasil = $this->penguji->ping($target, (int) $c['jumlah'], (int) $c['paralel']);
        $sampel = [];
        foreach ($hasil as $id => $h) {
            $kualitas = ! $h['ok'] ? 'tak_balas'
                : (($h['latensi_ms'] > (float) $c['ambang_latensi_ms'] || $h['loss_persen'] >= (float) $c['ambang_loss_persen']) ? 'buruk' : 'baik');
            Pppoe::where('id', $id)->update([
                'ping_ms' => $h['ok'] ? $h['latensi_ms'] : null, 'ping_loss' => $h['loss_persen'], 'ping_at' => $putaran->waktu, 'kualitas' => $kualitas,
            ]);
            $sampel[] = ['pppoe_id' => $id, 'waktu' => $putaran->waktu, 'ping_ms' => $h['ok'] ? $h['latensi_ms'] : null, 'ping_loss' => $h['loss_persen']];
        }
        foreach (array_chunk($sampel, 500) as $potong) {
            DB::table('nms_pppoe_sampel')->upsert($potong, ['pppoe_id', 'waktu'], ['ping_ms', 'ping_loss']);
        }
    }
}

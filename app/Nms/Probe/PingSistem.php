<?php

namespace App\Nms\Probe;

use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;

/**
 * Ping ICMP lewat perintah sistem `ping`, paralel (Process::pool). Tidak butuh root: Debian memberi
 * cap_net_raw pada binary ping (paket iputils-ping). Argumen dikirim sebagai array (tanpa shell) dan
 * hanya alamat IP yang diterima, jadi tidak ada celah injeksi perintah. Pola sama dengan IpProbe di Billing.
 */
class PingSistem implements PengujiPing
{
    public function ping(array $ip, ?int $jumlah = null, ?int $paralel = null): array
    {
        $jumlah = max(1, $jumlah ?? (int) config('nms.ping.jumlah', 3));
        $timeout = max(1, (int) config('nms.ping.timeout', 1));
        $paralel = max(1, $paralel ?? (int) config('nms.ping.paralel', 20));
        $hasil = [];
        $sah = [];
        foreach ($ip as $k => $alamat) {
            if (filter_var($alamat, FILTER_VALIDATE_IP)) {
                $sah[$k] = $alamat;
            } else {
                $hasil[$k] = self::hasil(false, null, 100, 'Alamat IP tidak valid.');
            }
        }

        foreach (array_chunk($sah, $paralel, true) as $potong) {
            $pool = Process::pool(function (Pool $pool) use ($potong, $jumlah, $timeout) {
                foreach ($potong as $k => $alamat) {
                    $pool->as((string) $k)->timeout($jumlah * ($timeout + 1) + 5)->command(self::perintah($alamat, $jumlah, $timeout));
                }
            })->start()->wait();

            foreach ($potong as $k => $alamat) {
                $proses = $pool[(string) $k] ?? null;
                $hasil[$k] = $proses
                    ? self::baca($proses->output() . "\n" . $proses->errorOutput(), $jumlah)
                    : self::hasil(false, null, 100, 'Ping tidak berjalan.');
            }
        }

        return $hasil;
    }

    /** @return list<string> */
    public static function perintah(string $ip, int $jumlah, int $timeout): array
    {
        $v6 = str_contains($ip, ':');

        return PHP_OS_FAMILY === 'Windows'
            ? [self::biner(), $v6 ? '-6' : '-4', '-n', (string) $jumlah, '-w', (string) ($timeout * 1000), $ip]
            : [self::biner(), $v6 ? '-6' : '-4', '-n', '-c', (string) $jumlah, '-W', (string) $timeout, $ip];
    }

    /**
     * Path lengkap binary ping. Proses web (Apache/PHP-FPM) sering tidak mewarisi PATH yang sama dengan CLI,
     * sehingga "ping" saja tidak ditemukan dan semua perangkat terbaca down. Bisa ditimpa NMS_PING_BINARY.
     */
    public static function biner(): string
    {
        if ($atur = config('nms.ping.binary')) {
            return $atur;
        }
        $calon = PHP_OS_FAMILY === 'Windows'
            ? [(getenv('SystemRoot') ?: 'C:\\Windows') . '\\System32\\PING.EXE']
            : ['/usr/bin/ping', '/bin/ping', '/usr/sbin/ping', '/sbin/ping'];
        foreach ($calon as $p) {
            if (is_file($p)) {
                return $p;
            }
        }

        return 'ping';
    }

    /**
     * Baca keluaran ping Linux / Windows (Inggris / Indonesia). Balasan dihitung dari baris "time=… ms",
     * sehingga "Destination host unreachable" tidak dianggap balasan.
     */
    public static function baca(string $keluaran, int $jumlah): array
    {
        preg_match_all('/(?:time|waktu)\s*[=<]\s*([\d.,]+)\s*ms/i', $keluaran, $m);
        $waktu = array_map(fn ($t) => (float) str_replace(',', '.', $t), $m[1]);
        $balas = min($jumlah, count($waktu));
        if ($balas === 0) {
            $baris = collect(preg_split('/\R/', trim($keluaran)))->filter()->last();

            return self::hasil(false, null, 100, $baris ? mb_substr((string) $baris, 0, 190) : 'Tidak ada balasan.');
        }

        return self::hasil(true, round(array_sum($waktu) / count($waktu), 2), round(($jumlah - $balas) * 100 / $jumlah, 1), null);
    }

    private static function hasil(bool $ok, ?float $latensi, float $loss, ?string $error): array
    {
        return ['ok' => $ok, 'latensi_ms' => $latensi, 'loss_persen' => max(0, min(100, $loss)), 'error' => $error];
    }
}

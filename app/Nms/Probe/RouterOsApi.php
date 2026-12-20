<?php

namespace App\Nms\Probe;

use App\Nms\Models\Perangkat;
use RuntimeException;

/**
 * Klien API RouterOS minimal (port 8728 / 8729 TLS), hanya untuk perintah /ping. Login cara baru (RouterOS >= 6.43, termasuk v7).
 * Memakai user KHUSUS BACA (policy read,api,test); tidak ada perintah tulis di kelas ini.
 */
class RouterOsApi implements PengujiMikrotik
{
    public const LEWAT = ['routing_table' => 'routing-table', 'interface' => 'interface', 'src_address' => 'src-address'];

    /** @var resource|null */
    private $soket = null;

    public function identitas(Perangkat $router): string
    {
        $this->masuk($router);
        try {
            $balas = $this->perintah(['/system/identity/print']);

            return (string) (collect($balas)->firstWhere('!', 're')['name'] ?? '?');
        } finally {
            $this->tutup();
        }
    }

    public function vlan(Perangkat $router): array
    {
        $this->masuk($router);
        try {
            $balas = $this->perintah(['/interface/vlan/print', '=.proplist=name,vlan-id,interface']);

            return collect($balas)->where('!', 're')->filter(fn ($r) => filled($r['name'] ?? null))->map(fn ($r) => [
                'nama' => (string) $r['name'],
                'vlan_id' => isset($r['vlan-id']) && is_numeric($r['vlan-id']) ? (int) $r['vlan-id'] : null,
                'induk' => filled($r['interface'] ?? null) ? (string) $r['interface'] : null,
            ])->values()->all();
        } finally {
            $this->tutup();
        }
    }

    private function masuk(Perangkat $router): void
    {
        $c = config('nms.mikrotik');
        $user = \App\Nms\KredensialNms::ambil('mikrotik_user');
        if (! filled($user)) {
            throw new RuntimeException('User API MikroTik belum diisi (NMS → Kelola atau NMS_MIKROTIK_USER).');
        }
        $this->sambung($router->ip, (int) $c['port'], (bool) $c['tls'], max(2, (int) $c['timeout']));
        try {
            $this->perintah(['/login', '=name=' . $user, '=password=' . (string) \App\Nms\KredensialNms::ambil('mikrotik_password')]);
        } catch (\Throwable $e) {
            $this->tutup();
            throw $e;
        }
    }

    private function tutup(): void
    {
        if ($this->soket) {
            @fclose($this->soket);
            $this->soket = null;
        }
    }

    public function ping(Perangkat $router, array $jalur, string $target, int $jumlah): array
    {
        $this->masuk($router);
        try {
            $hasil = [];
            foreach ($jalur as $k => $j) {
                // per entri boleh punya target sendiri (ping antar-link) dan tanpa jalur (lewat = null)
                $alamat = (string) ($j['target'] ?? $target);
                $param = ($j['lewat'] ?? null) === null ? null : (self::LEWAT[$j['lewat']] ?? false);
                if ($param === false || ($param && ! preg_match('/^[^\x00-\x1f]{1,64}$/u', (string) $j['nilai'])) || (isset($j['target']) && ! filter_var($alamat, FILTER_VALIDATE_IP))) {
                    $hasil[$k] = self::hasil(false, null, 100, 'Jalur uji tidak sah.');
                    continue;
                }
                try {
                    $kata = ['/ping', '=address=' . $alamat, '=count=' . max(1, $jumlah), '=interval=0.5'];
                    if ($param) {
                        $kata[] = "={$param}=" . $j['nilai'];
                    }
                    $balas = $this->perintah($kata);
                    $hasil[$k] = self::baca($balas, $jumlah);
                } catch (RuntimeException $e) {
                    $hasil[$k] = self::hasil(false, null, 100, $e->getMessage());
                }
            }

            return $hasil;
        } finally {
            $this->tutup();
        }
    }

    /** Ringkas balasan /ping: baris !re terakhir berisi sent/received/packet-loss/avg-rtt; fallback hitung dari time=. */
    public static function baca(array $balas, int $jumlah): array
    {
        $terakhir = [];
        $waktu = [];
        foreach ($balas as $b) {
            if (($b['!'] ?? '') !== 're') {
                continue;
            }
            $terakhir = $b + $terakhir;
            if (isset($b['time'])) {
                $waktu[] = self::durasiMs($b['time']);
            }
        }
        $kirim = isset($terakhir['sent']) ? (int) $terakhir['sent'] : max(1, $jumlah);
        $terima = isset($terakhir['received']) ? (int) $terakhir['received'] : count(array_filter($waktu, fn ($w) => $w !== null));
        if ($kirim <= 0) {
            return self::hasil(false, null, 100, 'Ping tidak berjalan.');
        }
        $loss = round(max(0, $kirim - $terima) / $kirim * 100, 1);
        $rata = isset($terakhir['avg-rtt']) ? self::durasiMs($terakhir['avg-rtt'])
            : ($waktu ? round(array_sum(array_filter($waktu)) / max(1, count(array_filter($waktu))), 2) : null);

        return $terima > 0 ? self::hasil(true, $rata, $loss, null) : self::hasil(false, null, 100, 'Tidak ada balasan lewat jalur ini.');
    }

    /** "12ms345us" / "12ms" / "1s3ms" / "850us" → milidetik. */
    public static function durasiMs(?string $t): ?float
    {
        if ($t === null || ! preg_match_all('/(\d+(?:\.\d+)?)(ms|us|s)/', $t, $m, PREG_SET_ORDER)) {
            return null;
        }
        $ms = 0.0;
        foreach ($m as [, $n, $u]) {
            $ms += (float) $n * ['s' => 1000, 'ms' => 1, 'us' => 0.001][$u];
        }

        return round($ms, 2);
    }

    private static function hasil(bool $ok, ?float $ms, float $loss, ?string $error): array
    {
        return ['ok' => $ok, 'latensi_ms' => $ms, 'loss_persen' => $loss, 'error' => $error];
    }

    private function sambung(string $ip, int $port, bool $tls, int $timeout): void
    {
        $host = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[{$ip}]" : $ip;
        $konteks = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]]);
        $soket = @stream_socket_client(($tls ? 'tls' : 'tcp') . "://{$host}:{$port}", $no, $pesan, $timeout, STREAM_CLIENT_CONNECT, $konteks);
        if (! $soket) {
            throw new RuntimeException("API router tidak bisa dihubungi ({$ip}:{$port}): " . trim((string) $pesan));
        }
        stream_set_timeout($soket, $timeout + max(0, (int) config('nms.mikrotik.jumlah', 3)));
        $this->soket = $soket;
    }

    /** Kirim satu kalimat, baca sampai !done. !trap / !fatal = RuntimeException. */
    private function perintah(array $kata): array
    {
        $data = '';
        foreach ($kata as $k) {
            $data .= self::panjang(strlen($k)) . $k;
        }
        $data .= "\0";
        if (@fwrite($this->soket, $data) === false) {
            throw new RuntimeException('Koneksi API terputus.');
        }
        $balas = [];
        $galat = null;
        while (true) {
            $kalimat = $this->bacaKalimat();
            $jenis = ltrim($kalimat[0] ?? '', '!');
            $isi = ['!' => $jenis];
            foreach (array_slice($kalimat, 1) as $w) {
                if (preg_match('/^=([^=]+)=(.*)$/s', $w, $m)) {
                    $isi[$m[1]] = $m[2];
                }
            }
            if ($jenis === 'trap' || $jenis === 'fatal') {
                $galat ??= $isi['message'] ?? 'Perintah ditolak router.';
                if ($jenis === 'fatal') {
                    break;
                }
                continue;
            }
            $balas[] = $isi;
            if ($jenis === 'done') {
                break;
            }
        }
        if ($galat !== null) {
            throw new RuntimeException('Router menolak: ' . $galat);
        }

        return $balas;
    }

    private function bacaKalimat(): array
    {
        $kata = [];
        while (true) {
            $n = $this->bacaPanjang();
            if ($n === 0) {
                return $kata;
            }
            $w = '';
            while (strlen($w) < $n) {
                $potong = fread($this->soket, $n - strlen($w));
                if ($potong === false || $potong === '') {
                    $this->cekWaktu();
                    throw new RuntimeException('Koneksi API terputus.');
                }
                $w .= $potong;
            }
            $kata[] = $w;
        }
    }

    private function bacaPanjang(): int
    {
        $b = $this->bacaByte();
        if (($b & 0x80) === 0x00) {
            return $b;
        }
        if (($b & 0xC0) === 0x80) {
            return (($b & 0x3F) << 8) + $this->bacaByte();
        }
        if (($b & 0xE0) === 0xC0) {
            return (($b & 0x1F) << 16) + ($this->bacaByte() << 8) + $this->bacaByte();
        }
        if (($b & 0xF0) === 0xE0) {
            return (($b & 0x0F) << 24) + ($this->bacaByte() << 16) + ($this->bacaByte() << 8) + $this->bacaByte();
        }

        return ($this->bacaByte() << 24) + ($this->bacaByte() << 16) + ($this->bacaByte() << 8) + $this->bacaByte();
    }

    private function bacaByte(): int
    {
        $c = fread($this->soket, 1);
        if ($c === false || $c === '') {
            $this->cekWaktu();
            throw new RuntimeException('Koneksi API terputus.');
        }

        return ord($c);
    }

    private function cekWaktu(): void
    {
        if (stream_get_meta_data($this->soket)['timed_out'] ?? false) {
            throw new RuntimeException('Router tidak menjawab API (timeout).');
        }
    }

    public static function panjang(int $n): string
    {
        return match (true) {
            $n < 0x80 => chr($n),
            $n < 0x4000 => chr(($n >> 8) | 0x80) . chr($n & 0xFF),
            $n < 0x200000 => chr(($n >> 16) | 0xC0) . chr(($n >> 8) & 0xFF) . chr($n & 0xFF),
            $n < 0x10000000 => chr(($n >> 24) | 0xE0) . chr(($n >> 16) & 0xFF) . chr(($n >> 8) & 0xFF) . chr($n & 0xFF),
            default => chr(0xF0) . pack('N', $n),
        };
    }
}

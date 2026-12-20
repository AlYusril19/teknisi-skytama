<?php

namespace App\Nms\Probe;

use App\Nms\Models\Perangkat;
use RuntimeException;

/**
 * Baca SNMP memakai ekstensi php-snmp (Debian: apt install php-snmp). Hanya operasi GET / WALK.
 * OID standar yang didukung RouterOS v6 & v7:
 *  - SNMPv2-MIB  sysDescr, sysUpTime, sysName
 *  - IF-MIB      ifOperStatus, ifName, ifHCInOctets, ifHCOutOctets, ifHighSpeed, ifAlias (counter 64-bit)
 *  - HOST-RESOURCES-MIB  hrProcessorLoad (rata-rata semua core), hrStorage "main memory"
 */
class SnmpExt implements PengujiSnmp
{
    private const SYS_DESCR = '1.3.6.1.2.1.1.1.0';
    private const SYS_UPTIME = '1.3.6.1.2.1.1.3.0';
    private const SYS_NAME = '1.3.6.1.2.1.1.5.0';
    private const IF_OPER = '1.3.6.1.2.1.2.2.1.8';
    private const IF_NAME = '1.3.6.1.2.1.31.1.1.1.1';
    private const IF_HC_IN = '1.3.6.1.2.1.31.1.1.1.6';
    private const IF_HC_OUT = '1.3.6.1.2.1.31.1.1.1.10';
    private const IF_SPEED = '1.3.6.1.2.1.31.1.1.1.15';
    private const IF_ALIAS = '1.3.6.1.2.1.31.1.1.1.18';
    private const HR_CPU = '1.3.6.1.2.1.25.3.3.1.2';
    private const HR_STOR_DESCR = '1.3.6.1.2.1.25.2.3.1.3';
    private const HR_STOR_SIZE = '1.3.6.1.2.1.25.2.3.1.5';
    private const HR_STOR_USED = '1.3.6.1.2.1.25.2.3.1.6';
    private const IP_AD_IFINDEX = '1.3.6.1.2.1.4.20.1.2';   // IP-MIB ipAddrTable (IPv4), index = alamat IP
    private const IP_AD_MASK = '1.3.6.1.2.1.4.20.1.3';

    public function baca(Perangkat $perangkat): array
    {
        if (! class_exists(\SNMP::class)) {
            throw new RuntimeException('Ekstensi PHP snmp belum terpasang (apt install php-snmp).');
        }
        if (! filter_var($perangkat->ip, FILTER_VALIDATE_IP)) {
            throw new RuntimeException('IP perangkat tidak valid.');
        }

        $snmp = $this->sesi($perangkat);
        try {
            $sys = @$snmp->get([self::SYS_DESCR, self::SYS_UPTIME, self::SYS_NAME]);
            if ($sys === false) {
                throw new RuntimeException('Tidak ada jawaban SNMP: ' . $snmp->getError());
            }
            $sys = $this->ratakan($sys);

            $nama = $this->walk($snmp, self::IF_NAME);
            $oper = $this->walk($snmp, self::IF_OPER);
            $in = $this->walk($snmp, self::IF_HC_IN);
            $out = $this->walk($snmp, self::IF_HC_OUT);
            $speed = $this->walk($snmp, self::IF_SPEED);
            $alias = $this->walk($snmp, self::IF_ALIAS);

            $interfaces = [];
            foreach ($nama as $idx => $n) {
                $interfaces[(int) $idx] = [
                    'nama' => mb_substr((string) $n, 0, 64),
                    'alias' => isset($alias[$idx]) && $alias[$idx] !== '' ? mb_substr((string) $alias[$idx], 0, 128) : null,
                    'kecepatan_mbps' => isset($speed[$idx]) ? (int) $speed[$idx] : null,
                    'oper_status' => isset($oper[$idx]) ? (int) $oper[$idx] : null,
                    'in' => isset($in[$idx]) ? (string) $in[$idx] : null,
                    'out' => isset($out[$idx]) ? (string) $out[$idx] : null,
                ];
            }

            $cpu = $this->walk($snmp, self::HR_CPU);
            $mem = null;
            $descr = $this->walk($snmp, self::HR_STOR_DESCR);
            foreach ($descr as $idx => $d) {
                if (stripos((string) $d, 'main memory') !== false || stripos((string) $d, 'physical memory') !== false) {
                    $size = (float) ($this->getSatu($snmp, self::HR_STOR_SIZE . '.' . $idx) ?? 0);
                    $used = (float) ($this->getSatu($snmp, self::HR_STOR_USED . '.' . $idx) ?? 0);
                    $mem = $size > 0 ? round($used * 100 / $size, 1) : null;
                    break;
                }
            }

            // alamat IP per interface hanya dibaca bila fitur mitra aktif (cocokkan VLAN mitra lewat subnet)
            $ip = [];
            if (config('nms.mitra.aktif')) {
                $mask = $this->walk($snmp, self::IP_AD_MASK);
                foreach ($this->walk($snmp, self::IP_AD_IFINDEX) as $alamat => $idx) {
                    if (filter_var($alamat, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && filter_var($mask[$alamat] ?? '', FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                        $ip[] = ['if_index' => (int) $idx, 'ip' => $alamat, 'mask' => $mask[$alamat]];
                    }
                }
            }

            return [
                'ip' => $ip,
                'sistem' => [
                    'nama' => $sys[self::SYS_NAME] ?? null,
                    'deskripsi' => isset($sys[self::SYS_DESCR]) ? mb_substr((string) $sys[self::SYS_DESCR], 0, 190) : null,
                    'uptime_detik' => isset($sys[self::SYS_UPTIME]) ? intdiv((int) $sys[self::SYS_UPTIME], 100) : null,
                ],
                'cpu_persen' => $cpu ? round(array_sum(array_map('floatval', $cpu)) / count($cpu), 1) : null,
                'mem_persen' => $mem,
                'interfaces' => $interfaces,
            ];
        } finally {
            $snmp->close();
        }
    }

    public function counter(Perangkat $perangkat, int $ifIndex): array
    {
        if (! class_exists(\SNMP::class)) {
            throw new RuntimeException('Ekstensi PHP snmp belum terpasang (apt install php-snmp).');
        }
        $snmp = $this->sesi($perangkat);
        try {
            $h = @$snmp->get([self::IF_NAME . '.' . $ifIndex, self::IF_HC_IN . '.' . $ifIndex, self::IF_HC_OUT . '.' . $ifIndex]);
            if ($h === false) {
                throw new RuntimeException('Tidak ada jawaban SNMP: ' . $snmp->getError());
            }
            $h = $this->ratakan($h);

            return [
                'nama' => $h[self::IF_NAME . '.' . $ifIndex] ?? null,
                'in' => $h[self::IF_HC_IN . '.' . $ifIndex] ?? null,
                'out' => $h[self::IF_HC_OUT . '.' . $ifIndex] ?? null,
            ];
        } finally {
            $snmp->close();
        }
    }

    public function counterBanyak(Perangkat $perangkat, array $ifIndex): array
    {
        if (! class_exists(\SNMP::class)) {
            throw new RuntimeException('Ekstensi PHP snmp belum terpasang (apt install php-snmp).');
        }
        $snmp = $this->sesi($perangkat);
        try {
            $hasil = [];
            // 10 interface (30 OID) per permintaan supaya paket tetap kecil
            foreach (array_chunk(array_values(array_unique(array_map('intval', $ifIndex))), 10) as $potong) {
                $oid = [];
                foreach ($potong as $i) {
                    array_push($oid, self::IF_NAME . '.' . $i, self::IF_HC_IN . '.' . $i, self::IF_HC_OUT . '.' . $i);
                }
                $h = @$snmp->get($oid);
                if ($h === false) {
                    throw new RuntimeException('Tidak ada jawaban SNMP: ' . $snmp->getError());
                }
                $h = $this->ratakan($h);
                foreach ($potong as $i) {
                    $hasil[$i] = ['nama' => $h[self::IF_NAME . '.' . $i] ?? null, 'in' => $h[self::IF_HC_IN . '.' . $i] ?? null, 'out' => $h[self::IF_HC_OUT . '.' . $i] ?? null];
                }
            }

            return $hasil;
        } finally {
            $snmp->close();
        }
    }

    private function sesi(Perangkat $p): \SNMP
    {
        $c = config('nms.snmp');
        $versi = $p->snmp_versi ?: ($c['versi'] ?? '2c');
        $timeout = max(200, (int) ($c['timeout_ms'] ?? 1500)) * 1000;
        $retry = max(0, (int) ($c['retry'] ?? 1));

        if ($versi === '3') {
            $snmp = new \SNMP(\SNMP::VERSION_3, $p->ip, (string) $c['v3_user'], $timeout, $retry);
            $snmp->setSecurity(
                (string) ($c['v3_level'] ?: 'authPriv'),
                (string) ($c['v3_auth_proto'] ?: 'SHA'), (string) $c['v3_auth_pass'],
                (string) ($c['v3_priv_proto'] ?: 'AES'), (string) $c['v3_priv_pass'],
            );
        } else {
            $community = $p->snmp_community ?: (string) ($c['community'] ?? '');
            if ($community === '') {
                throw new RuntimeException('Community SNMP belum diisi (NMS_SNMP_COMMUNITY).');
            }
            $snmp = new \SNMP(\SNMP::VERSION_2c, $p->ip, $community, $timeout, $retry);
        }
        $snmp->valueretrieval = SNMP_VALUE_PLAIN;
        $snmp->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
        $snmp->quick_print = true;
        $snmp->exceptions_enabled = 0;

        return $snmp;
    }

    /** @return array<string, string> akhiran index => nilai */
    private function walk(\SNMP $snmp, string $oid): array
    {
        $hasil = @$snmp->walk($oid, false, 50);
        if (! is_array($hasil)) {
            return [];
        }
        $rata = [];
        foreach ($hasil as $k => $v) {
            $k = ltrim((string) $k, '.');
            $idx = str_starts_with($k, $oid . '.') ? substr($k, strlen($oid) + 1) : $k;
            $rata[$idx] = is_string($v) ? trim($v, " \"") : (string) $v;
        }

        return $rata;
    }

    private function getSatu(\SNMP $snmp, string $oid): ?string
    {
        $v = @$snmp->get($oid);

        return $v === false ? null : trim((string) $v, " \"");
    }

    private function ratakan(array $hasil): array
    {
        $rata = [];
        foreach ($hasil as $k => $v) {
            $rata[ltrim((string) $k, '.')] = trim((string) $v, " \"");
        }

        return $rata;
    }
}

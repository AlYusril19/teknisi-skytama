<?php

namespace App\Nms;

use Illuminate\Support\Carbon;

/** Konteks satu putaran pengumpulan: waktu sampel, batas waktu kerja, hasil sementara antar probe. */
class Putaran
{
    public Carbon $waktu;

    private float $mulai;

    /** @var array<int, bool> perangkat_id => ping berhasil */
    public array $pingOk = [];

    /** @var array<int, string> perangkat_id => pesan error SNMP */
    public array $snmpGagal = [];

    /** @var list<string> */
    public array $catatan = [];

    /**
     * Interface dinamis (<pppoe-user>, <l2tp-…>, dll.) hasil SNMP router putaran ini, untuk ProbePppoe.
     * Tidak disimpan ke nms_interface supaya tabel interface tidak berisi ratusan sesi pelanggan.
     *
     * @var array<int, array<int, array>> perangkat_id => [ifIndex => data interface]
     */
    public array $dinamis = [];

    /** Hasil uji internet per ISP lewat API MikroTik putaran ini (Tahap 1b). @var array<int, bool> */
    public array $internetIsp = [];

    /** Hasil ping antar router per link putaran ini. @var array<int, bool> tautan_id => berhasil */
    public array $linkPing = [];

    /** IPv4 per interface router putaran ini (untuk mitra). @var array<int, list<array{if_index: int, ip: string, mask: string}>> */
    public array $ipInterface = [];

    /** Byte terpakai interface sejak putaran lalu. @var array<int, array{0: ?int, 1: ?int}> interface_id => [masuk, keluar] */
    public array $byteInterface = [];

    /** Mitra yang statusnya ditentukan putaran ini. @var int[] */
    public array $mitraDiperiksa = [];

    /** Mitra down putaran ini. @var array<int, string> mitra_id => keterangan */
    public array $mitraDown = [];

    public function __construct(?Carbon $waktu = null, private ?int $batasDetik = null)
    {
        $this->waktu = ($waktu ?? now())->copy()->second(0);
        $this->mulai = microtime(true);
        $this->batasDetik ??= max(10, (int) config('nms.batas_detik', 150));
    }

    public function waktuHabis(): bool
    {
        return (microtime(true) - $this->mulai) >= $this->batasDetik;
    }

    public function lama(): float
    {
        return round(microtime(true) - $this->mulai, 2);
    }

    public function catat(string $pesan): void
    {
        $this->catatan[] = $pesan;
    }
}

<?php

namespace Tests\Feature;

use App\Models\Peran;
use App\Nms\Models\InterfaceNms;
use App\Nms\Models\Kejadian;
use App\Nms\Models\Perangkat;
use App\Nms\Models\Tautan;
use App\Nms\Pengumpul;
use App\Nms\Probe\PengujiPing;
use App\Nms\Probe\PengujiSnmp;
use App\Nms\Rangkuman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Modul NMS (docs/RANCANGAN-NMS.md): izin, pengumpulan sampel lewat probe palsu, analisis ring, rollup. */
class NmsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, bool|array> ip => true (balas) / false (tidak) / [latensi, loss] */
    public array $ping = [];

    /** @var array<string, array|\Throwable> ip => data SNMP */
    public array $snmp = [];

    public array $pingDipanggil = [];

    public array $mikrotik = [];

    public array $mikrotikDipanggil = [];

    public array $telegram = [];

    public ?array $counterLive = null;

    public array $counterBanyak = [];

    public array $vlan = [];

    public array $vlanDipanggil = [];

    public array $counterBanyakDipanggil = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        // saklar dipatok di tes, tidak ikut .env lokal
        config(['nms.aktif' => true, 'nms.pppoe.aktif' => false, 'nms.ping_pelanggan.aktif' => false,
            'nms.mikrotik.aktif' => false, 'nms.mikrotik.user' => null, 'nms.mikrotik.ping_link' => false, 'nms.telegram.bot_token' => null,
            'nms.mitra.aktif' => false, 'nms.peta_live.aktif' => false]);
        $this->app->instance(\App\Nms\Probe\PengujiMikrotik::class, new class($this) implements \App\Nms\Probe\PengujiMikrotik {
            public function __construct(private $uji) {}

            public function ping(Perangkat $router, array $jalur, string $target, int $jumlah): array
            {
                $this->uji->mikrotikDipanggil[] = [$router->ip, $jalur, $target];
                $r = $this->uji->mikrotik[$router->ip] ?? [];
                if ($r instanceof \Throwable) {
                    throw $r;
                }

                return collect($jalur)->map(function ($j) use ($r) {
                    $h = $r[isset($j['target']) ? 'ke:' . $j['target'] . '@' . ($j['nilai'] ?? '') : $j['nilai']] ?? false;

                    return $h === false ? ['ok' => false, 'latensi_ms' => null, 'loss_persen' => 100, 'error' => 'Tidak ada balasan lewat jalur ini.']
                        : ['ok' => true, 'latensi_ms' => $h[0], 'loss_persen' => $h[1], 'error' => null];
                })->all();
            }

            public function vlan(Perangkat $router): array
            {
                $this->uji->vlanDipanggil[] = $router->nama;

                return $this->uji->vlan[$router->ip] ?? [];
            }

            public function identitas(Perangkat $router): string
            {
                if (\App\Nms\KredensialNms::ambil('mikrotik_password') !== 'sandi-ro') {
                    throw new \RuntimeException('Router menolak: invalid user name or password (6)');
                }

                return 'SKYNET-' . $router->nama;
            }
        });
        $uji = $this;
        $this->app->instance(PengujiPing::class, new class($uji) implements PengujiPing {
            public function __construct(private $uji) {}

            public function ping(array $ip, ?int $jumlah = null, ?int $paralel = null): array
            {
                $this->uji->pingDipanggil[] = [count($ip), $jumlah, $paralel];
                $hasil = [];
                foreach ($ip as $k => $a) {
                    $h = $this->uji->ping[$a] ?? false;
                    $hasil[$k] = $h === false
                        ? ['ok' => false, 'latensi_ms' => null, 'loss_persen' => 100, 'error' => 'timeout']
                        : ['ok' => true, 'latensi_ms' => is_array($h) ? $h[0] : 2.5, 'loss_persen' => is_array($h) ? $h[1] : 0, 'error' => null];
                }

                return $hasil;
            }
        });
        $this->app->instance(PengujiSnmp::class, new class($uji) implements PengujiSnmp {
            public function __construct(private $uji) {}

            public function baca(Perangkat $perangkat): array
            {
                $d = $this->uji->snmp[$perangkat->ip] ?? new \RuntimeException('Tidak ada jawaban SNMP');
                if ($d instanceof \Throwable) {
                    throw $d;
                }

                return $d;
            }

            public function counter(Perangkat $perangkat, int $ifIndex): array
            {
                return $this->uji->counterLive ?? throw new \RuntimeException('tidak menjawab');
            }

            public function counterBanyak(Perangkat $perangkat, array $ifIndex): array
            {
                $this->uji->counterBanyakDipanggil[] = $perangkat->nama;
                $d = $this->uji->counterBanyak[$perangkat->ip] ?? new \RuntimeException('tidak menjawab');
                if ($d instanceof \Throwable) {
                    throw $d;
                }

                return array_intersect_key($d, array_flip($ifIndex));
            }
        });
    }

    private function snmpData(array $interfaces, float $cpu = 12): array
    {
        $if = [];
        $i = 1;
        foreach ($interfaces as $nama => [$in, $out, $oper]) {
            $if[$i++] = ['nama' => $nama, 'alias' => null, 'kecepatan_mbps' => 1000, 'oper_status' => $oper, 'in' => (string) $in, 'out' => (string) $out];
        }

        return ['sistem' => ['nama' => 'r', 'deskripsi' => 'RouterOS', 'uptime_detik' => 3600], 'cpu_persen' => $cpu, 'mem_persen' => 40.0, 'interfaces' => $if];
    }

    private function router(string $nama, string $ip, array $lain = []): Perangkat
    {
        return Perangkat::create($lain + ['nama' => $nama, 'jenis' => 'router_core', 'ip' => $ip, 'snmp_aktif' => false]);
    }

    private function link(Perangkat $a, Perangkat $b, array $lain = []): Tautan
    {
        return Tautan::create($lain + ['a_perangkat_id' => $a->id, 'b_perangkat_id' => $b->id, 'jenis' => 'ring']);
    }

    private function putaran(string $waktu = '2026-12-20 10:00:00'): array
    {
        return app(Pengumpul::class)->jalankan(Carbon::parse($waktu));
    }

    public function test_izin_halaman_dan_saklar(): void
    {
        Peran::create(['kode' => 'noc', 'nama' => 'NOC', 'portal' => 'admin', 'izin' => ['nms.lihat']]);

        $this->masuk(1, 'superadmin')->get(route('nms.index'))->assertOk()->assertSee('Ringkasan jaringan');
        $this->masuk(1, 'superadmin')->get(route('nms.kelola'))->assertOk()->assertSee('Kelola perangkat');
        $this->masuk(2, 'noc')->get(route('nms.index'))->assertOk();
        $this->masuk(2, 'noc')->get(route('nms.peta'))->assertOk()->assertSee('Peta jaringan');
        $this->masuk(2, 'noc')->get(route('nms.kelola'))->assertRedirect();
        $tolak = $this->masuk(2, 'noc')->post(route('nms.perangkat.simpan'), ['nama' => 'X', 'jenis' => 'acuan', 'ip' => '1.1.1.1']);
        $this->assertContains($tolak->status(), [302, 403]);
        $this->assertSame(0, Perangkat::count());
        $this->masuk(3, 'operator')->get(route('nms.index'))->assertRedirect();

        config(['nms.aktif' => false]);
        $this->masuk(1, 'superadmin')->get(route('nms.index'))->assertOk()->assertSee('Modul belum aktif');
        $this->masuk(1, 'superadmin')->get(route('nms.peta.data'))->assertNotFound();
        $this->assertSame(['aktif' => false], $this->putaran());
        $this->artisan('nms:kumpulkan')->expectsOutputToContain('tidak aktif')->assertSuccessful();
    }

    public function test_menu_sidebar_hanya_saat_aktif_dan_berizin(): void
    {
        config(['nms.aktif' => false]);
        $this->masuk(1, 'superadmin')->get(route('status-server.index'))->assertDontSee('Monitoring Jaringan (NMS)');
        config(['nms.aktif' => true]);
        $this->masuk(1, 'superadmin')->get(route('status-server.index'))->assertSee('Monitoring Jaringan (NMS)');
    }

    public function test_scheduler_menyimpan_sampel_ping_snmp_dan_menghitung_bps(): void
    {
        $r = $this->router('Core-1', '10.0.0.1', ['snmp_aktif' => true]);
        $this->ping['10.0.0.1'] = [3.2, 0];
        $this->snmp['10.0.0.1'] = $this->snmpData(['ether1' => [1000, 5000, 1]]);
        $this->putaran('2026-12-20 10:00:00');

        $this->snmp['10.0.0.1'] = $this->snmpData(['ether1' => [1000 + 37_500_000, 5000 + 3_750_000, 1]], 55);
        $h = $this->putaran('2026-12-20 10:05:00');

        $this->assertTrue($h['aktif']);
        $if = InterfaceNms::where('perangkat_id', $r->id)->where('nama', 'ether1')->first();
        $this->assertEqualsWithDelta(1_000_000, $if->in_bps, 0.5);   // 37,5 MB * 8 / 300 detik = 1 Mbps
        $this->assertEqualsWithDelta(100_000, $if->out_bps, 0.5);
        $this->assertSame(2, DB::table('nms_sampel')->where('sensor', 'ping')->count());
        $this->assertSame(2, DB::table('nms_sampel')->where('sensor', 'sistem')->count());
        $this->assertSame(1, DB::table('nms_sampel')->where('sensor', 'if')->count()); // putaran pertama belum ada selisih
        $r->refresh();
        $this->assertSame('up', $r->status);
        $this->assertEquals(55, $r->cpu_persen);
        $this->assertTrue($r->snmp_ok);

        // counter turun (router reboot) = sampel dilewati, bukan lonjakan palsu
        $this->snmp['10.0.0.1'] = $this->snmpData(['ether1' => [10, 10, 1]]);
        $this->putaran('2026-12-20 10:10:00');
        $this->assertNull($if->fresh()->in_bps);
        $this->assertSame(1, DB::table('nms_sampel')->where('sensor', 'if')->count());

        $this->artisan('nms:kumpulkan')->assertSuccessful();

        // SNMP gagal: alasan tersimpan & tampil di Kelola, lalu hilang saat SNMP pulih
        $simpanSnmp = $this->snmp['10.0.0.1'];
        $this->snmp['10.0.0.1'] = new \RuntimeException('Tidak ada jawaban SNMP: Timeout');
        $this->putaran('2026-12-20 10:15:00');
        $this->assertFalse($r->fresh()->snmp_ok);
        $this->assertSame('Tidak ada jawaban SNMP: Timeout', $r->fresh()->info['snmp_error']);
        $this->masuk(1, 'superadmin')->get(route('nms.kelola'))->assertOk()->assertSee('Tidak ada jawaban SNMP: Timeout');
        $this->snmp['10.0.0.1'] = $simpanSnmp;
        $this->putaran('2026-12-20 10:20:00');
        $this->assertArrayNotHasKey('snmp_error', $r->fresh()->info ?? []);
    }

    public function test_status_down_up_dan_riwayat(): void
    {
        $r = $this->router('Core-1', '10.0.0.1');
        $this->ping['10.0.0.1'] = true;
        $this->putaran('2026-12-20 10:00:00');
        $this->assertSame('up', $r->fresh()->status);
        $this->assertSame(0, Kejadian::count());

        $this->ping['10.0.0.1'] = false;
        $this->putaran('2026-12-20 10:05:00');
        $this->assertSame('down', $r->fresh()->status);
        $k = Kejadian::sole();
        $this->assertSame('down', $k->jenis);
        $this->assertNull($k->selesai);

        $this->putaran('2026-12-20 10:10:00'); // masih down: tidak membuat kejadian baru
        $this->assertSame(1, Kejadian::count());

        $this->ping['10.0.0.1'] = [250, 0]; // hidup tapi lambat
        $this->putaran('2026-12-20 10:15:00');
        $this->assertSame('peringatan', $r->fresh()->status);
        $this->assertSame('2026-12-20 10:15:00', $k->fresh()->selesai->format('Y-m-d H:i:s'));
        $this->assertSame(1, Kejadian::terbuka()->where('jenis', 'peringatan')->count());

        $this->masuk(1, 'superadmin')->get(route('nms.riwayat'))->assertOk()->assertSee('Core-1')->assertSee('Latensi / loss tinggi');
    }

    public function test_ring_akar_masalah_terdampak_dan_ring_terbuka(): void
    {
        $s = Perangkat::create(['nama' => 'Server NMS', 'jenis' => 'server']);
        $a = $this->router('A', '10.0.0.1', ['snmp_aktif' => true]);
        $b = $this->router('B', '10.0.0.2');
        $c = $this->router('C', '10.0.0.3');
        $d = Perangkat::create(['nama' => 'D', 'jenis' => 'router_distribusi', 'ip' => '10.0.0.4']);
        $this->link($s, $a, ['jenis' => 'uplink']);
        $ab = $this->link($a, $b, ['a_if' => 'sfp1']);
        $this->link($b, $c);
        $this->link($c, $a);
        $this->link($b, $d, ['jenis' => 'uplink']); // D hanya lewat B

        $this->ping = ['10.0.0.1' => true, '10.0.0.2' => true, '10.0.0.3' => true, '10.0.0.4' => true];
        $this->snmp['10.0.0.1'] = $this->snmpData(['sfp1' => [0, 0, 1]]);
        $h = $this->putaran('2026-12-20 10:00:00');
        $this->assertFalse($h['ring_terbuka']);
        $this->assertSame('up', $ab->fresh()->status);

        // link A-B putus (interface down) tapi semua router masih terjangkau lewat C → ring terbuka
        $this->snmp['10.0.0.1'] = $this->snmpData(['sfp1' => [0, 0, 2]]);
        $h = $this->putaran('2026-12-20 10:05:00');
        $this->assertTrue($h['ring_terbuka']);
        $this->assertSame('down', $ab->fresh()->status);
        $this->assertSame('up', $b->fresh()->status);
        $this->assertSame(1, Kejadian::terbuka()->where('jenis', 'tautan_putus')->count());

        // SNMP A gagal: status port lama (down) basi, tidak dipakai → link tidak tertahan down
        $this->snmp['10.0.0.1'] = new \RuntimeException('timeout');
        $this->putaran('2026-12-20 10:07:00');
        $this->assertSame('up', $ab->fresh()->status);
        $this->assertSame(0, Kejadian::terbuka()->where('jenis', 'tautan_putus')->count());

        // B mati: B = akar (down), D = terdampak akibat B, C tetap up lewat A
        $this->snmp['10.0.0.1'] = $this->snmpData(['sfp1' => [0, 0, 1]]);
        $this->ping['10.0.0.2'] = false;
        $this->ping['10.0.0.4'] = false;
        $h = $this->putaran('2026-12-20 10:10:00');
        $this->assertSame('down', $b->fresh()->status);
        $this->assertSame('terdampak', $d->fresh()->status);
        $this->assertSame('up', $c->fresh()->status);
        $this->assertFalse($h['ring_terbuka']);
        $this->assertStringContainsString('akibat B down', Kejadian::terbuka()->where('jenis', 'terdampak')->sole()->keterangan);
        $this->assertSame(0, Kejadian::terbuka()->where('jenis', 'down')->where('perangkat_id', $d->id)->count());

        $json = $this->masuk(1, 'superadmin')->getJson(route('nms.peta.data'))->assertOk()->json();
        $this->assertCount(5, $json['simpul']);
        $this->assertCount(5, $json['tautan']);
        $this->assertSame('terdampak', collect($json['simpul'])->firstWhere('id', $d->id)['status']);
    }

    public function test_isp_failover_terdampak_dan_internet_putus(): void
    {
        $r = $this->router('Core-1', '10.0.0.1', ['snmp_aktif' => true]);
        $isp1 = Perangkat::create(['nama' => 'ISP-A', 'jenis' => 'isp', 'ip' => '100.64.0.1', 'induk_id' => $r->id, 'peran_isp' => 'utama', 'urutan' => 1, 'if_wan' => 'ether1']);
        $isp2 = Perangkat::create(['nama' => 'ISP-B', 'jenis' => 'isp', 'ip' => '100.65.0.1', 'induk_id' => $r->id, 'peran_isp' => 'backup', 'urutan' => 2, 'if_wan' => 'ether2']);
        Perangkat::create(['nama' => 'Cloudflare', 'jenis' => 'acuan', 'ip' => '1.1.1.1']);
        Perangkat::create(['nama' => 'Google', 'jenis' => 'acuan', 'ip' => '8.8.8.8']);
        $this->ping = ['10.0.0.1' => true, '100.64.0.1' => true, '100.65.0.1' => true, '1.1.1.1' => true, '8.8.8.8' => true];

        $this->snmp['10.0.0.1'] = $this->snmpData(['ether1' => [0, 0, 1], 'ether2' => [0, 0, 1]]);
        $this->putaran('2026-12-20 10:00:00');
        // utama tidak membawa trafik, backup membawa ±10 Mbps → failover
        $this->snmp['10.0.0.1'] = $this->snmpData(['ether1' => [100, 100, 1], 'ether2' => [375_000_000, 37_500_000, 1]]);
        $h = $this->putaran('2026-12-20 10:05:00');
        $this->assertTrue($h['internet']);
        $f = Kejadian::terbuka()->where('jenis', 'failover')->sole();
        $this->assertSame($r->id, $f->perangkat_id);
        $this->assertStringContainsString('Berjalan di ISP-B', $f->keterangan);

        // ISP utama down (WAN interface down)
        $this->snmp['10.0.0.1'] = $this->snmpData(['ether1' => [100, 100, 2], 'ether2' => [750_000_000, 75_000_000, 1]]);
        $this->putaran('2026-12-20 10:10:00');
        $this->assertSame('down', $isp1->fresh()->status);
        $this->assertSame(1, Kejadian::terbuka()->where('jenis', 'isp_down')->count());

        // router mati → kedua ISP terdampak; semua acuan gagal → internet putus
        $this->ping = ['10.0.0.1' => false, '100.64.0.1' => false, '100.65.0.1' => false];
        $h = $this->putaran('2026-12-20 10:15:00');
        $this->assertSame('terdampak', $isp2->fresh()->status);
        $this->assertFalse($h['internet']);
        $this->assertSame(1, Kejadian::terbuka()->where('jenis', 'internet_putus')->count());
        $this->assertSame(0, Kejadian::terbuka()->where('jenis', 'failover')->count());

        $this->masuk(1, 'superadmin')->get(route('nms.index'))->assertOk()->assertSee('Internet putus')->assertSee('ISP-A');
        $this->masuk(1, 'superadmin')->get(route('nms.perangkat', $r->id))->assertOk()->assertSee('ISP / upstream')->assertSee('ether2');
    }

    public function test_dasbor_ringkasan_dinamis_dan_filter_langsung(): void
    {
        Carbon::setTestNow('2026-12-20 10:11:00');
        $r = $this->router('Core-1', '10.0.0.1', ['snmp_aktif' => true]);
        Perangkat::create(['nama' => 'ISP-A', 'jenis' => 'isp', 'ip' => '100.64.0.1', 'induk_id' => $r->id, 'peran_isp' => 'utama', 'urutan' => 1, 'if_wan' => 'ether1']);
        Perangkat::create(['nama' => 'Google', 'jenis' => 'acuan', 'ip' => '8.8.8.8']);
        $this->ping = ['10.0.0.1' => true, '100.64.0.1' => true, '8.8.8.8' => true];

        // belum ada putaran
        $this->masuk(1, 'superadmin')->get(route('nms.index'))->assertOk()->assertSee('Belum ada putaran')->assertSee('data-segar="20"', false);

        $this->snmp['10.0.0.1'] = $this->snmpData(['ether1' => [0, 0, 1]]);
        $this->putaran('2026-12-20 10:00:00');
        $this->snmp['10.0.0.1'] = $this->snmpData(['ether1' => [375_000_000, 37_500_000, 1]]); // 10 Mbps unduh
        $this->putaran('2026-12-20 10:05:00');
        $this->putaran('2026-12-20 10:10:00');

        $this->masuk(1, 'superadmin')->get(route('nms.index'))->assertOk()
            ->assertSee('Jaringan normal')->assertSee('Trafik internet 24 jam')->assertSee('10,0 Mbps')
            ->assertSee('data-hitung-mundur="' . Carbon::parse('2026-12-20 10:15:00')->toIso8601String() . '"', false)
            ->assertSee('Core-1')->assertSee('Router hidup')->assertSee('data-hasil="dasbor"', false)
            ->assertSee('Pantau')->assertSee('Ciutkan menu');

        // router mati: status gangguan + lencana menu
        $this->ping = ['10.0.0.1' => false, '100.64.0.1' => false, '8.8.8.8' => true];
        $this->putaran('2026-12-20 10:15:00');
        \Illuminate\Support\Facades\Cache::forget('nms:lencana');
        $this->assertSame(1, \App\Nms\Dasbor::lencana()['router_masalah']);
        $this->masuk(1, 'superadmin')->get(route('nms.index'))->assertOk()
            ->assertSee('Ada gangguan')->assertSee('1 router down')->assertSee('class="hitung merah"', false);

        // filter tanpa tombol Terapkan: form ditandai data-langsung, hasil diberi data-hasil
        $this->masuk(1, 'superadmin')->get(route('nms.riwayat'))->assertOk()
            ->assertSee('data-langsung', false)->assertSee('data-hasil="daftar"', false)->assertDontSee('Saring');
        Carbon::setTestNow();
    }

    public function test_rollup_jam_hari_dan_hapus_data_lama(): void
    {
        $r = $this->router('Core-1', '10.0.0.1');
        $isi = fn ($waktu, $lat, $loss) => DB::table('nms_sampel')->insert(['sensor' => 'ping', 'perangkat_id' => $r->id, 'waktu' => $waktu, 'nilai1' => $lat, 'nilai2' => $loss]);
        $isi('2026-12-19 08:00:00', 10, 0);
        $isi('2026-12-19 08:05:00', 30, 20);
        $isi('2026-12-19 09:00:00', 4, 0);
        $isi('2026-12-17 08:00:00', 99, 0); // lebih dari 48 jam: dihapus setelah dirangkum

        $h = app(Rangkuman::class)->jalankan(Carbon::parse('2026-12-20 10:30:00'));

        $jam = DB::table('nms_rollup')->where('tingkat', 'jam')->where('waktu', '2026-12-19 08:00:00')->first();
        $this->assertEquals(20, $jam->avg1);
        $this->assertEquals(30, $jam->max1);
        $this->assertEquals(20, $jam->max2);
        $this->assertSame(2, (int) $jam->jumlah);
        $hari = DB::table('nms_rollup')->where('tingkat', 'hari')->where('waktu', '2026-12-19 00:00:00')->first();
        $this->assertEqualsWithDelta((10 + 30 + 4) / 3, $hari->avg1, 0.01); // rata-rata berbobot jumlah sampel
        $this->assertSame(3, (int) $hari->jumlah);
        $this->assertSame(1, $h['hapus']['mentah']);
        $this->assertSame(0, DB::table('nms_sampel')->where('waktu', '<', '2026-12-18 00:00:00')->count());

        // dijalankan ulang: tidak dobel
        app(Rangkuman::class)->jalankan(Carbon::parse('2026-12-20 10:45:00'));
        $this->assertSame(1, DB::table('nms_rollup')->where('tingkat', 'jam')->where('waktu', '2026-12-19 08:00:00')->count());

        // grafik 1 minggu memakai rollup jam, 1 hari memakai mentah
        Carbon::setTestNow('2026-12-20 10:45:00');
        $g = $this->masuk(1, 'superadmin')->getJson(route('nms.grafik', ['sensor' => 'ping', 'perangkat' => $r->id, 'rentang' => '1m']))->assertOk()->json();
        $this->assertSame('jam', $g['sumber']);
        $this->assertCount(2, $g['titik']);
        $g = $this->masuk(1, 'superadmin')->getJson(route('nms.grafik', ['sensor' => 'ping', 'perangkat' => $r->id, 'rentang' => '1h']))->assertOk()->json();
        $this->assertSame('mentah', $g['sumber']);
        $this->assertCount(0, $g['titik']); // sampel mentah 19 Des 08:00-09:00 sudah lewat 24 jam
        $isi('2026-12-20 10:40:00', 5, 0);
        $g = $this->masuk(1, 'superadmin')->getJson(route('nms.grafik', ['sensor' => 'ping', 'perangkat' => $r->id, 'rentang' => '1j']))->assertOk()->json();
        $this->assertEquals([5, 0], [$g['titik'][0][1], $g['titik'][0][2]]);
        Carbon::setTestNow();

        $this->artisan('nms:rangkum')->assertSuccessful();
    }

    public function test_kelola_perangkat_link_dan_posisi(): void
    {
        $this->masuk(1, 'superadmin')->post(route('nms.perangkat.simpan'), [
            'nama' => 'Core-1', 'jenis' => 'router_core', 'ip' => '10.0.0.1', 'snmp_aktif' => 1, 'snmp_community' => 'rahasia-ro', 'aktif' => 1,
        ])->assertRedirect(route('nms.kelola'));
        $r = Perangkat::sole();
        $this->assertSame('rahasia-ro', $r->snmp_community);
        $this->assertNotSame('rahasia-ro', $r->getRawOriginal('snmp_community')); // terenkripsi di DB
        $this->masuk(1, 'superadmin')->post(route('nms.perangkat.simpan'), ['nama' => 'Tanpa IP', 'jenis' => 'router_core'])->assertSessionHasErrors('ip');
        $this->masuk(1, 'superadmin')->post(route('nms.perangkat.simpan'), ['nama' => 'ISP', 'jenis' => 'isp', 'ip' => '100.64.0.1'])->assertSessionHasErrors('induk_id');

        $this->masuk(1, 'superadmin')->post(route('nms.perangkat.simpan'), ['nama' => 'Core-2', 'jenis' => 'router_core', 'ip' => '10.0.0.2'])->assertRedirect();
        $r2 = Perangkat::where('nama', 'Core-2')->sole();
        $this->masuk(1, 'superadmin')->post(route('nms.tautan.simpan'), ['a_perangkat_id' => $r->id, 'b_perangkat_id' => $r2->id, 'jenis' => 'ring', 'kapasitas_mbps' => 1000])->assertRedirect();
        $this->assertSame(1, Tautan::count());
        $this->masuk(1, 'superadmin')->post(route('nms.tautan.simpan'), ['a_perangkat_id' => $r->id, 'b_perangkat_id' => $r->id, 'jenis' => 'ring'])->assertSessionHasErrors('b_perangkat_id');

        // ubah link lengkap: ganti interface, kapasitas, jenis, label; status & ping lama direset karena ujung berubah
        $t = Tautan::sole();
        $t->update(['status' => 'down', 'ping_ok' => false, 'ping_error' => 'timeout']);
        Kejadian::create(['jenis' => 'tautan_putus', 'tautan_id' => $t->id, 'mulai' => now()]);
        $this->masuk(1, 'superadmin')->get(route('nms.kelola'))->assertOk()->assertSee('ubah-link', false);
        $this->masuk(1, 'superadmin')->put(route('nms.tautan.ubah', $t->id), [
            'a_perangkat_id' => $r->id, 'a_if' => ' sfp1 ', 'b_perangkat_id' => $r2->id, 'b_if' => 'sfp2', 'kapasitas_mbps' => 10000,
            'jenis' => 'uplink', 'label' => 'FO utama', 'ping_ip' => '10.9.9.2', 'ping_aktif' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $t->refresh();
        $this->assertSame(['sfp1', 'sfp2', 10000, 'uplink', 'FO utama', '10.9.9.2', true], [$t->a_if, $t->b_if, $t->kapasitas_mbps, $t->jenis, $t->label, $t->ping_ip, (bool) $t->ping_aktif]);
        $this->assertSame(['unknown', null, null], [$t->status, $t->ping_ok, $t->ping_error]);
        $this->assertSame(0, Kejadian::terbuka()->where('tautan_id', $t->id)->count());
        $this->assertDatabaseHas('audit_log', ['aksi' => 'nms.tautan.ubah']);
        $this->masuk(1, 'superadmin')->put(route('nms.tautan.ubah', $t->id), ['a_perangkat_id' => $r->id, 'b_perangkat_id' => $r->id, 'jenis' => 'ring'])->assertSessionHasErrors('b_perangkat_id');
        // hanya ganti label: status tidak direset
        $t->update(['status' => 'up']);
        $this->masuk(1, 'superadmin')->put(route('nms.tautan.ubah', $t->id), [
            'a_perangkat_id' => $r->id, 'a_if' => 'sfp1', 'b_perangkat_id' => $r2->id, 'b_if' => 'sfp2', 'kapasitas_mbps' => 10000, 'jenis' => 'uplink', 'label' => 'FO', 'ping_ip' => '10.9.9.2', 'ping_aktif' => '1',
        ])->assertRedirect();
        $this->assertSame(['FO', 'up'], [$t->fresh()->label, $t->fresh()->status]);

        // ubah tanpa mengisi community: community lama tetap
        $this->masuk(1, 'superadmin')->put(route('nms.perangkat.ubah', $r->id), ['nama' => 'Core-1 Baru', 'jenis' => 'router_core', 'ip' => '10.0.0.1', 'snmp_aktif' => 1, 'aktif' => 1])->assertRedirect();
        $this->assertSame('rahasia-ro', $r->fresh()->snmp_community);
        $this->assertSame('Core-1 Baru', $r->fresh()->nama);
        $this->masuk(1, 'superadmin')->get(route('nms.kelola'))->assertOk()->assertDontSee('rahasia-ro');

        $this->masuk(1, 'superadmin')->postJson(route('nms.peta.posisi'), ['posisi' => [['id' => $r->id, 'x' => 120, 'y' => 80]]])->assertOk();
        $this->assertSame(120, $r->fresh()->peta_x);

        $this->masuk(1, 'superadmin')->delete(route('nms.perangkat.hapus', $r2->id))->assertRedirect();
        $this->assertSame(0, Tautan::count());
        $this->assertDatabaseHas('audit_log', ['aksi' => 'nms.perangkat.tambah']);
    }
    public function test_baca_keluaran_ping_linux_dan_windows(): void
    {
        $linux = "64 bytes from 10.0.0.1: icmp_seq=1 ttl=64 time=1.20 ms\n64 bytes from 10.0.0.1: icmp_seq=3 ttl=64 time=2.80 ms\n3 packets transmitted, 2 received";
        $h = \App\Nms\Probe\PingSistem::baca($linux, 3);
        $this->assertTrue($h['ok']);
        $this->assertEquals(2.0, $h['latensi_ms']);
        $this->assertEquals(33.3, $h['loss_persen']);
        // proses web sering tanpa PATH CLI: binary ping harus path lengkap (bisa ditimpa NMS_PING_BINARY)
        $this->assertTrue(is_file(\App\Nms\Probe\PingSistem::perintah('10.0.0.1', 1, 1)[0]));
        config(['nms.ping.binary' => '/opt/ping']);
        $this->assertSame('/opt/ping', \App\Nms\Probe\PingSistem::perintah('10.0.0.1', 1, 1)[0]);
        $h = \App\Nms\Probe\PingSistem::baca("Reply from 10.0.0.9: Destination host unreachable.\nRequest timed out.", 3);
        $this->assertFalse($h['ok']);
        $this->assertEquals(100, $h['loss_persen']);
    }
    private function routerPppoe(): Perangkat
    {
        config(['nms.pppoe.aktif' => true, 'nms.ping_pelanggan.aktif' => false, 'nms.billing.key' => 'kunci-nms-ro']);
        $this->palsukanApi(['network/monitoring/clients' => \Illuminate\Support\Facades\Http::response(['data' => [
            ['pppoe_username' => 'budi', 'package_name' => '20 Mbps', 'ppp_address' => '10.10.0.2', 'customer' => ['code' => 'SKY001', 'name' => 'Budi Santoso', 'alias' => null]],
            ['pppoe_username' => 'ani', 'package_name' => '10 Mbps', 'ppp_address' => '10.10.0.3', 'customer' => ['code' => 'SKY002', 'name' => 'Ani', 'alias' => null]],
        ], 'meta' => ['last_page' => 1]])]);

        return Perangkat::create(['nama' => 'Dist-A', 'jenis' => 'router_distribusi', 'ip' => '10.0.1.1', 'snmp_aktif' => true]);
    }

    private function snmpPppoe(array $sesi): array
    {
        $d = $this->snmpData(['ether1' => [0, 0, 1]]);
        $i = 100;
        foreach ($sesi as $user => [$in, $out, $idx]) {
            $d['interfaces'][$idx ?? $i++] = ['nama' => "<pppoe-{$user}>", 'alias' => null, 'kecepatan_mbps' => null, 'oper_status' => 1, 'in' => (string) $in, 'out' => (string) $out];
        }

        return $d;
    }

    public function test_pppoe_bandwidth_kuota_dan_nama_dari_billing_read_only(): void
    {
        $r = $this->routerPppoe();
        $this->ping['10.0.1.1'] = true;
        $this->snmp['10.0.1.1'] = $this->snmpPppoe(['budi' => [0, 0, 101], 'ani' => [0, 0, 102]]);
        $this->putaran('2026-12-20 10:00:00');
        // 5 menit: budi unduh 75 MB (2 Mbps) unggah 7,5 MB; ani reconnect (ifIndex baru) = sampel dilewati
        $this->snmp['10.0.1.1'] = $this->snmpPppoe(['budi' => [7_500_000, 75_000_000, 101], 'ani' => [10, 10, 150]]);
        $this->putaran('2026-12-20 10:05:00');

        $budi = \App\Nms\Models\Pppoe::where('username', 'budi')->sole();
        $this->assertTrue($budi->online);
        $this->assertEqualsWithDelta(2_000_000, $budi->unduh_bps, 1);
        $this->assertEqualsWithDelta(200_000, $budi->unggah_bps, 1);
        $this->assertSame('Budi Santoso', $budi->pelanggan_nama);
        $this->assertSame('10.10.0.2', $budi->ip);
        $this->assertNull(\App\Nms\Models\Pppoe::where('username', 'ani')->sole()->unduh_bps);
        $this->assertSame(0, \App\Nms\Models\InterfaceNms::where('nama', 'like', '<pppoe-%')->count()); // sesi tidak masuk tabel interface
        $sampel = DB::table('nms_pppoe_sampel')->where('pppoe_id', $budi->id)->sole();
        $this->assertSame(75_000_000, (int) $sampel->byte_unduh);
        // kredensial Billing NMS sendiri, bukan BILLING_API_KEY web teknisi
        $this->assertTrue(collect(\Illuminate\Support\Facades\Http::recorded())->contains(fn ($x) => str_contains($x[0]->url(), 'network/monitoring/clients') && $x[0]->header('X-API-Key') === ['kunci-nms-ro']));

        // budi putus: offline
        $this->snmp['10.0.1.1'] = $this->snmpPppoe(['ani' => [20, 20, 150]]);
        $this->putaran('2026-12-20 10:10:00');
        $this->assertFalse($budi->fresh()->online);

        Carbon::setTestNow('2026-12-20 10:12:00');
        $this->masuk(1, 'superadmin')->get(route('nms.pppoe', ['status' => 'semua']))->assertOk()->assertSee('Budi Santoso')->assertSee('SKY001')->assertSee('82,5 MB');
        $this->masuk(1, 'superadmin')->get(route('nms.pppoe.detail', $budi->id))->assertOk()->assertSee('Pemakaian harian')->assertSee('82,5 MB');
        $g = $this->masuk(1, 'superadmin')->getJson(route('nms.pppoe.grafik', [$budi->id, 'rentang' => '1h']))->assertOk()->json();
        $this->assertEquals(2_000_000, $g['titik'][0][1]);

        // rollup pppoe: jam & hari, kuota harian tetap
        app(Rangkuman::class)->jalankan(Carbon::parse('2026-12-21 01:00:00'));
        $hari = DB::table('nms_pppoe_rollup')->where('tingkat', 'hari')->where('pppoe_id', $budi->id)->sole();
        $this->assertSame(82_500_000, (int) $hari->byte_unduh + (int) $hari->byte_unggah);
        Carbon::setTestNow();
    }

    public function test_pppoe_saklar_mati_dan_live(): void
    {
        $r = $this->routerPppoe();
        config(['nms.pppoe.aktif' => false]);
        $this->ping['10.0.1.1'] = true;
        $this->snmp['10.0.1.1'] = $this->snmpPppoe(['budi' => [0, 0, 101]]);
        $this->putaran('2026-12-20 10:00:00');
        $this->assertSame(0, \App\Nms\Models\Pppoe::count());
        $this->masuk(1, 'superadmin')->get(route('nms.pppoe'))->assertOk()->assertSee('Belum aktif');

        config(['nms.pppoe.aktif' => true]);
        $this->putaran('2026-12-20 10:05:00');
        $budi = \App\Nms\Models\Pppoe::sole();
        $this->counterLive = ['nama' => '<pppoe-budi>', 'in' => '123', 'out' => '456'];
        $this->masuk(1, 'superadmin')->getJson(route('nms.pppoe.live', $budi->id))->assertOk()->assertJson(['unduh' => '456', 'unggah' => '123']);
        $this->masuk(1, 'superadmin')->getJson(route('nms.pppoe.live', $budi->id))->assertStatus(429); // dibatasi 1x / 2 detik
        \Illuminate\Support\Facades\Cache::flush();
        $this->counterLive = ['nama' => '<pppoe-orang-lain>', 'in' => '1', 'out' => '1'];
        $this->masuk(1, 'superadmin')->getJson(route('nms.pppoe.live', $budi->id))->assertStatus(409);
        $this->masuk(3, 'operator')->get(route('nms.pppoe'))->assertRedirect();
    }

    public function test_ping_kualitas_pelanggan(): void
    {
        $this->routerPppoe();
        $this->ping = ['10.0.1.1' => true, '10.10.0.2' => [12, 0], '10.10.0.3' => [140, 0]];
        $this->snmp['10.0.1.1'] = $this->snmpPppoe(['budi' => [0, 0, 101], 'ani' => [0, 0, 102]]);
        $this->putaran('2026-12-20 10:00:00');
        $this->assertNull(\App\Nms\Models\Pppoe::where('username', 'budi')->sole()->kualitas); // saklar ping pelanggan mati

        config(['nms.ping_pelanggan.aktif' => true, 'nms.ping_pelanggan.paralel' => 50]);
        $this->putaran('2026-12-20 10:05:00');
        $budi = \App\Nms\Models\Pppoe::where('username', 'budi')->sole();
        $this->assertSame('baik', $budi->kualitas);
        $this->assertEquals(12, $budi->ping_ms);
        $this->assertSame('buruk', \App\Nms\Models\Pppoe::where('username', 'ani')->sole()->kualitas);
        $this->assertSame([2, 3, 50], end($this->pingDipanggil));
        $this->assertEquals(12, DB::table('nms_pppoe_sampel')->where('pppoe_id', $budi->id)->where('waktu', '2026-12-20 10:05:00')->value('ping_ms'));

        $this->ping['10.10.0.2'] = false; // modem memblokir ICMP: bukan down, hanya "tidak membalas"
        $this->putaran('2026-12-20 10:10:00');
        $budi->refresh();
        $this->assertSame('tak_balas', $budi->kualitas);
        $this->assertTrue($budi->online);
        $this->assertSame(0, Kejadian::count());
        $this->masuk(1, 'superadmin')->get(route('nms.pppoe', ['status' => 'buruk']))->assertOk()->assertSee('Tidak membalas ping')->assertSee('Ani');
    }
    public function test_uji_internet_isp_lewat_api_mikrotik(): void
    {
        $r = $this->router('Core-1', '10.0.0.1');
        $a = Perangkat::create(['nama' => 'ISP-A', 'jenis' => 'isp', 'ip' => '100.64.0.1', 'induk_id' => $r->id, 'peran_isp' => 'utama', 'urutan' => 1,
            'uji_lewat' => 'routing_table', 'uji_nilai' => 'to-A']);
        $b = Perangkat::create(['nama' => 'ISP-B', 'jenis' => 'isp', 'ip' => '100.65.0.1', 'induk_id' => $r->id, 'peran_isp' => 'backup', 'urutan' => 2,
            'uji_lewat' => 'interface', 'uji_nilai' => 'ether2']);
        $this->ping = ['10.0.0.1' => true, '100.64.0.1' => true, '100.65.0.1' => true];
        $this->mikrotik['10.0.0.1'] = ['ether2' => [20.5, 0]]; // to-A gagal

        $this->putaran('2026-12-20 10:00:00'); // saklar mati: API tidak dipanggil
        $this->assertSame([], $this->mikrotikDipanggil);
        $this->assertSame('up', $a->fresh()->status);

        config(['nms.mikrotik.aktif' => true, 'nms.mikrotik.user' => 'nms-ro']);
        $this->putaran('2026-12-20 10:05:00');
        $this->assertSame(['10.0.0.1', [$a->id => ['lewat' => 'routing_table', 'nilai' => 'to-A'], $b->id => ['lewat' => 'interface', 'nilai' => 'ether2']], '8.8.8.8'], $this->mikrotikDipanggil[0]);
        $a->refresh();
        $this->assertFalse($a->internet_ok);
        $this->assertSame('down', $a->status); // gateway menjawab tapi internet gagal
        $this->assertStringContainsString('uji internet gagal', Kejadian::where('jenis', 'isp_down')->sole()->keterangan);
        $this->assertTrue($b->fresh()->internet_ok);
        $this->assertEquals(20.5, $b->fresh()->internet_ms);
        $this->assertSame('up', $b->fresh()->status);
        $this->assertSame(2, DB::table('nms_sampel')->where('sensor', 'inet')->count());
        $this->masuk(1, 'superadmin')->get(route('nms.perangkat', $r->id))->assertOk()->assertSee('routing-table=to-A')->assertSee('Gagal');
        Carbon::setTestNow('2026-12-20 12:00:00'); // grafik 1 hari dihitung dari "sekarang"
        $this->masuk(1, 'superadmin')->getJson(route('nms.grafik', ['sensor' => 'inet', 'perangkat' => $b->id, 'rentang' => '1h']))->assertOk()->assertJsonPath('titik.0.1', 20.5);
        Carbon::setTestNow();

        // router induk mati: tidak diuji; API ditolak: status ISP dari gateway saja + alasan tersimpan
        $this->mikrotik['10.0.0.1'] = new \RuntimeException('Router menolak: invalid user name or password (6)');
        $this->putaran('2026-12-20 10:10:00');
        $a->refresh();
        $this->assertNull($a->internet_ok);
        $this->assertStringContainsString('invalid user name', $a->internet_error);
        $this->assertSame('up', $a->status);
        $this->assertSame(0, Kejadian::where('jenis', 'isp_down')->whereNull('selesai')->count());
        $this->ping['10.0.0.1'] = false;
        $n = count($this->mikrotikDipanggil);
        $this->putaran('2026-12-20 10:15:00');
        $this->assertCount($n, $this->mikrotikDipanggil);

        // form Kelola: jalur uji disimpan, nilai berbahaya ditolak
        $this->masuk(1, 'superadmin')->put(route('nms.perangkat.ubah', $b->id), ['nama' => 'ISP-B', 'jenis' => 'isp', 'ip' => '100.65.0.1', 'induk_id' => $r->id,
            'peran_isp' => 'backup', 'urutan' => 2, 'uji_lewat' => 'src_address', 'uji_nilai' => '100.65.0.2'])->assertSessionHasNoErrors();
        $this->assertSame(['src_address', '100.65.0.2'], [$b->fresh()->uji_lewat, $b->fresh()->uji_nilai]);
        $this->masuk(1, 'superadmin')->put(route('nms.perangkat.ubah', $b->id), ['nama' => 'ISP-B', 'jenis' => 'isp', 'ip' => '100.65.0.1', 'induk_id' => $r->id,
            'uji_lewat' => 'interface', 'uji_nilai' => "ether1\n=x=1"])->assertSessionHasErrors('uji_nilai');
    }

    public function test_protokol_api_routeros(): void
    {
        $api = \App\Nms\Probe\RouterOsApi::class;
        $this->assertSame("\x7f", $api::panjang(0x7f));
        $this->assertSame("\x80\x80", $api::panjang(0x80));
        $this->assertSame("\xC0\x40\x00", $api::panjang(0x4000));
        $this->assertSame("\xE0\x20\x00\x00", $api::panjang(0x200000));
        $this->assertEquals(12.35, $api::durasiMs('12ms345us'));
        $this->assertEquals(1003, $api::durasiMs('1s3ms'));
        $this->assertEquals(0.85, $api::durasiMs('850us'));
        // RouterOS v7: tiap paket satu !re, ringkasan di !re terakhir
        $h = $api::baca([
            ['!' => 're', 'seq' => '0', 'host' => '8.8.8.8', 'time' => '20ms100us', 'sent' => '1', 'received' => '1', 'packet-loss' => '0'],
            ['!' => 're', 'seq' => '1', 'host' => '8.8.8.8', 'status' => 'timeout', 'sent' => '2', 'received' => '1', 'packet-loss' => '50'],
            ['!' => 're', 'seq' => '2', 'host' => '8.8.8.8', 'time' => '22ms', 'sent' => '3', 'received' => '2', 'packet-loss' => '33', 'avg-rtt' => '21ms50us'],
            ['!' => 'done'],
        ], 3);
        $this->assertTrue($h['ok']);
        $this->assertEquals(21.05, $h['latensi_ms']);
        $this->assertEquals(33.3, $h['loss_persen']);
        $h = $api::baca([['!' => 're', 'status' => 'timeout', 'sent' => '3', 'received' => '0'], ['!' => 'done']], 3);
        $this->assertFalse($h['ok']);
        $this->assertEquals(100, $h['loss_persen']);
    }

    public function test_notifikasi_telegram_nms(): void
    {
        $this->palsukanApi(['api.telegram.org' => function ($req) {
            $this->telegram[] = $req->data();

            return \Illuminate\Support\Facades\Http::response(['ok' => true]);
        }]);
        $r = $this->router('Core-1', '10.0.0.1');
        $this->ping['10.0.0.1'] = true;
        $admin = $this->masuk(1, 'superadmin');

        // bawaan nonaktif: halaman menampilkan saklar, tidak ada pesan
        $admin->get(route('nms.kelola'))->assertOk()->assertSee('Notifikasi Telegram')->assertSee('NMS_TELEGRAM_BOT_TOKEN');
        $this->ping['10.0.0.1'] = false;
        $this->putaran('2026-12-20 10:00:00');
        $this->putaran('2026-12-20 10:30:00');
        $this->assertSame([], $this->telegram);

        $admin->post(route('nms.notifikasi'), ['aktif' => 1, 'chat' => ''])->assertSessionHasErrors('chat');
        $admin->post(route('nms.notifikasi'), ['aktif' => 1, 'chat' => 'bukan chat'])->assertSessionHasErrors('chat');
        Carbon::setTestNow('2026-12-20 10:31:00');
        $admin->post(route('nms.notifikasi'), ['aktif' => 1, 'chat' => '-1001234567890, 55555', 'jenis' => ['down', 'isp_down'], 'pulih' => 1, 'tunda' => 5])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_log', ['aksi' => 'nms.notifikasi']);
        // token belum ada: tetap tidak terkirim
        $this->putaran('2026-12-20 10:35:00');
        $this->assertSame([], $this->telegram);

        config(['nms.telegram.bot_token' => '123:ABC']);
        // kejadian lama (sebelum diaktifkan) tidak dikirim; router pulih lalu down lagi
        $this->ping['10.0.0.1'] = true;
        $this->putaran('2026-12-20 10:40:00');
        $this->assertSame([], $this->telegram);
        $this->ping['10.0.0.1'] = false;
        $this->putaran('2026-12-20 10:45:00');
        $this->assertSame([], $this->telegram); // masih dalam masa tunda 5 menit
        $this->putaran('2026-12-20 10:50:00');
        $this->assertCount(2, $this->telegram); // dua chat tujuan, satu pesan
        $this->assertSame('-1001234567890', $this->telegram[0]['chat_id']);
        $this->assertStringContainsString('Gangguan', $this->telegram[0]['text']);
        $this->assertStringContainsString('Core-1', $this->telegram[0]['text']);
        $this->putaran('2026-12-20 10:55:00');
        $this->assertCount(2, $this->telegram); // tidak dikirim ulang
        $this->ping['10.0.0.1'] = true;
        $this->putaran('2026-12-20 11:00:00');
        $this->assertCount(4, $this->telegram);
        $this->assertStringContainsString('Pulih', $this->telegram[2]['text']);
        $this->assertStringContainsString('15 mnt', $this->telegram[2]['text']);

        // berkedip (pulih sebelum masa tunda) = tidak dikirim
        $this->ping['10.0.0.1'] = false;
        $this->putaran('2026-12-20 11:05:00');
        $this->ping['10.0.0.1'] = true;
        $this->putaran('2026-12-20 11:10:00');
        $this->putaran('2026-12-20 11:15:00');
        $this->assertCount(4, $this->telegram);

        // nonaktif lagi
        $admin->post(route('nms.notifikasi'), ['aktif' => 0, 'chat' => '55555'])->assertSessionHasNoErrors();
        $this->ping['10.0.0.1'] = false;
        $this->putaran('2026-12-20 11:20:00');
        $this->putaran('2026-12-20 11:30:00');
        $this->assertCount(4, $this->telegram);

        // pesan uji & izin
        $admin->post(route('nms.notifikasi.uji'))->assertSessionHas('success');
        $this->assertCount(5, $this->telegram);
        $this->assertStringContainsString('Pesan uji', $this->telegram[4]['text']);
        $this->assertContains($this->masuk(3, 'operator')->post(route('nms.notifikasi'), ['aktif' => 1, 'chat' => '1234'])->status(), [302, 403]);
        $this->assertFalse(\App\Nms\NotifikasiNms::pengaturan()['aktif']);
        Carbon::setTestNow();
    }
    public function test_status_server_memeriksa_kebutuhan_nms(): void
    {
        config(['nms.aktif' => false]);
        $this->masuk(1, 'superadmin')->get(route('status-server.index'))->assertOk()->assertDontSee('Monitoring jaringan (NMS)');

        config(['nms.aktif' => true]);
        \Illuminate\Support\Facades\Cache::forget(\App\Nms\Pengumpul::KUNCI_TERAKHIR);
        $this->masuk(1, 'superadmin')->get(route('status-server.index'))->assertOk()
            ->assertSee('Monitoring jaringan (NMS)')->assertSee('Binary ping')->assertSee('Ekstensi PHP snmp')->assertSee('belum pernah berjalan');

        $this->router('Core-1', '10.0.0.1', ['snmp_aktif' => true]);
        $this->ping['10.0.0.1'] = true;
        $this->snmp['10.0.0.1'] = new \RuntimeException('Timeout');
        $h = app(\App\Nms\Pengumpul::class)->jalankan(now());
        $this->assertSame('cli', $h['lingkungan']['sapi']);
        config(['nms.mikrotik.aktif' => true, 'nms.mikrotik.user' => null]);
        \App\Nms\NotifikasiNms::simpan(['aktif' => 1, 'chat' => '12345', 'jenis' => ['down'], 'pulih' => 1, 'tunda' => 5], 1);
        $this->masuk(1, 'superadmin')->get(route('status-server.index'))->assertOk()
            ->assertSee('Putaran pengumpulan')->assertSee('1 router gagal dibaca')
            ->assertSee('aktif tanpa user')->assertSee('aktif tanpa token bot')->assertSee('Ukuran data NMS');
        // rangkuman: awal = info menunggu; lewat perkiraan tanpa rollup = peringatan; ada rollup = OK
        $baris = fn () => collect(\App\Services\KondisiServer::periksa()['Monitoring jaringan (NMS)'])->firstWhere('nama', 'Rangkuman grafik (nms:rangkum)');
        DB::table('nms_sampel')->update(['waktu' => '2026-12-20 10:20:00']);
        Carbon::setTestNow('2026-12-20 10:50:00');
        $this->assertSame('info', $baris()['status']);
        $this->assertStringContainsString('11:07', $baris()['nilai']);
        Carbon::setTestNow('2026-12-20 12:00:00');
        $this->assertSame('peringatan', $baris()['status']);
        app(\App\Nms\Rangkuman::class)->jalankan(now());
        $this->assertSame('ok', $baris()['status']);
        Carbon::setTestNow();
    }
    public function test_kredensial_nms_diisi_dari_web_terenkripsi(): void
    {
        $r = $this->router('Core-1', '10.0.0.1');
        config(['nms.billing.key' => 'kunci-dari-env', 'services.billing.url' => 'https://billing.uji']);
        $this->palsukanApi([
            'network/monitoring/clients' => fn ($req) => $req->header('X-API-Key') === ['kunci-web-ro']
                ? \Illuminate\Support\Facades\Http::response(['data' => [], 'meta' => ['total' => 287, 'last_page' => 1]])
                : \Illuminate\Support\Facades\Http::response(['message' => 'Unauthorized'], 401),
            'getMe' => \Illuminate\Support\Facades\Http::response(['ok' => true, 'result' => ['username' => 'skytama_noc_bot']]),
        ]);
        $admin = $this->masuk(1, 'superadmin');
        $admin->get(route('nms.kelola'))->assertOk()->assertSee('Kredensial (khusus baca)')->assertSee('dari .env');
        $this->assertSame('kunci-dari-env', \App\Nms\KredensialNms::ambil('billing_key'));

        // format salah ditolak
        $admin->post(route('nms.kredensial'), ['telegram_token' => 'bukan-token'])->assertSessionHasErrors('telegram_token');
        $admin->post(route('nms.kredensial'), [])->assertSessionHas('error');

        $admin->post(route('nms.kredensial'), ['billing_key' => 'kunci-web-ro', 'telegram_token' => '123456789:AAHabcdefghijklmnopqrstuvwxyz012345',
            'mikrotik_user' => 'nms-ro', 'mikrotik_password' => 'sandi-ro'])->assertSessionHasNoErrors()->assertSessionHas('success');
        // terenkripsi di DB, web lebih dulu dari .env
        $mentah = DB::table('pengaturan')->where('kunci', 'nms_kred_billing_key')->value('nilai');
        $this->assertNotSame('kunci-web-ro', $mentah);
        $this->assertSame('kunci-web-ro', \App\Nms\KredensialNms::ambil('billing_key'));
        $this->assertSame('nms-ro', DB::table('pengaturan')->where('kunci', 'nms_kred_mikrotik_user')->value('nilai'));
        $this->assertSame('web', \App\Nms\KredensialNms::sumber('telegram_token'));
        // nilai rahasia tidak pernah tampil, audit tanpa nilai
        $admin->get(route('nms.kelola'))->assertOk()->assertSee('tersimpan di web')->assertSee('nms-ro')
            ->assertDontSee('kunci-web-ro')->assertDontSee('sandi-ro')->assertDontSee('AAHabcdefghij');
        $audit = DB::table('audit_log')->where('aksi', 'nms.kredensial')->get()->toJson();
        $this->assertStringNotContainsString('kunci-web-ro', $audit);
        $this->assertStringNotContainsString('sandi-ro', $audit);
        // kosong = nilai lama tetap
        $admin->post(route('nms.kredensial'), ['billing_key' => '', 'mikrotik_user' => 'nms-ro2'])->assertSessionHasNoErrors();
        $this->assertSame('kunci-web-ro', \App\Nms\KredensialNms::ambil('billing_key'));

        // uji koneksi
        $admin->post(route('nms.kredensial.uji'), ['jenis' => 'billing'])->assertSessionHas('success', fn ($p) => str_contains($p, '287'));
        $admin->post(route('nms.kredensial.uji'), ['jenis' => 'telegram'])->assertSessionHas('success', fn ($p) => str_contains($p, '@skytama_noc_bot'));
        $admin->post(route('nms.kredensial.uji'), ['jenis' => 'mikrotik', 'router' => $r->id])->assertSessionHas('success', fn ($p) => str_contains($p, 'SKYNET-Core-1'));
        \Illuminate\Support\Facades\Cache::flush();
        $admin->post(route('nms.kredensial'), ['mikrotik_password' => 'salah'])->assertSessionHasNoErrors();
        $admin->post(route('nms.kredensial.uji'), ['jenis' => 'mikrotik', 'router' => $r->id])->assertSessionHas('error', fn ($p) => str_contains($p, 'invalid user name'));

        // hapus = kembali ke .env; billing ditolak → pesan jelas
        $admin->post(route('nms.kredensial'), ['hapus' => ['billing_key']])->assertSessionHasNoErrors();
        $this->assertSame('env', \App\Nms\KredensialNms::sumber('billing_key'));
        \Illuminate\Support\Facades\Cache::flush();
        $admin->post(route('nms.kredensial.uji'), ['jenis' => 'billing'])->assertSessionHas('error', fn ($p) => str_contains($p, 'menolak key'));

        // izin
        $this->assertContains($this->masuk(3, 'operator')->post(route('nms.kredensial'), ['billing_key' => 'x'])->status(), [302, 403]);
        $this->assertSame('env', \App\Nms\KredensialNms::sumber('billing_key'));
    }
    public function test_grup_peta_dan_comment_interface(): void
    {
        $a = $this->router('Core-1', '10.0.0.1');
        $b = $this->router('Core-2', '10.0.0.2', ['grup' => 'Area Utara']);
        \App\Nms\Models\InterfaceNms::create(['perangkat_id' => $a->id, 'if_index' => 1, 'nama' => 'sfp1', 'alias' => 'ke-Core-2 FO']);
        \App\Nms\Models\InterfaceNms::create(['perangkat_id' => $b->id, 'if_index' => 1, 'nama' => 'sfp2', 'alias' => null]);
        $this->link($a, $b, ['a_if' => 'sfp1', 'b_if' => 'sfp2']);
        $admin = $this->masuk(1, 'superadmin');

        // grup disimpan dari form (spasi dirapikan), kosong = tanpa grup
        $admin->put(route('nms.perangkat.ubah', $a->id), ['nama' => 'Core-1', 'jenis' => 'router_core', 'ip' => '10.0.0.1', 'grup' => '  Area   Utara '])->assertSessionHasNoErrors();
        $this->assertSame('Area Utara', $a->fresh()->grup);
        $admin->put(route('nms.perangkat.ubah', $b->id), ['nama' => 'Core-2', 'jenis' => 'router_core', 'ip' => '10.0.0.2', 'grup' => ''])->assertSessionHasNoErrors();
        $this->assertNull($b->fresh()->grup);
        $admin->put(route('nms.perangkat.ubah', $b->id), ['nama' => 'Core-2', 'jenis' => 'router_core', 'ip' => '10.0.0.2', 'grup' => str_repeat('x', 61)])->assertSessionHasErrors('grup');

        // kelola: comment interface tampil di tabel link & tersedia untuk pilihan interface
        $admin->get(route('nms.kelola'))->assertOk()->assertSee('ke-Core-2 FO')->assertSee('Area Utara')->assertSee('dl-grup', false);

        // data peta: grup & port + comment
        $json = $admin->getJson(route('nms.peta.data'))->assertOk()->json();
        $this->assertSame('Area Utara', collect($json['simpul'])->firstWhere('id', $a->id)['grup']);
        $this->assertSame('sfp1 (ke-Core-2 FO) ↔ sfp2', $json['tautan'][0]['port']);
        // data panel info peta: port & comment tiap ujung, nama ujung, riwayat 1 jam
        $this->assertSame('ke-Core-2 FO', $json['tautan'][0]['if_a']['alias']);
        $this->assertSame('sfp2', $json['tautan'][0]['if_b']['nama']);
        $this->assertSame('Core-2', $json['tautan'][0]['nama_b']);
        $this->assertSame([], $json['tautan'][0]['if_a']['riwayat']);
        $this->assertArrayHasKey('mem', $json['simpul'][0]);
        $admin->get(route('nms.peta'))->assertOk()->assertSee('ciut-semua', false);
    }
    public function test_ping_antar_link_lewat_api_mikrotik(): void
    {
        $nms = Perangkat::create(['nama' => 'NMS', 'jenis' => 'server', 'snmp_aktif' => false]);
        $a = $this->router('Core-1', '10.0.0.1');
        $b = $this->router('Core-2', '10.0.0.2');
        $c = $this->router('Core-3', '10.0.0.3');
        $this->link($nms, $a);
        $ab = $this->link($a, $b, ['a_if' => 'sfp1', 'ping_ip' => '172.16.0.2']);
        $bc = $this->link($b, $c);
        $ca = $this->link($c, $a, ['ping_aktif' => false]);
        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
            $this->ping[$ip] = [2.0, 0];
        }
        $this->mikrotik['10.0.0.1'] = ['ke:172.16.0.2@sfp1' => [1.4, 0]];
        $this->mikrotik['10.0.0.2'] = ['ke:10.0.0.3@' => [180.0, 0]];   // lambat
        config(['nms.mikrotik.aktif' => true, 'nms.mikrotik.user' => 'nms-ro', 'nms.mikrotik.ping_link' => true]);

        $this->putaran('2026-12-20 10:00:00');
        // A ping IP P2P lewat interface link; link tanpa interface tanpa paksa jalur; link nonaktif & link ke server tidak diukur
        $panggil = collect($this->mikrotikDipanggil)->keyBy(0);
        $this->assertSame(['lewat' => 'interface', 'nilai' => 'sfp1', 'target' => '172.16.0.2'], $panggil['10.0.0.1'][1]['link:' . $ab->id]);
        $this->assertSame(['lewat' => null, 'nilai' => null, 'target' => '10.0.0.3'], $panggil['10.0.0.2'][1]['link:' . $bc->id]);
        $this->assertCount(2, $this->mikrotikDipanggil);
        $this->assertTrue($ab->fresh()->ping_ok);
        $this->assertSame(1.4, $ab->fresh()->ping_ms);
        $this->assertSame('lambat', $bc->fresh()->kualitasPing());
        $this->assertNull($ca->fresh()->ping_ok);
        $this->assertSame('up', $ab->fresh()->status);
        $this->assertSame(2, DB::table('nms_sampel')->where('sensor', 'link')->count());

        // ping link gagal padahal kedua ujung menjawab server (jalur ring lain) = link putus
        $this->mikrotik['10.0.0.1'] = [];
        $this->mikrotikDipanggil = [];
        $this->putaran('2026-12-20 10:05:00');
        $this->assertFalse($ab->fresh()->ping_ok);
        $this->assertSame('down', $ab->fresh()->status);
        $this->assertSame('up', $a->fresh()->status);
        $this->assertStringContainsString('ping antar router gagal', Kejadian::where('tautan_id', $ab->id)->whereNull('selesai')->value('keterangan'));
        // tidak dicoba ulang tanpa interface (bisa lolos lewat VPN cadangan)
        $this->assertCount(1, collect($this->mikrotikDipanggil)->where(0, '10.0.0.1'));

        // CRS/switch: port anggota bridge → ping lewat interface "bridge" (ping_if); status kabel tetap dari a_if
        $this->masuk(1, 'superadmin')->put(route('nms.tautan.ubah', $ab->id), [
            'a_perangkat_id' => $a->id, 'a_if' => 'sfp1', 'b_perangkat_id' => $b->id, 'jenis' => 'ring',
            'ping_ip' => '172.16.0.2', 'ping_if' => ' bridge ', 'ping_aktif' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('bridge', $ab->fresh()->ping_if);
        $this->assertSame('sfp1', $ab->fresh()->a_if);
        $this->mikrotik['10.0.0.1'] = ['ke:172.16.0.2@bridge' => [0.8, 0]];
        $this->mikrotikDipanggil = [];
        $this->putaran('2026-12-20 10:07:00');
        $this->assertSame(['lewat' => 'interface', 'nilai' => 'bridge', 'target' => '172.16.0.2'], collect($this->mikrotikDipanggil)->keyBy(0)['10.0.0.1'][1]['link:' . $ab->id]);
        $this->assertTrue($ab->fresh()->ping_ok);
        $this->assertSame('up', $ab->fresh()->status);
        $this->masuk(1, 'superadmin')->get(route('nms.kelola'))->assertSee('ping lewat bridge');
        $this->mikrotik['10.0.0.1'] = [];
        $this->putaran('2026-12-20 10:08:00');
        $this->assertFalse($ab->fresh()->ping_ok);

        // ujung seberang tak menjawab server: dilewati, tidak dihitung gagal
        $this->ping['10.0.0.3'] = false;
        $this->putaran('2026-12-20 10:10:00');
        $this->assertNull($bc->fresh()->ping_ok);
        $this->assertStringContainsString('Core-3', $bc->fresh()->ping_error);

        // tampilan: peta, kelola, grafik per link, ubah pengaturan, hapus membersihkan sampel
        $admin = $this->masuk(1, 'superadmin');
        $json = $admin->getJson(route('nms.peta.data'))->assertOk()->json();
        $this->assertFalse(collect($json['tautan'])->firstWhere('id', $ab->id)['ping']['ok']);
        $admin->get(route('nms.kelola'))->assertOk()->assertSee('Ping antar router')->assertSee('172.16.0.2');
        $admin->get(route('nms.perangkat', $a->id))->assertOk()->assertSee('g-link', false);
        Carbon::setTestNow('2026-12-20 12:00:00'); // grafik 1 hari dihitung dari "sekarang"
        $g = $admin->getJson(route('nms.grafik', ['sensor' => 'link', 'perangkat' => $a->id, 'interface' => $ab->id, 'rentang' => '1h']))->assertOk()->json();
        $this->assertNotEmpty($g['titik']);
        Carbon::setTestNow();
        $admin->put(route('nms.tautan.ubah', $ab->id), ['ping_ip' => 'bukan-ip'])->assertSessionHasErrors('ping_ip');
        $admin->put(route('nms.tautan.ubah', $ab->id), ['ping_ip' => '', 'ping_aktif' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($ab->fresh()->ping_aktif);
        $this->assertNull($ab->fresh()->ping_ok);
        $this->assertContains($this->masuk(3, 'operator')->put(route('nms.tautan.ubah', $ab->id), ['ping_aktif' => '1'])->status(), [302, 403]);
        $this->masuk(1, 'superadmin')->delete(route('nms.tautan.hapus', $ab->id))->assertRedirect();
        $this->assertSame(0, DB::table('nms_sampel')->where('sensor', 'link')->where('interface_id', $ab->id)->count());
    }

    private function snmpMitra(int $vlanIn, int $vlanOut, int $oper = 1): array
    {
        $d = $this->snmpData(['ether1' => [0, 0, 1], 'vlan101-mitra' => [$vlanIn, $vlanOut, $oper]]);
        $d['interfaces'][2]['alias'] = 'PT Maju Jaya PTP';
        $d['ip'] = [['if_index' => 1, 'ip' => '10.0.1.1', 'mask' => '255.255.255.0'], ['if_index' => 2, 'ip' => '10.50.1.1', 'mask' => '255.255.255.252']];

        return $d;
    }

    public function test_mitra_dedicated_vlan_dari_subnet_bandwidth_ping_dan_kejadian(): void
    {
        config(['nms.mitra.aktif' => true, 'nms.billing.key' => 'kunci-nms-ro']);
        $this->palsukanApi(['network/monitoring/clients' => \Illuminate\Support\Facades\Http::response(['data' => [
            ['type' => 'dedicated', 'service_id' => 71, 'service_number' => 'DED-071', 'package_name' => 'Dedicated 50 Mbps', 'ip_address' => '10.50.1.2',
                'customer' => ['code' => 'MTR01', 'name' => 'PT Maju Jaya', 'alias' => null], 'router' => ['id' => 3, 'name' => 'Dist A']],
            ['type' => 'dedicated', 'service_id' => 72, 'service_number' => 'DED-072', 'package_name' => 'Dedicated 20 Mbps', 'ip_address' => '203.0.113.10',
                'customer' => ['code' => 'MTR02', 'name' => 'CV Sinar', 'alias' => null], 'router' => ['id' => 3, 'name' => 'Dist A']],
        ], 'meta' => ['last_page' => 1]])]);
        $r = Perangkat::create(['nama' => 'Dist-A', 'jenis' => 'router_distribusi', 'ip' => '10.0.1.1', 'snmp_aktif' => true]);
        $this->ping = ['10.0.1.1' => true, '10.50.1.2' => [4, 0], '203.0.113.10' => [9, 0]];

        $this->snmp['10.0.1.1'] = $this->snmpMitra(0, 0);
        $this->putaran('2026-12-20 10:00:00');
        $this->snmp['10.0.1.1'] = $this->snmpMitra(7_500_000, 75_000_000);
        $this->putaran('2026-12-20 10:05:00');

        $maju = \App\Nms\Models\Mitra::where('layanan_id', 71)->sole();
        $vlan = \App\Nms\Models\InterfaceNms::where('nama', 'vlan101-mitra')->sole();
        $this->assertSame($r->id, $maju->perangkat_id);
        $this->assertSame($vlan->id, $maju->interface_id);
        $this->assertSame('10.50.1.0/30', $maju->subnet);
        $this->assertSame('up', $maju->status);
        $this->assertEqualsWithDelta(2_000_000, $maju->unduh_bps, 1);   // keluar dari router = unduh mitra
        $this->assertEqualsWithDelta(200_000, $maju->unggah_bps, 1);
        $this->assertEquals(4, $maju->ping_ms);
        $this->assertSame(75_000_000, (int) DB::table('nms_mitra_sampel')->where('mitra_id', $maju->id)->where('waktu', '2026-12-20 10:05:00')->value('byte_unduh'));
        $sinar = \App\Nms\Models\Mitra::where('layanan_id', 72)->sole();
        $this->assertNull($sinar->interface_id); // IP publik di luar subnet VLAN: VLAN belum diketahui, tetap di-ping
        $this->assertSame('up', $sinar->status);
        $this->assertTrue(collect(\Illuminate\Support\Facades\Http::recorded())->contains(fn ($x) => str_contains($x[0]->url(), 'type=dedicated') && $x[0]->header('X-API-Key') === ['kunci-nms-ro']));

        // VLAN down = mitra down, dicatat & dikabarkan sebagai kejadian mitra
        $this->snmp['10.0.1.1'] = $this->snmpMitra(7_600_000, 76_000_000, 2);
        $this->putaran('2026-12-20 10:10:00');
        $k = Kejadian::where('jenis', 'mitra_down')->sole();
        $this->assertSame($maju->id, (int) $k->mitra_id);
        $this->assertNull($k->perangkat_id);
        $this->assertStringContainsString('VLAN vlan101-mitra down', $k->keterangan);
        $this->assertSame('down', $maju->fresh()->status);

        // router tidak menjawab: status mitra tidak diketahui, kejadian tetap terbuka (bukan pulih palsu)
        $this->ping['10.0.1.1'] = false;
        $this->putaran('2026-12-20 10:15:00');
        $this->assertSame('unknown', $maju->fresh()->status);
        $this->assertNull($k->fresh()->selesai);

        // VLAN up tapi IP tidak membalas = tetap down; lalu pulih
        $this->ping['10.0.1.1'] = true;
        $this->ping['10.50.1.2'] = false;
        $this->snmp['10.0.1.1'] = $this->snmpMitra(7_700_000, 77_000_000);
        $this->putaran('2026-12-20 10:20:00');
        $this->assertStringContainsString('tidak membalas ping', $k->fresh()->keterangan);
        $this->ping['10.50.1.2'] = [6, 0];
        $this->putaran('2026-12-20 10:25:00');
        $this->assertNotNull($k->fresh()->selesai);
        $this->assertSame('up', $maju->fresh()->status);

        Carbon::setTestNow('2026-12-20 10:27:00');
        $this->masuk(1, 'superadmin')->get(route('nms.mitra'))->assertOk()->assertSee('PT Maju Jaya')->assertSee('vlan101-mitra')->assertSee('PT Maju Jaya PTP')->assertSee('CV Sinar');
        $this->masuk(1, 'superadmin')->get(route('nms.mitra.detail', $maju->id))->assertOk()->assertSee('Riwayat down')->assertSee('10.50.1.0/30')->assertSee('VLAN mitra');
        $this->masuk(1, 'superadmin')->get(route('nms.riwayat'))->assertOk()->assertSee('Mitra PT Maju Jaya');
        $g = $this->masuk(1, 'superadmin')->getJson(route('nms.mitra.grafik', [$maju->id, 'rentang' => '1h']))->assertOk()->json();
        $this->assertNull($g['titik'][0][1]);           // 10:00 baru ping (counter pertama)
        $this->assertEquals(2_000_000, $g['titik'][1][1]);
        $this->counterLive = ['nama' => 'vlan101-mitra', 'in' => '10', 'out' => '20'];
        $this->masuk(1, 'superadmin')->getJson(route('nms.mitra.live', $maju->id))->assertOk()->assertJson(['unduh' => '20', 'unggah' => '10']);

        // VLAN manual untuk mitra IP publik; hanya nms.kelola
        $this->masuk(3, 'operator')->put(route('nms.mitra.vlan', $sinar->id), ['interface_id' => $vlan->id])->assertForbidden();
        $this->assertFalse($sinar->fresh()->vlan_manual);
        $this->masuk(1, 'superadmin')->put(route('nms.mitra.vlan', $sinar->id), ['interface_id' => $vlan->id])->assertRedirect(route('nms.mitra.detail', $sinar->id));
        $this->assertTrue($sinar->fresh()->vlan_manual);
        $this->putaran('2026-12-20 10:30:00');
        $this->assertSame($vlan->id, $sinar->fresh()->interface_id); // manual tidak ditimpa pencocokan subnet
        $this->masuk(1, 'superadmin')->put(route('nms.mitra.vlan', $sinar->id), ['otomatis' => 1])->assertRedirect();
        $this->putaran('2026-12-20 10:35:00');
        $this->assertNull($sinar->fresh()->interface_id);

        // rollup & kuota mitra
        app(Rangkuman::class)->jalankan(Carbon::parse('2026-12-21 01:00:00'));
        $hari = DB::table('nms_mitra_rollup')->where('tingkat', 'hari')->where('mitra_id', $maju->id)->sole();
        $this->assertSame(77_000_000, (int) $hari->byte_unduh);
        Carbon::setTestNow();
    }

    public function test_mode_live_peta_bps_dari_snmp_dibagi_dan_saklar(): void
    {
        Carbon::setTestNow('2027-01-12 10:00:00');
        $a = $this->router('Core-1', '10.0.0.1', ['jenis' => 'router_core', 'status' => 'up', 'snmp_aktif' => true]);
        $b = $this->router('Core-2', '10.0.0.2', ['jenis' => 'router_core', 'status' => 'up', 'snmp_aktif' => true]);
        $c = $this->router('Core-3', '10.0.0.3', ['jenis' => 'router_core', 'status' => 'down', 'snmp_aktif' => true]);
        $ifA = InterfaceNms::create(['perangkat_id' => $a->id, 'if_index' => 7, 'nama' => 'sfp1', 'in_bps' => 1, 'out_bps' => 2, 'dipantau' => true]);
        InterfaceNms::create(['perangkat_id' => $c->id, 'if_index' => 3, 'nama' => 'ether3', 'dipantau' => true]);
        Tautan::create(['a_perangkat_id' => $a->id, 'b_perangkat_id' => $b->id, 'a_if' => 'sfp1', 'jenis' => 'ring']);
        Tautan::create(['a_perangkat_id' => $c->id, 'b_perangkat_id' => $b->id, 'a_if' => 'ether3', 'jenis' => 'ring']);
        $admin = $this->masuk(1, 'superadmin');

        // saklar mati (bawaan): endpoint 404, peta tanpa pilihan live
        config(['nms.peta_live.aktif' => false]);
        $admin->get(route('nms.peta.live'))->assertNotFound();
        $admin->get(route('nms.peta'))->assertOk()->assertDontSee('id="live-interval"', false);

        config(['nms.peta_live.aktif' => true]);
        $admin->get(route('nms.peta'))->assertOk()->assertSee('id="live-interval"', false);
        $this->counterBanyak['10.0.0.1'] = [7 => ['nama' => 'sfp1', 'in' => '1000000', 'out' => '5000000']];
        $j = $admin->get(route('nms.peta.live'))->assertOk()->json();
        $this->assertFalse($j['siap']); // pembacaan pertama belum punya selisih
        $this->assertSame(['Core-1'], $this->counterBanyakDipanggil); // router down tidak ditanya

        // penonton lain dalam 4 detik memakai hasil yang sama, router tidak ditanya lagi
        Carbon::setTestNow('2027-01-12 10:00:03');
        $this->masuk(2, 'superadmin')->get(route('nms.peta.live'))->assertOk();
        $this->assertCount(1, $this->counterBanyakDipanggil);
        // user yang sama terlalu cepat
        $admin->get(route('nms.peta.live'))->assertStatus(429);

        Carbon::setTestNow('2027-01-12 10:00:10');
        \Illuminate\Support\Facades\Cache::forget('nms:peta-live:u:1');
        $this->counterBanyak['10.0.0.1'] = [7 => ['nama' => 'sfp1', 'in' => '2250000', 'out' => '5000000']];
        $j = $admin->get(route('nms.peta.live'))->assertOk()->json();
        $this->assertTrue($j['siap']);
        $this->assertEquals(1_000_000, $j['interface'][$ifA->id]['in']); // 1.25 MB x 8 / 10 dtk
        $this->assertEquals(0, $j['interface'][$ifA->id]['out']);
        $this->assertEquals(1, $ifA->fresh()->in_bps); // tidak disimpan ke database

        // ifIndex bergeser (nama beda) = diabaikan; router tak menjawab = dicatat gagal
        Carbon::setTestNow('2027-01-12 10:00:20');
        \Illuminate\Support\Facades\Cache::forget('nms:peta-live:u:1');
        $this->counterBanyak['10.0.0.1'] = [7 => ['nama' => 'ether9', 'in' => '9', 'out' => '9']];
        $j = $admin->get(route('nms.peta.live'))->assertOk()->json();
        $this->assertSame([], $j['interface']);
        Carbon::setTestNow('2027-01-12 10:00:30');
        \Illuminate\Support\Facades\Cache::forget('nms:peta-live:u:1');
        $this->counterBanyak['10.0.0.1'] = new \RuntimeException('timeout');
        $this->assertSame(['Core-1'], $admin->get(route('nms.peta.live'))->assertOk()->json('gagal'));
    }

    public function test_jalur_vlan_di_link_dan_isp_masuk_lewat_crs(): void
    {
        $crs = $this->router('CRS', '10.0.0.1');
        $home = $this->router('Core-Home', '10.0.0.2');
        $this->link($crs, $home, ['a_if' => 'sfp1', 'b_if' => 'sfp-crs', 'kapasitas_mbps' => 10000]);
        foreach ([[$crs, 'sfp1'], [$home, 'sfp-crs'], [$home, 'vlan10-isp-a'], [$home, 'vlan20-isp-b'], [$home, 'ether5']] as $k => [$p, $nama]) {
            InterfaceNms::create(['perangkat_id' => $p->id, 'if_index' => $k + 1, 'nama' => $nama, 'in_bps' => 1000 * ($k + 1), 'out_bps' => 10, 'oper_status' => 1, 'dipantau' => true]);
        }
        // form: ISP di-routing di Core-Home, kabel masuk lewat CRS
        $admin = $this->masuk(1, 'superadmin');
        $admin->post(route('nms.perangkat.simpan'), ['nama' => 'ISP-A', 'jenis' => 'isp', 'ip' => '100.64.0.1', 'induk_id' => $home->id, 'lewat_id' => $crs->id, 'if_wan' => 'vlan10-isp-a'])->assertRedirect();
        $isp = Perangkat::where('nama', 'ISP-A')->sole();
        $this->assertSame($crs->id, $isp->lewat_id);
        $admin->post(route('nms.perangkat.simpan'), ['nama' => 'X', 'jenis' => 'isp', 'ip' => '100.64.0.9', 'induk_id' => $home->id, 'lewat_id' => $home->id])->assertSessionHasErrors('lewat_id');

        // VLAN dibaca lewat API (hanya bila probe MikroTik aktif), paling sering tiap 60 menit per router
        $this->vlan['10.0.0.2'] = [['nama' => 'vlan10-isp-a', 'vlan_id' => 10, 'induk' => 'sfp-crs'], ['nama' => 'vlan20-isp-b', 'vlan_id' => 20, 'induk' => 'sfp-crs'], ['nama' => 'vlan99', 'vlan_id' => 99, 'induk' => 'ether9']];
        $this->ping = ['10.0.0.1' => true, '10.0.0.2' => true, '100.64.0.1' => true];
        $this->putaran('2026-12-20 10:00:00');
        $this->assertSame([], $this->vlanDipanggil);
        config(['nms.mikrotik.aktif' => true, 'nms.mikrotik.user' => 'nms-ro']);
        $this->putaran('2026-12-20 10:05:00');
        $this->putaran('2026-12-20 10:10:00');
        $this->assertSame(['CRS', 'Core-Home'], $this->vlanDipanggil);
        $this->assertSame([10, 'sfp-crs'], [InterfaceNms::where('nama', 'vlan10-isp-a')->value('vlan_id'), InterfaceNms::where('nama', 'vlan10-isp-a')->value('induk_if')]);

        $json = $admin->get(route('nms.peta.data'))->assertOk()->json();
        $link = $json['tautan'][0];
        $this->assertSame([10, 20], array_column($link['vlan'], 'vlan'));
        $this->assertSame('vlan10-isp-a', $link['vlan'][0]['b']['nama']);
        $this->assertSame('ISP-A', $link['vlan'][0]['isp']);
        $this->assertNull($link['vlan'][1]['isp']);
        $this->assertSame(['ISP-A'], $link['isp_lewat']);
        $this->assertSame($crs->id, collect($json['simpul'])->firstWhere('nama', 'ISP-A')['lewat']);
        $this->assertSame(10, collect($json['simpul'])->firstWhere('nama', 'ISP-A')['wan']['vlan']);

        // CRS mati: ISP yang kabelnya lewat CRS = terdampak, akar CRS (bukan isp_down)
        $this->ping['10.0.0.1'] = false;
        $this->ping['100.64.0.1'] = false;
        $this->putaran('2026-12-20 10:15:00');
        $this->assertSame('terdampak', $isp->fresh()->status);
        $this->assertStringContainsString('akibat CRS down', Kejadian::terbuka()->where('perangkat_id', $isp->id)->sole()->keterangan);
        $this->assertSame(0, Kejadian::terbuka()->where('jenis', 'isp_down')->count());

        // hapus CRS: jalur ISP kembali langsung ke router induk
        $admin->delete(route('nms.perangkat.hapus', $crs->id))->assertRedirect();
        $this->assertNull($isp->fresh()->lewat_id);
    }

    public function test_trafik_link_diukur_di_vlan_master_router_core(): void
    {
        // Core (master VLAN) → CRS-core → switch Ruijie → CRS-client: port CRS ikut membawa VLAN lain
        $core = $this->router('Core', '10.0.0.1');
        $crsA = $this->router('CRS-core', '10.0.0.2');
        $crsB = $this->router('CRS-client', '10.0.0.3');
        $isp = Perangkat::create(['nama' => 'ISP', 'jenis' => 'isp', 'ip' => '100.64.0.1']);
        foreach ([[$core, 'vlan50', 300], [$crsA, 'sfp2', 1200], [$crsB, 'sfp1', 280]] as $k => [$p, $nama, $out]) {
            InterfaceNms::create(['perangkat_id' => $p->id, 'if_index' => $k + 1, 'nama' => $nama, 'in_bps' => 20, 'out_bps' => $out, 'oper_status' => 1, 'dipantau' => true]);
        }
        $admin = $this->masuk(1, 'superadmin');
        $dasar = ['a_perangkat_id' => $crsA->id, 'a_if' => 'sfp2', 'b_perangkat_id' => $crsB->id, 'b_if' => 'sfp1', 'jenis' => 'uplink', 'ping_aktif' => '0'];
        $admin->post(route('nms.tautan.simpan'), $dasar + ['trafik_perangkat_id' => $isp->id, 'trafik_if' => 'x'])->assertSessionHasErrors('trafik_perangkat_id');
        $admin->post(route('nms.tautan.simpan'), $dasar + ['trafik_if' => 'vlan50'])->assertSessionHasErrors('trafik_perangkat_id');
        // perangkat dipilih tapi interface kosong = diabaikan (pakai port ujung link)
        $admin->post(route('nms.tautan.simpan'), $dasar + ['trafik_perangkat_id' => $core->id, 'trafik_if' => ''])->assertSessionHasNoErrors();
        $t = Tautan::sole();
        $this->assertNull($t->trafik_perangkat_id);
        $this->assertNull($admin->getJson(route('nms.peta.data'))->json('tautan.0.trafik'));

        $admin->put(route('nms.tautan.ubah', $t->id), $dasar + ['trafik_perangkat_id' => $core->id, 'trafik_if' => ' vlan50 '])->assertSessionHasNoErrors();
        $this->assertSame([$core->id, 'vlan50'], [$t->fresh()->trafik_perangkat_id, $t->fresh()->trafik_if]);
        $trafik = $admin->getJson(route('nms.peta.data'))->json('tautan.0.trafik');
        $this->assertSame(['vlan50', 'Core', false], [$trafik['nama'], $trafik['di'], $trafik['ke_a']]);
        $this->assertEquals(300, $trafik['out']);
        $admin->get(route('nms.kelola'))->assertSee('trafik: Core · vlan50');

        // mode live ikut membaca interface trafik itu
        config(['nms.peta_live.aktif' => true]);
        Perangkat::whereKey($core->id)->update(['snmp_aktif' => true, 'status' => 'up']);
        $this->counterBanyak = ['10.0.0.1' => [1 => ['nama' => 'vlan50', 'in' => '0', 'out' => '0']]];
        $admin->getJson(route('nms.peta.live'))->assertOk();
        $this->assertSame(['Core'], $this->counterBanyakDipanggil);

        // hapus router master: link kembali pakai port ujungnya
        $admin->delete(route('nms.perangkat.hapus', $core->id))->assertRedirect();
        $this->assertNull($t->fresh()->trafik_perangkat_id);
        $this->assertNull($t->fresh()->trafik_if);
    }

    public function test_mitra_saklar_mati(): void
    {
        $this->ping['10.0.1.1'] = true;
        Perangkat::create(['nama' => 'Dist-A', 'jenis' => 'router_distribusi', 'ip' => '10.0.1.1', 'snmp_aktif' => true]);
        $this->snmp['10.0.1.1'] = $this->snmpMitra(0, 0);
        $this->putaran('2026-12-20 10:00:00');
        $this->assertSame(0, \App\Nms\Models\Mitra::count());
        $this->masuk(1, 'superadmin')->get(route('nms.mitra'))->assertOk()->assertSee('Belum aktif');
        $this->masuk(1, 'superadmin')->get(route('nms.index'))->assertOk()->assertDontSee('Mitra dedicated');
        $this->masuk(3, 'operator')->get(route('nms.mitra'))->assertRedirect();
    }
}

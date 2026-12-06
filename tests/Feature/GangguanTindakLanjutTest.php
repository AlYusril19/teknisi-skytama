<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\GangguanJaringan;
use App\Models\Tiket;
use App\Services\PantauJaringan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Revisi C6 (gangguan jaringan):
 *  - "bukan gangguan" yang masih down bisa ditindaklanjuti jadi tiket / WO, KPI tanggap pertama tidak berubah;
 *  - gangguan diambil dari API monitoring Billing (Billing yang menilai down / sejak kapan), web teknisi tidak menilai sendiri;
 *  - data monitoring Billing basi: tidak ada yang dicatat / ditutup; jam dari Billing (UTC) disimpan dalam WIB.
 */
class GangguanTindakLanjutTest extends TestCase
{
    use RefreshDatabase;

    /** isi summary monitoring Billing */
    private array $ringkas = ['stale' => false, 'last_checked_at' => null, 'outages' => []];

    /** client per state monitoring Billing */
    private array $klien = ['down' => [], 'not_monitored' => []];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-05 17:30:00', 'Asia/Jakarta'));
        $this->palsukanApi([
            'network/monitoring/summary' => fn () => Http::response(['data' => $this->ringkas]),
            'network/monitoring/clients' => function ($req) {
                parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $q);

                return Http::response(['data' => $this->klien[$q['state'] ?? 'down'] ?? [], 'meta' => ['last_page' => 1, 'stale' => $this->ringkas['stale']]]);
            },
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** jam WIB → string ISO UTC seperti yang dikirim Billing */
    private function utc(string $wib): string
    {
        return Carbon::parse($wib, 'Asia/Jakarta')->utc()->format('Y-m-d\TH:i:s.u\Z');
    }

    private function klien(int $sid, string $kode, string $state = 'down', ?string $sejak = '17:10', int $router = 1): array
    {
        return ['service_id' => $sid, 'service_number' => 'SVC' . $sid, 'customer' => ['id' => $sid, 'code' => $kode, 'name' => 'Pelanggan ' . $sid, 'alias' => null],
            'village' => 'Dlimas', 'router' => ['id' => $router, 'name' => 'Home'], 'pppoe_username' => 'ppp-' . $sid, 'state' => $state,
            'last_seen_at' => null, 'down_since' => $sejak ? $this->utc($sejak) : null, 'down_minutes' => 20];
    }

    private function gangguanPelanggan(array $isi = []): GangguanJaringan
    {
        return GangguanJaringan::create($isi + [
            'jenis' => 'pelanggan', 'billing_service_id' => 11, 'router_id' => 1, 'router_nama' => 'Home', 'customer_code' => 'CUS000002',
            'nama' => 'ROIKHAH', 'pppoe' => 'bgn35-nurul', 'down_at' => now()->subMinutes(14), 'terlihat_at' => now(), 'status' => 'down',
        ]);
    }

    public function test_pelanggan_down_diambil_dari_billing_dengan_jam_down_billing(): void
    {
        $this->klien['down'] = [$this->klien(21, 'cus000021', 'down', '17:12:30')];
        $lama = $this->gangguanPelanggan(); // tidak lagi down di Billing

        $hasil = PantauJaringan::jalankan();

        $this->assertNull($hasil['error']);
        $this->assertSame([1, 1], [$hasil['baru'], $hasil['pulih']]);
        $g = GangguanJaringan::where('billing_service_id', 21)->sole();
        $this->assertSame('CUS000021', $g->customer_code);
        $this->assertSame('2026-12-05 17:12:30', $g->getRawOriginal('down_at'), 'jam down dari Billing (WIB), bukan jam diperiksa');
        $this->assertSame('pulih', $lama->fresh()->status);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'network/routers') || str_contains($r->url(), 'network/mappings'));
    }

    public function test_billing_basi_tidak_mengubah_apa_pun(): void
    {
        $g = $this->gangguanPelanggan();
        $this->ringkas = ['stale' => true, 'last_checked_at' => $this->utc('16:36:07'), 'outages' => []];

        $hasil = PantauJaringan::jalankan();

        $this->assertNull($hasil['error']);
        $this->assertTrue($hasil['basi']);
        $this->assertSame('down', $g->fresh()->status, 'status pelanggan ditahan, tidak dianggap pulih');
        $this->assertSame(1, GangguanJaringan::count());
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'network/monitoring/clients'));

        $this->masuk(1, 'superadmin')->get('/gangguan')->assertOk()->assertSee('Data monitoring Billing belum diperbarui')->assertSee('05-12 16:36');
    }

    public function test_router_down_dari_billing_dan_pelanggannya_ditahan(): void
    {
        $g = $this->gangguanPelanggan();
        $this->ringkas['outages'] = [
            ['id' => 5, 'kind' => 'router', 'status' => 'open', 'label' => 'Home', 'router_id' => 1, 'started_at' => $this->utc('16:36:07')],
            ['id' => 6, 'kind' => 'area', 'status' => 'open', 'label' => 'Dlimas', 'group_type' => 'village', 'group_key' => 'dlimas', 'started_at' => $this->utc('16:40'), 'details' => []],
        ];

        PantauJaringan::jalankan();

        $r = GangguanJaringan::where('jenis', 'router')->sole();
        $this->assertSame('down', $r->status);
        $this->assertSame('2026-12-05 16:36:07', $r->getRawOriginal('down_at'), 'jam WIB dari started_at Billing');
        $this->assertSame('down', $g->fresh()->status, 'pelanggan di router yang down tidak ditutup');
        Cache::forever('fsm:pantau:terakhir', now()->toIso8601String());
        $this->masuk(1, 'superadmin')->get('/gangguan')->assertOk()->assertSee('Dugaan gangguan massal menurut Billing')->assertSee('Desa Dlimas');

        // gangguan router di Billing selesai: router pulih, pelanggan yang tidak lagi down ikut pulih
        $this->ringkas['outages'] = [];
        Cache::forget('fsm:pantau:jalan');
        PantauJaringan::jalankan();
        $this->assertSame('pulih', $r->fresh()->status);
        $this->assertSame('pulih', $g->fresh()->status);
    }

    public function test_pelanggan_yang_tidak_dipantau_billing_bukan_pulih(): void
    {
        $g = $this->gangguanPelanggan();
        $this->klien['not_monitored'] = [$this->klien(11, 'CUS000002', 'not_monitored', null)];

        $hasil = PantauJaringan::jalankan();

        $this->assertSame([0, 1], [$hasil['pulih'], $hasil['tidak_dipantau']]);
        $g->refresh();
        $this->assertSame('berakhir', $g->status);
        $this->assertSame('dikecualikan', $g->tindakan);
        $this->assertSame(PantauJaringan::CATATAN_TIDAK_DIPANTAU, $g->tindakan_catatan);
    }

    public function test_billing_tanpa_api_monitoring_tidak_mengubah_apa_pun(): void
    {
        $g = $this->gangguanPelanggan();
        $this->palsukanApi(['network/monitoring/summary' => Http::response(['message' => 'Not Found'], 404)]);

        $hasil = PantauJaringan::jalankan();

        $this->assertNotNull($hasil['error']);
        $this->assertSame('down', $g->fresh()->status);
    }

    public function test_bukan_gangguan_yang_masih_down_bisa_dibuatkan_tiket(): void
    {
        $ditandai = now()->subMinutes(13);
        $g = $this->gangguanPelanggan(['tindakan' => 'bukan_gangguan', 'tindakan_at' => $ditandai, 'tindakan_oleh' => 7, 'tindakan_catatan' => 'pelanggan tidak respon']);
        Cache::forever('fsm:pantau:terakhir', now()->toIso8601String()); // halaman tidak menjalankan pemantauan cadangan

        $this->masuk(1, 'superadmin')->get('/gangguan?tab=down')->assertOk()
            ->assertSee('name="id[]" value="' . $g->id . '"', false)->assertSee('masih down: centang');

        // tindakan selain tiket / WO tetap ditolak untuk baris ini
        $this->masuk(1, 'superadmin')->post(route('gangguan.tindak'), ['id' => [$g->id], 'aksi' => 'sengaja', 'catatan' => 'x'])
            ->assertSessionHas('error', fn ($p) => str_contains($p, 'hanya bisa dibuatkan tiket'));

        $this->masuk(1, 'superadmin')->post(route('gangguan.tindak'), ['id' => [$g->id], 'aksi' => 'buat_tiket', 'catatan' => 'sudah dihubungi, modem mati total'])
            ->assertSessionHas('success');

        $g->refresh();
        $tiket = Tiket::sole();
        $this->assertSame('tiket', $g->tindakan);
        $this->assertSame($tiket->id, (int) $g->tiket_id);
        $this->assertSame($ditandai->format('Y-m-d H:i:s'), $g->respon_at->format('Y-m-d H:i:s'), 'KPI tanggap pertama tetap saat ditandai bukan gangguan');
        $this->assertSame(7, (int) $g->respon_oleh);
        $this->assertStringContainsString('Sebelumnya bukan gangguan', $g->tindakan_catatan);
        $this->assertStringContainsString('pelanggan tidak respon', $g->tindakan_catatan);
        $this->assertStringContainsString('modem mati total', $tiket->keluhan);
        $this->assertSame(1, AuditLog::where('aksi', 'gangguan.tindak_lanjut')->count());
    }

    public function test_bukan_gangguan_yang_sudah_pulih_tidak_bisa_ditindaklanjuti(): void
    {
        $g = $this->gangguanPelanggan(['status' => 'pulih', 'up_at' => now(), 'tindakan' => 'bukan_gangguan', 'tindakan_at' => now()->subMinutes(5), 'tindakan_catatan' => 'x']);

        $this->masuk(1, 'superadmin')->post(route('gangguan.tindak'), ['id' => [$g->id], 'aksi' => 'buat_tiket'])
            ->assertSessionHas('error', 'Gangguan yang dipilih sudah ditindak.');
        $this->assertSame(0, Tiket::count());
    }
}

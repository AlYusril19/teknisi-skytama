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
 *  - data router Billing yang tertinggal (pemantauan Billing berhenti) tidak dicatat sebagai router down;
 *  - jam router dari Billing (UTC) disimpan dalam WIB.
 */
class GangguanTindakLanjutTest extends TestCase
{
    use RefreshDatabase;

    private array $router = [];

    private array $offline = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-05 17:30:00', 'Asia/Jakarta'));
        $this->palsukanApi([
            'network/routers' => fn () => Http::response(['data' => $this->router]),
            'network/mappings' => fn () => Http::response(['data' => $this->offline, 'meta' => ['last_page' => 1]]),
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

    private function gangguanPelanggan(array $isi = []): GangguanJaringan
    {
        return GangguanJaringan::create($isi + [
            'jenis' => 'pelanggan', 'billing_service_id' => 11, 'router_id' => 1, 'router_nama' => 'Home', 'customer_code' => 'CUS000002',
            'nama' => 'ROIKHAH', 'pppoe' => 'bgn35-nurul', 'down_at' => now()->subMinutes(14), 'terlihat_at' => now(), 'status' => 'down',
        ]);
    }

    public function test_kondisi_router(): void
    {
        $batas = now()->subMinutes(15);
        $r = fn (array $isi) => $isi + ['id' => 1, 'nama' => 'Home', 'aktif' => true];

        $this->assertSame('ok', PantauJaringan::kondisiRouter($r(['last_seen_at' => $this->utc('17:28'), 'last_status' => 'online', 'last_checked_at' => $this->utc('17:28')]), $batas));
        $this->assertSame('mati', PantauJaringan::kondisiRouter($r(['last_seen_at' => $this->utc('16:36'), 'last_status' => 'offline', 'last_checked_at' => $this->utc('17:28')]), $batas));
        $this->assertSame('tertinggal', PantauJaringan::kondisiRouter($r(['last_seen_at' => $this->utc('16:36'), 'last_status' => 'online', 'last_checked_at' => $this->utc('16:36')]), $batas));
        // Billing terakhir tahu router offline lalu pemantauannya berhenti: tetap dianggap mati
        $this->assertSame('mati', PantauJaringan::kondisiRouter($r(['last_seen_at' => $this->utc('16:00'), 'last_status' => 'offline', 'last_checked_at' => $this->utc('16:30')]), $batas));
        // API Billing lama tanpa last_checked_at: perilaku lama
        $this->assertSame('mati', PantauJaringan::kondisiRouter($r(['last_seen_at' => $this->utc('16:36'), 'last_status' => 'online']), $batas));
        $this->assertSame('ok', PantauJaringan::kondisiRouter($r(['aktif' => false, 'last_seen_at' => null]), $batas));
    }

    public function test_billing_tertinggal_tidak_dicatat_router_down_dan_pelanggan_ditahan(): void
    {
        $g = $this->gangguanPelanggan();
        $this->router = [['id' => 1, 'name' => 'Home', 'is_active' => true, 'last_status' => 'online',
            'last_seen_at' => $this->utc('16:36:07'), 'last_checked_at' => $this->utc('16:36:07')]];
        $this->offline = []; // data Billing basi: pelanggan tampak "online" padahal belum diperiksa ulang

        $hasil = PantauJaringan::jalankan();

        $this->assertNull($hasil['error']);
        $this->assertSame(0, GangguanJaringan::where('jenis', 'router')->count(), 'bukan gangguan router');
        $this->assertSame('down', $g->fresh()->status, 'status pelanggan ditahan, tidak dianggap pulih');
        $this->assertSame('Home', Cache::get(PantauJaringan::KUNCI_TERTINGGAL)[0]['nama']);

        $this->masuk(1, 'superadmin')->get('/gangguan')->assertOk()->assertSee('Data Billing belum diperbarui');
    }

    public function test_router_benar_mati_dicatat_dengan_jam_wib(): void
    {
        $this->router = [['id' => 1, 'name' => 'Home', 'is_active' => true, 'last_status' => 'offline',
            'last_seen_at' => $this->utc('16:36:07'), 'last_checked_at' => $this->utc('17:28:00')]];

        PantauJaringan::jalankan();

        $r = GangguanJaringan::where('jenis', 'router')->sole();
        $this->assertSame('down', $r->status);
        $this->assertSame('2026-12-05 16:36:07', $r->getRawOriginal('down_at'), 'jam WIB, bukan jam UTC (09:36)');
        $this->assertSame([], Cache::get(PantauJaringan::KUNCI_TERTINGGAL));

        // Billing pulih lagi: gangguan router ditutup seperti dulu
        $this->router[0] = ['last_status' => 'online', 'last_seen_at' => $this->utc('17:29'), 'last_checked_at' => $this->utc('17:29')] + $this->router[0];
        Cache::forget('fsm:pantau:jalan');
        PantauJaringan::jalankan();
        $this->assertSame('pulih', $r->fresh()->status);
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

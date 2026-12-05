<?php

namespace Tests\Feature;

use App\Models\GangguanJaringan;
use App\Models\JenisPekerjaan;
use App\Models\LaporanKerja;
use App\Models\Tiket;
use App\Models\WorkOrder;
use App\Models\WorkOrderPelanggan;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** C3: tab Riwayat di detail pelanggan Billing (tiket, WO, laporan, gangguan) dari data lokal. */
class RiwayatPelangganTest extends TestCase
{
    use RefreshDatabase;

    private bool $billingMati = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi([
            'customers/' => fn ($r) => match (true) {
                $this->billingMati => Http::response(['message' => 'down'], 500),
                ! str_contains($r->url(), 'customers/PLG001') => Http::response(['message' => 'tidak ada'], 404),
                default => Http::response(['data' => ['id' => 55, 'customer_code' => 'PLG001', 'name' => 'Budi Uji', 'village' => 'Sukamaju', 'services' => []]]),
            },
        ]);
        $this->isiData();
    }

    private function isiData(): void
    {
        $jenis = JenisPekerjaan::where('kode', 'perbaikan')->value('id');
        $laporan = LaporanKerja::create([
            'user_id' => 801, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'ganti konektor rumah budi', 'alamat_kegiatan' => 'Jl. Uji', 'status' => 'selesai',
        ]);
        $wo = WorkOrder::create(['nomor' => 'WO-RIW001', 'jenis_pekerjaan_id' => $jenis, 'prioritas' => 'normal', 'cakupan' => 'pelanggan',
            'deskripsi' => 'perbaiki budi', 'status' => 'selesai', 'laporan_kerja_id' => $laporan->id]);
        WorkOrderPelanggan::create(['work_order_id' => $wo->id, 'billing_customer_id' => 55, 'snapshot' => ['kode' => 'PLG001', 'nama' => 'Budi Uji'], 'manual' => false]);
        WorkOrder::create(['nomor' => 'WO-RIWDESA', 'jenis_pekerjaan_id' => $jenis, 'prioritas' => 'tinggi', 'cakupan' => 'desa', 'desa' => 'Sukamaju',
            'deskripsi' => 'fiber putus', 'status' => 'baru']);
        Tiket::create(['nomor' => 'TKT-RIW001', 'billing_customer_id' => 55, 'pelanggan' => ['kode' => 'PLG001', 'nama' => 'Budi Uji'],
            'kanal' => 'telepon', 'kategori' => 'mati', 'keluhan' => 'internet budi mati', 'status' => 'selesai']);
        GangguanJaringan::create(['customer_code' => 'PLG001', 'nama' => 'Budi Uji', 'router_nama' => 'R-Uji', 'down_at' => now()->subDay(), 'status' => 'pulih', 'tindakan' => 'tiket']);
        // pelanggan lain: tidak boleh ikut
        Tiket::create(['nomor' => 'TKT-RIWLAIN', 'billing_customer_id' => 77, 'pelanggan' => ['kode' => 'PLG999', 'nama' => 'Orang Lain'],
            'kanal' => 'telepon', 'kategori' => 'mati', 'keluhan' => 'punya orang lain', 'status' => 'terbuka']);
    }

    public function test_riwayat_lengkap_untuk_admin(): void
    {
        $r = $this->masuk(901, 'superadmin')->get('/pelanggan-billing/PLG001');
        // laporan tanpa tautan: laporan-admin.show hanya JSON untuk modal, bukan halaman
        $this->assertDoesNotMatchRegularExpression('#/laporan-admin/\d+"#', $r->getContent());
        $r->assertOk()
            ->assertSee('Data Billing')->assertSee('Riwayat')
            ->assertSee('TKT-RIW001')->assertSee('WO-RIW001')->assertSee('WO-RIWDESA')->assertSee('gangguan massal (desa)')
            ->assertSee('ganti konektor rumah budi')->assertSee('Gangguan terdeteksi · R-Uji')
            ->assertDontSee('TKT-RIWLAIN');
    }

    public function test_izin_menyaring_jenis_riwayat(): void
    {
        // petugas QC: laporan.lihat + pelanggan.lihat, tanpa tiket & work_order
        $this->masuk(902, 'petugas_qc')->get('/pelanggan-billing/PLG001')->assertOk()
            ->assertSee('ganti konektor rumah budi')
            ->assertDontSee('TKT-RIW001')->assertDontSee('WO-RIW001')->assertDontSee('Gangguan terdeteksi');
    }

    public function test_billing_mati_riwayat_tetap_tampil(): void
    {
        $this->billingMati = true;
        $this->masuk(901, 'superadmin')->get('/pelanggan-billing/PLG001')->assertOk()
            ->assertSee('Billing sedang bermasalah')->assertDontSee('id="tabBilling"', false)->assertSee('TKT-RIW001')->assertSee('WO-RIW001');
        // dari tautan WO (memakai id Billing): kode dilengkapi dari data lokal → gangguan ikut tampil
        $this->masuk(901, 'superadmin')->get('/pelanggan-billing/55')->assertOk()
            ->assertSee('TKT-RIW001')->assertSee('Gangguan terdeteksi');
    }

    public function test_pelanggan_tanpa_riwayat(): void
    {
        // Billing mati + kode yang tidak punya data lokal: halaman tetap terbuka dengan riwayat kosong
        $this->billingMati = true;
        $this->masuk(901, 'superadmin')->get('/pelanggan-billing/PLG123')->assertOk()
            ->assertSee('Belum ada tiket, work order, laporan, atau gangguan');
    }
}

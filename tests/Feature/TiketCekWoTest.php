<?php

namespace Tests\Feature;

use App\Models\JenisPekerjaan;
use App\Models\Tiket;
use App\Models\WorkOrder;
use App\Models\WorkOrderPelanggan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** C2: catat tiket mendeteksi WO berjalan milik pelanggan yang sama dan bisa langsung digabungkan. */
class TiketCekWoTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 901;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi([
            'customers/PLG001' => Http::response(['data' => [
                'id' => 55, 'customer_code' => 'PLG001', 'name' => 'Budi Uji', 'phone' => '0812', 'address' => 'Jl. Uji 1', 'village' => 'Sukamaju', 'services' => [],
            ]]),
        ]);
    }

    private function wo(string $status = 'ditugaskan', string $cakupan = 'pelanggan', ?string $desa = null, ?int $billingId = 55, string $kode = 'PLG001'): WorkOrder
    {
        $wo = WorkOrder::create([
            'nomor' => 'WO-U' . random_int(100000, 999999),
            'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => $cakupan, 'desa' => $desa, 'deskripsi' => 'uji C2', 'status' => $status,
        ]);
        if ($cakupan === 'pelanggan') {
            WorkOrderPelanggan::create(['work_order_id' => $wo->id, 'billing_customer_id' => $billingId, 'snapshot' => ['kode' => $kode, 'nama' => 'Budi Uji'], 'manual' => false]);
        }

        return $wo;
    }

    private function admin(): static
    {
        return $this->masuk(self::ADMIN, 'superadmin', 'Admin Uji');
    }

    private function simpan(array $tambahan = [])
    {
        return $this->admin()->post('/tiket', $tambahan + [
            'sumber' => 'billing', 'pelanggan_kode' => 'PLG001', 'kanal' => 'telepon', 'kategori' => array_key_first(Tiket::KATEGORI), 'keluhan' => 'internet mati lagi',
        ]);
    }

    public function test_endpoint_mengembalikan_wo_aktif_pelanggan_saja(): void
    {
        $aktif = $this->wo();
        $this->wo('selesai');
        $this->wo('ditugaskan', 'pelanggan', null, 77, 'PLG999'); // pelanggan lain

        $r = $this->admin()->getJson('/pelanggan-billing-wo-aktif?id=55&kode=PLG001')->assertOk();
        $this->assertSame([$aktif->id], array_column($r->json('data'), 'id'));
        $r->assertJsonPath('data.0.nomor', $aktif->nomor)->assertJsonPath('data.0.status_label', WorkOrder::STATUS['ditugaskan']);

        // cocok juga lewat kode saja (WO lama tanpa billing_customer_id)
        $this->assertCount(1, $this->admin()->getJson('/pelanggan-billing-wo-aktif?kode=PLG001')->json('data'));
        $this->assertCount(0, $this->admin()->getJson('/pelanggan-billing-wo-aktif')->json('data'));
    }

    public function test_wo_desa_ikut_terdeteksi(): void
    {
        $desa = $this->wo('baru', 'desa', 'Sukamaju');
        $r = $this->admin()->getJson('/pelanggan-billing-wo-aktif?kode=PLGXXX&desa=Sukamaju')->assertOk();
        $this->assertSame([$desa->id], array_column($r->json('data'), 'id'));
        $r->assertJsonPath('data.0.cakupan', 'desa');
    }

    public function test_simpan_dengan_gabung_menautkan_tiket(): void
    {
        $wo = $this->wo();
        $this->simpan(['wo_gabung' => $wo->id])->assertSessionHas('success');

        $tiket = Tiket::latest('id')->first();
        $this->assertSame('diproses', $tiket->status);
        $this->assertSame($wo->id, (int) $tiket->work_order_id);
        $this->assertSame('telepon', session('tiket_kanal_terakhir'), 'kanal terakhir diingat');
        $this->assertSame(1, WorkOrderPelanggan::where('work_order_id', $wo->id)->count(), 'pelanggan yang sama tidak ditambah dua kali');
    }

    public function test_simpan_tanpa_gabung_tetap_seperti_dulu(): void
    {
        $this->wo();
        $this->simpan(['wo_gabung' => ''])->assertSessionHas('success');

        $tiket = Tiket::latest('id')->first();
        $this->assertSame('terbuka', $tiket->status);
        $this->assertNull($tiket->work_order_id);
        $this->assertSame(55, (int) $tiket->billing_customer_id);
    }

    public function test_wo_selesai_atau_milik_orang_lain_tidak_ditautkan(): void
    {
        foreach ([$this->wo('selesai'), $this->wo('ditugaskan', 'pelanggan', null, 77, 'PLG999')] as $wo) {
            $this->simpan(['wo_gabung' => $wo->id])->assertSessionHas('warning');
            $tiket = Tiket::latest('id')->first();
            $this->assertSame('terbuka', $tiket->status, 'tiket tetap tersimpan terbuka');
            $this->assertNull($tiket->work_order_id);
        }
    }

    public function test_form_tiket_memakai_kanal_terakhir(): void
    {
        $this->admin()->withSession(['tiket_kanal_terakhir' => 'telepon'])->get('/tiket/create')
            ->assertOk()->assertSee('<option value="telepon" selected', false)->assertSee('panelWo', false);
    }
}

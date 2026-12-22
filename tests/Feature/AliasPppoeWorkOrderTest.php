<?php

namespace Tests\Feature;

use App\Models\JenisPekerjaan;
use App\Models\WorkOrder;
use App\Models\WorkOrderPelanggan;
use App\Models\WorkOrderTeknisi;
use App\Services\PppoePelanggan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Nama alias & user PPPoE pelanggan tampil di halaman WO admin dan teknisi. */
class AliasPppoeWorkOrderTest extends TestCase
{
    use RefreshDatabase;

    private const TEKNISI = 701;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(PppoePelanggan::CACHE);
    }

    private function wo(array $snapshot): WorkOrder
    {
        $wo = WorkOrder::create([
            'nomor' => 'WO-A' . random_int(100000, 999999),
            'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'uji alias', 'status' => 'dikerjakan',
        ]);
        WorkOrderPelanggan::create(['work_order_id' => $wo->id, 'billing_customer_id' => 55, 'snapshot' => $snapshot, 'manual' => false]);
        WorkOrderTeknisi::create(['work_order_id' => $wo->id, 'user_id' => self::TEKNISI, 'utama' => true, 'ditugaskan_oleh' => self::TEKNISI]);

        return $wo;
    }

    private function billingPppoe(): void
    {
        $this->palsukanApi([
            'network/monitoring/clients' => Http::response(['data' => [
                ['service_id' => 12, 'pppoe_username' => 'budi-dlm', 'customer' => ['code' => 'PLG001', 'name' => 'Budi Santoso', 'alias' => 'Pak RT']],
                ['service_id' => 99, 'pppoe_username' => 'lain-user', 'customer' => ['code' => 'PLG009', 'name' => 'Lain', 'alias' => null]],
            ], 'meta' => ['last_page' => 1]]),
        ]);
    }

    public function test_admin_dan_teknisi_melihat_alias_dan_pppoe(): void
    {
        $this->billingPppoe();
        $wo = $this->wo(['kode' => 'PLG001', 'nama' => 'Budi Santoso', 'alias' => 'Pak RT', 'layanan' => ['id' => 12]]);

        $this->masuk(901, 'superadmin', 'Admin Uji')->get(route('work-order.show', $wo->id))
            ->assertOk()->assertSee('Pak RT')->assertSee('budi-dlm')->assertDontSee('lain-user');

        $this->masuk(self::TEKNISI, 'staff', 'Teknisi Uji')->get(route('tugas.show', $wo->id))
            ->assertOk()->assertSee('Pak RT')->assertSee('budi-dlm');

        $this->assertSame('Budi Santoso (Pak RT)', $wo->fresh()->sasaran());
    }

    public function test_pppoe_dicari_lewat_kode_bila_layanan_tidak_ada_dan_alias_sama_nama_disembunyikan(): void
    {
        $this->billingPppoe();
        $wo = $this->wo(['kode' => 'plg001', 'nama' => 'Budi Santoso', 'alias' => 'budi santoso']);

        $this->assertSame([$wo->pelanggan->first()->id => 'budi-dlm'], PppoePelanggan::untuk($wo->pelanggan));
        $this->assertNull($wo->pelanggan->first()->alias());
        $this->assertSame('Budi Santoso', $wo->sasaran());
    }

    public function test_billing_mati_halaman_wo_tetap_tampil(): void
    {
        $this->palsukanApi(['network/monitoring/clients' => Http::response(['message' => 'error'], 500)]);
        $wo = $this->wo(['kode' => 'PLG001', 'nama' => 'Budi Santoso', 'layanan' => ['id' => 12]]);

        $this->masuk(901, 'superadmin', 'Admin Uji')->get(route('work-order.show', $wo->id))
            ->assertOk()->assertSee('Budi Santoso')->assertDontSee('PPPoE:');
        $this->assertSame(['layanan' => [], 'kode' => []], Cache::get(PppoePelanggan::CACHE));
    }
}

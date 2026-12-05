<?php

namespace Tests\Feature;

use App\Models\JenisPekerjaan;
use App\Models\Tiket;
use App\Models\WorkOrder;
use App\Services\AlurWorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/** Siklus status work order & tiket yang ditautkan (dasar untuk draf laporan otomatis C4). */
class AlurWorkOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        session(['user_id' => 701, 'user_name' => 'Teknisi Uji', 'user_role' => 'staff']);
    }

    private function wo(): WorkOrder
    {
        return WorkOrder::create([
            'nomor' => 'WO-U' . random_int(100000, 999999),
            'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'tanpa', 'deskripsi' => 'uji alur', 'status' => 'baru',
        ]);
    }

    private function tiket(WorkOrder $wo): Tiket
    {
        return Tiket::create(['nomor' => 'TKT-U' . random_int(100000, 999999), 'kanal' => 'telepon', 'kategori' => 'mati', 'keluhan' => 'uji',
            'status' => 'diproses', 'work_order_id' => $wo->id]);
    }

    public function test_ambil_mulai_tunda_lanjut_selesai(): void
    {
        $wo = $this->wo();
        $tiket = $this->tiket($wo);

        AlurWorkOrder::ambil($wo, 701);
        $this->assertSame('ditugaskan', $wo->fresh()->status);

        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');
        $mulai = $wo->fresh()->mulai_at;
        $this->assertNotNull($mulai);

        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'tunda', 'menunggu material');
        $this->assertSame('tertunda', $wo->fresh()->status);

        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');
        $this->assertEquals($mulai, $wo->fresh()->mulai_at, 'mulai_at tetap waktu mulai pertama');

        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'selesai', 'kabel diganti');
        $akhir = $wo->fresh();
        $this->assertSame('selesai', $akhir->status);
        $this->assertNotNull($akhir->selesai_at);
        $this->assertSame('kabel diganti', $akhir->catatan_teknisi);
        $this->assertSame('selesai', $tiket->fresh()->status, 'tiket tertaut ikut selesai');
        // C4: saklar draf otomatis aktif (bawaan) → setelah 'selesai' tercatat 'laporan' (draf dibuat)
        $this->assertSame(['ambil', 'mulai', 'tunda', 'mulai', 'selesai', 'laporan'], $akhir->log()->orderBy('id')->pluck('aksi')->all());
    }

    public function test_selesai_wajib_catatan(): void
    {
        $wo = $this->wo();
        AlurWorkOrder::ambil($wo, 701);
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');

        $this->expectException(InvalidArgumentException::class);
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'selesai', '');
    }

    public function test_tidak_bisa_diambil_dua_kali(): void
    {
        $wo = $this->wo();
        AlurWorkOrder::ambil($wo, 701);

        $this->expectException(InvalidArgumentException::class);
        AlurWorkOrder::ambil($wo->fresh(), 702);
    }

    public function test_batal_membuka_kembali_tiket(): void
    {
        $wo = $this->wo();
        $tiket = $this->tiket($wo);
        AlurWorkOrder::batalkan($wo, 'pelanggan membatalkan');

        $this->assertSame('dibatalkan', $wo->fresh()->status);
        $this->assertSame('terbuka', $tiket->fresh()->status);
        $this->assertNull($tiket->fresh()->work_order_id);
    }
}

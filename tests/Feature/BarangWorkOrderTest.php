<?php

namespace Tests\Feature;

use App\Models\JenisPekerjaan;
use App\Models\LaporanKerja;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderBarang;
use App\Services\AlurWorkOrder;
use App\Services\BarangWorkOrder;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Barang dicatat selama WO dikerjakan, lalu ikut ke draf laporan (DOKUMENTASI §10.8). */
class BarangWorkOrderTest extends TestCase
{
    use RefreshDatabase;

    private const PIC = 731;
    private const REKAN = 732;
    private const LUAR = 733;

    protected function setUp(): void
    {
        parent::setUp();
        $daftar = fn () => Http::response([['id' => 5, 'nama_barang' => 'Kabel Uji'], ['id' => 9, 'nama_barang' => 'Konektor Uji']], 200);
        $this->palsukanApi(['/api/get-barang' => $daftar]);
        PengaturanTagihan::resetCache();
        foreach ([self::PIC, self::REKAN, self::LUAR] as $id) {
            User::forceCreate(['id' => $id, 'name' => "U{$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => 'staff']);
        }
    }

    protected function tearDown(): void
    {
        PengaturanTagihan::resetCache();
        parent::tearDown();
    }

    private function nyalakan(array $lain = []): void
    {
        PengaturanTagihan::simpan([BarangWorkOrder::SAKLAR => '1'] + $lain);
    }

    /** WO sedang dikerjakan oleh PIC + rekan. */
    private function wo(): WorkOrder
    {
        $wo = WorkOrder::create(['nomor' => 'WO-B' . random_int(100000, 999999), 'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'internet mati', 'alamat' => 'Desa Uji', 'status' => 'baru']);
        $this->masuk(self::PIC, 'staff');
        AlurWorkOrder::ambil($wo, self::PIC);
        AlurWorkOrder::gabung($wo->fresh(), self::REKAN);
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');

        return $wo->fresh();
    }

    private function catat(int $siapa, WorkOrder $wo, array $isi)
    {
        return $this->masuk($siapa, 'staff')->post("/tugas/{$wo->id}/barang", $isi);
    }

    private function selesai(WorkOrder $wo, array $lain = [])
    {
        return $this->masuk(self::PIC, 'staff')->post("/tugas/{$wo->id}/aksi", ['aksi' => 'selesai', 'catatan' => 'konektor diganti'] + $lain);
    }

    public function test_bawaan_mati_alur_seperti_dulu(): void
    {
        $this->assertSame('0', PengaturanTagihan::DEFAULTS[BarangWorkOrder::SAKLAR]);
        $wo = $this->wo();
        $this->masuk(self::PIC, 'staff')->get("/tugas/{$wo->id}")->assertOk()->assertDontSee('Catat barang')->assertDontSee('id="modalTanpaBarang"', false);
        $this->get("/tugas/{$wo->id}/barang")->assertNotFound();
        $this->catat(self::PIC, $wo, ['barang_ids' => ['5'], 'jumlah' => ['2']])->assertNotFound();

        $this->selesai($wo)->assertSessionHas('success');
        $this->assertSame('selesai', $wo->fresh()->status);
        $this->assertSame('null', LaporanKerja::findOrFail($wo->fresh()->laporan_kerja_id)->barang);
    }

    public function test_barang_tim_masuk_ke_draf_atas_nama_masing_masing(): void
    {
        $this->nyalakan();
        $wo = $this->wo();
        $this->masuk(self::PIC, 'staff')->get("/tugas/{$wo->id}/barang")->assertOk()->assertSee('Kabel Uji');
        $this->catat(self::PIC, $wo, ['barang_ids' => ['5'], 'jumlah' => ['2']])->assertSessionHas('success');
        $this->catat(self::PIC, $wo, ['barang_ids' => ['5'], 'jumlah' => ['3']]); // simpan ulang mengganti, bukan menambah
        $this->catat(self::REKAN, $wo, ['barang_ids' => ['9'], 'jumlah' => ['1'], 'barang_kembali_ids' => ['5'], 'jumlah_kembali' => ['1']]);
        $this->assertSame(2, WorkOrderBarang::count());
        $this->get("/tugas/{$wo->id}")->assertSee('Kabel Uji')->assertSee('Konektor Uji');

        $this->selesai($wo)->assertSessionHas('success');
        $l = LaporanKerja::findOrFail($wo->fresh()->laporan_kerja_id);
        $this->assertEquals([['id' => '5', 'jumlah' => 3], ['id' => '9', 'jumlah' => 1, 'user_id' => (string) self::REKAN]], json_decode($l->barang, true));
        $this->assertEquals([['id' => '5', 'jumlah' => 1, 'user_id' => (string) self::REKAN]], json_decode($l->barang_kembali, true));
        $this->assertSame('draft', $l->status);
        $this->assertEmpty(array_filter($this->kirimanGudang, fn ($k) => $k[0] !== 'GET'), 'stok Gudang tidak disentuh');
    }

    public function test_selesai_tanpa_barang_perlu_konfirmasi(): void
    {
        $this->nyalakan();
        $wo = $this->wo();
        $this->masuk(self::PIC, 'staff')->get("/tugas/{$wo->id}")->assertOk()->assertSee('id="modalTanpaBarang"', false);
        $this->selesai($wo)->assertSessionHas('error');
        $this->assertSame('dikerjakan', $wo->fresh()->status);

        $this->selesai($wo, ['tanpa_barang' => '1'])->assertSessionHas('success');
        $this->assertSame('selesai', $wo->fresh()->status);
        $this->assertSame(1, $wo->log()->where('aksi', 'barang')->where('catatan', 'like', 'Tidak pakai barang%')->count());
    }

    public function test_hanya_tim_dan_hanya_selama_wo_berjalan(): void
    {
        $this->nyalakan();
        $wo = $this->wo();
        $this->catat(self::LUAR, $wo, ['barang_ids' => ['5'], 'jumlah' => ['1']])->assertNotFound();
        $this->catat(self::PIC, $wo, ['barang_ids' => ['5'], 'jumlah' => ['0']])->assertSessionHasErrors('jumlah.0');
        $this->selesai($wo, ['tanpa_barang' => '1']);
        $this->catat(self::REKAN, $wo, ['barang_ids' => ['5'], 'jumlah' => ['1']])->assertSessionHas('error');
        $this->assertSame(0, WorkOrderBarang::count());
    }

    public function test_mengosongkan_barang_membuat_pertanyaan_muncul_lagi(): void
    {
        $this->nyalakan();
        $wo = $this->wo();
        $this->catat(self::PIC, $wo, ['barang_ids' => ['5'], 'jumlah' => ['1']]);
        $this->assertTrue(BarangWorkOrder::sudahDicatat($wo));
        $log = $wo->log()->where('aksi', 'barang')->count();
        $this->catat(self::PIC, $wo, ['barang_ids' => ['5'], 'jumlah' => ['1']]); // tanpa perubahan: riwayat tidak bertambah
        $this->assertSame($log, $wo->log()->where('aksi', 'barang')->count());
        $this->catat(self::PIC, $wo, []);
        $this->assertFalse(BarangWorkOrder::sudahDicatat($wo));
        $this->assertNull($wo->log()->where('aksi', 'barang')->first()->ke_status, 'tidak mengulang hitungan waktu TutupOtomatis');
    }

    public function test_draf_otomatis_mati_barang_terisi_di_form_laporan(): void
    {
        $this->nyalakan(['laporan_draf_otomatis_wo' => '0']);
        $wo = $this->wo();
        $this->catat(self::REKAN, $wo, ['barang_ids' => ['9'], 'jumlah' => ['4']]);
        $this->selesai($wo)->assertSessionHas('success');
        $this->assertNull($wo->fresh()->laporan_kerja_id);
        $this->masuk(self::PIC, 'staff')->get('/laporan/create?wo=' . $wo->id)->assertOk()
            ->assertSee('<tr data-barang-id="9"', false)->assertSee('name="barang_oleh[]" value="' . self::REKAN . '"', false);
    }

    public function test_gudang_tidak_bisa_dibuka_tidak_menghapus_catatan(): void
    {
        $this->nyalakan();
        $wo = $this->wo();
        $this->catat(self::PIC, $wo, ['barang_ids' => ['5'], 'jumlah' => ['2']]);
        $this->palsukanApi(['/api/get-barang' => fn () => Http::response('rusak', 500)]);
        $this->masuk(self::PIC, 'staff')->get("/tugas/{$wo->id}/barang")->assertRedirect("/tugas/{$wo->id}")->assertSessionHas('error');
        $this->get("/tugas/{$wo->id}")->assertOk()->assertSee('Kabel Uji');
        // simpan saat Gudang bermasalah: nama lama dipertahankan
        $this->catat(self::PIC, $wo, ['barang_ids' => ['5'], 'jumlah' => ['6']])->assertSessionHas('success');
        $this->assertSame('Kabel Uji', WorkOrderBarang::first()->barang[0]['nama']);
    }
}

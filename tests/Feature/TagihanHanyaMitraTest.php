<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use App\Models\Tagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Revisi setelah C6: nominal tagihan tidak tampil di card approval (hanya lewat tombol Tagihan),
 * laporan non-mitra tidak menampilkan apa pun tentang tagihan, dan centang Mobil sudah tidak ada.
 */
class TagihanHanyaMitraTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        $this->penggunaGudang[501] = ['name' => 'Teknisi A', 'role' => 'staff'];
    }

    private function laporan(array $isi = []): LaporanKerja
    {
        return LaporanKerja::create($isi + [
            'user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '12:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji', 'alamat_kegiatan' => 'Jl. Uji', 'status' => 'pending',
        ]);
    }

    public function test_card_approval_tanpa_nominal_tagihan_dan_tanpa_centang_mobil(): void
    {
        $mitra = $this->laporan(['jenis_kegiatan' => 'mitra', 'customer_id' => 7]);
        $biasa = $this->laporan();

        // antrean dipisah per kelompok: periksa kedua tab
        $this->masuk(1, 'superadmin', 'Super');
        $html = $this->get('/laporan-admin/create?kelompok=mitra')->assertOk()->getContent()
            . $this->get('/laporan-admin/create?kelompok=biasa')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-live-tagihan', $html, 'ringkasan tagihan tidak lagi di card');
        $this->assertStringNotContainsString('name="mobil"', $html);
        // centang Transport non-mitra tetap ada: penanda kegiatan di luar area untuk filter "Kegiatan Keluar"
        $this->assertSame(1, substr_count($html, '<input type="checkbox" name="transport">'));
        $this->assertStringContainsString('data-pratinjau-tagihan="' . route('laporan-admin.pratinjau', $mitra->id) . '"', $html);
        $this->assertStringNotContainsString('data-pratinjau-tagihan="' . route('laporan-admin.pratinjau', $biasa->id) . '"', $html);
    }

    public function test_pratinjau_tagihan_non_mitra_ditolak(): void
    {
        $l = $this->laporan();
        $this->masuk(1, 'superadmin', 'Super')->get(route('laporan-admin.pratinjau', $l->id))
            ->assertOk()->assertJson(['ok' => false, 'total' => 0]);
    }

    public function test_ubah_tagihan_hanya_untuk_laporan_mitra(): void
    {
        $mitra = $this->laporan(['jenis_kegiatan' => 'mitra', 'customer_id' => 7, 'status' => 'selesai', 'diskon' => 10]);
        Tagihan::create(['laporan_id' => $mitra->id, 'nama_biaya' => 'Biaya Kerja (10% Off)', 'total_biaya' => 90000]);
        $biasa = $this->laporan(['status' => 'selesai']);
        Tagihan::create(['laporan_id' => $biasa->id, 'nama_biaya' => 'Biaya Kerja', 'total_biaya' => 50000]);

        $this->masuk(1, 'superadmin', 'Super')->get(route('tagihan-laporan.edit', $biasa->id))
            ->assertRedirect(route('laporan-admin.index'))->assertSessionHas('error');
        $this->masuk(1, 'superadmin', 'Super')->put(route('tagihan-laporan.update', $biasa->id), ['baris' => [['id' => 1, 'nama_biaya' => 'x', 'total_biaya' => 1]]])
            ->assertRedirect(route('laporan-admin.index'));
        $this->assertSame(50000.0, (float) Tagihan::where('laporan_id', $biasa->id)->value('total_biaya'));

        $this->masuk(1, 'superadmin', 'Super')->get(route('tagihan-laporan.edit', $mitra->id))->assertOk()
            ->assertSee('id="persen-bantu"', false)->assertSee('dataset.asli', false);

        $index = $this->masuk(1, 'superadmin', 'Super')->get(route('laporan-admin.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('tagihan-laporan.edit', $mitra->id), $index);
        $this->assertStringNotContainsString(route('tagihan-laporan.edit', $biasa->id), $index);
    }

    public function test_accept_non_mitra_tetap_seperti_dulu(): void
    {
        // rumus tidak diubah: baris tagihan non-mitra tetap dibuat saat Accept (hanya tidak ditampilkan)
        $item = DB::table('item_gaji')->insertGetId(['nama' => 'Gaji pokok', 'jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1]);
        DB::table('gaji_detail_default')->insert(['teknisi_id' => 501, 'item_gaji_id' => $item, 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => 1]);
        $l = $this->laporan();

        $this->masuk(1, 'admin')->put('/laporan-admin/' . $l->id, ['status' => 'selesai'])->assertSessionHas('success');
        $this->assertSame('selesai', $l->fresh()->status);
        $this->assertSame(['Biaya Kerja'], Tagihan::where('laporan_id', $l->id)->pluck('nama_biaya')->all());
    }

    public function test_centang_transport_non_mitra_masuk_filter_kegiatan_keluar(): void
    {
        $item = DB::table('item_gaji')->insertGetId(['nama' => 'Gaji pokok', 'jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1]);
        DB::table('gaji_detail_default')->insert(['teknisi_id' => 501, 'item_gaji_id' => $item, 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => 1]);
        $keluar = $this->laporan(['keterangan_kegiatan' => 'kegiatan luar area']);
        $dalam = $this->laporan(['keterangan_kegiatan' => 'kegiatan dalam area']);

        $this->masuk(1, 'admin')->put('/laporan-admin/' . $keluar->id, ['status' => 'selesai', 'transport' => 'on'])->assertSessionHas('success');
        $this->masuk(1, 'admin')->put('/laporan-admin/' . $dalam->id, ['status' => 'selesai'])->assertSessionHas('success');

        $this->assertTrue(Tagihan::where('laporan_id', $keluar->id)->where('nama_biaya', 'like', '%Biaya Transport%')->exists());
        $this->masuk(1, 'superadmin', 'Super')->get(route('laporan-admin.index', ['filter' => 'transport']))->assertOk()
            ->assertSee('kegiatan luar area')->assertDontSee('kegiatan dalam area');
    }
}

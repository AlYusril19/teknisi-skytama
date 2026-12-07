<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use App\Models\Tagihan;
use App\Models\Teknisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bug: tautan "Laporan #" di work order / aduan membuka /laporan-admin/{id} yang hanya JSON mentah
 * (ikut email, no. HP, tanggal lahir, alamat pembuat). Sekarang browser mendapat halaman detail,
 * modal Riwayat Laporan tetap mendapat JSON tanpa data pribadi.
 */
class LaporanDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        $this->penggunaGudang[22] = ['name' => 'Rifaldi', 'role' => 'staff'];
        $this->penggunaGudang[23] = ['name' => 'Helper C', 'role' => 'magang'];
    }

    private function laporan(array $isi = []): LaporanKerja
    {
        return LaporanKerja::create($isi + [
            'user_id' => 22, 'tanggal_kegiatan' => '2026-12-07', 'jam_mulai' => '12:15:00', 'jam_selesai' => '16:10:00',
            'jenis_kegiatan' => 'project', 'keterangan_kegiatan' => "Relokasi kabel\nSplicing 12c", 'alamat_kegiatan' => 'GGCM Leminggir',
            'status' => 'pending',
        ]);
    }

    public function test_browser_mendapat_halaman_detail_tanpa_data_pribadi(): void
    {
        $l = $this->laporan();
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 23, 'helper' => true]);

        $res = $this->masuk(1, 'superadmin', 'Super')->get(route('laporan-admin.show', $l->id))->assertOk();

        $res->assertHeader('content-type', 'text/html; charset=UTF-8')
            ->assertSee('data-laporan-detail="' . $l->id . '"', false)
            ->assertSee('Relokasi kabel')->assertSee('GGCM Leminggir')
            ->assertSee('Rifaldi')->assertSee('Helper C')
            ->assertSee('Buka antrean approval')
            ->assertDontSee('u22@uji.test')->assertDontSee('id_telegram');
    }

    public function test_modal_riwayat_tetap_json_tanpa_data_pribadi(): void
    {
        $l = $this->laporan(['status' => 'selesai']);

        $json = $this->masuk(1, 'superadmin', 'Super')->getJson(route('laporan-admin.show', $l->id))->assertOk()
            ->assertJsonStructure(['laporan', 'barangKeluarView', 'barangKembaliView', 'galeri', 'tagihan'])->json();

        $this->assertSame(['id' => 22, 'name' => 'Rifaldi'], $json['laporan']['user']);
    }

    public function test_tagihan_hanya_tampil_untuk_laporan_mitra(): void
    {
        $biasa = $this->laporan(['status' => 'selesai']);
        Tagihan::create(['laporan_id' => $biasa->id, 'nama_biaya' => 'Biaya Kerja', 'total_biaya' => 50000]);
        $mitra = $this->laporan(['status' => 'selesai', 'jenis_kegiatan' => 'mitra', 'customer_id' => 7]);
        Tagihan::create(['laporan_id' => $mitra->id, 'nama_biaya' => 'Biaya Kerja', 'total_biaya' => 90000]);

        $this->masuk(1, 'superadmin', 'Super')->get(route('laporan-admin.show', $biasa->id))->assertOk()->assertDontSee('Rp 50.000');
        $this->masuk(1, 'superadmin', 'Super')->get(route('laporan-admin.show', $mitra->id))->assertOk()->assertSee('Rp 90.000')
            ->assertDontSee('Buka antrean approval');
    }

    public function test_foto_popup_bisa_digeser_tidak_tab_baru(): void
    {
        $l = $this->laporan(['status' => 'selesai']);
        foreach (['a.jpg', 'b.jpg', 'c.jpg'] as $f) {
            \App\Models\Galeri::create(['laporan_id' => $l->id, 'file_path' => 'dokumentasi_foto/' . $f]);
        }

        $html = $this->masuk(1, 'superadmin', 'Super')->get(route('laporan-admin.show', $l->id))->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('#<a[^>]+storage/dokumentasi_foto[^>]*>#', $html, 'foto tidak lagi tautan tab baru');
        $this->assertSame(3, substr_count($html, 'data-galeri-ke="'));
        $this->assertSame(3, substr_count($html, 'class="carousel-item'));
        $this->assertStringContainsString('data-bs-slide="next"', $html);
        $this->assertStringContainsString('1 / 3', $html);
    }

    public function test_laporan_selesai_bisa_didiskusikan_qc(): void
    {
        $l = $this->laporan(['status' => 'selesai']);

        $this->masuk(1, 'superadmin', 'Super')->get(route('laporan-admin.show', $l->id))->assertOk()
            ->assertSee('data-diskusi-laporan', false)->assertSee('data-chat-laporan="' . $l->id . '"', false);
        $this->masuk(1, 'superadmin', 'Super')->get(route('laporan-admin.index'))->assertOk()
            ->assertSee('data-chat-laporan="' . $l->id . '"', false)->assertSee('Komentar / revisi');

        // petugas QC (hanya izin laporan.lihat) bisa menulis catatan revisi di laporan yang sudah disetujui
        $this->masuk(30, 'petugas_qc', 'QC')->postJson('/chat-laporan', ['laporan_id' => $l->id, 'komentar' => 'Foto splicing kurang jelas, mohon revisi'])
            ->assertSuccessful();
        $this->assertSame(1, \App\Models\ChatLaporan::where('laporan_id', $l->id)->count());
        $this->masuk(1, 'superadmin', 'Super')->get(route('laporan-admin.show', $l->id))->assertSee('1 komentar.');
    }
}

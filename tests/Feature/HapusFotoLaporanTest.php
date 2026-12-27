<?php

namespace Tests\Feature;

use App\Models\Galeri;
use App\Models\LaporanKerja;
use App\Models\Teknisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** P0-1: foto laporan hanya bisa dihapus orang yang terlibat, selama laporan masih bisa diedit. */
class HapusFotoLaporanTest extends TestCase
{
    use RefreshDatabase;

    private LaporanKerja $laporan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        Storage::fake('public');
        $this->laporan = LaporanKerja::create([
            'user_id' => 601, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji foto', 'status' => 'draft',
        ]);
        Teknisi::create(['laporan_id' => $this->laporan->id, 'teknisi_id' => 603, 'helper' => false]);
    }

    private function foto(): Galeri
    {
        Storage::disk('public')->put('dokumentasi_foto/uji.jpg', 'x');

        return Galeri::create(['laporan_id' => $this->laporan->id, 'file_path' => 'dokumentasi_foto/uji.jpg']);
    }

    private function hapus(Galeri $g, int $oleh)
    {
        return $this->masuk($oleh, 'staff')->deleteJson('/delete-image/' . $g->id);
    }

    public function test_orang_lain_ditolak(): void
    {
        $g = $this->foto();
        $this->hapus($g, 602)->assertStatus(403);
        $this->assertNotNull(Galeri::find($g->id));
    }

    public function test_rekan_yang_di_tag_ditolak_pembuat_boleh_saat_draft(): void
    {
        $g = $this->foto();
        $this->hapus($g, 603)->assertStatus(403);
        $this->hapus($g, 601)->assertOk()->assertJson(['success' => true]);
        $this->assertNull(Galeri::find($g->id));
        Storage::disk('public')->assertMissing('dokumentasi_foto/uji.jpg');
    }

    public function test_pembuat_ditolak_saat_laporan_sudah_dikirim(): void
    {
        $g = $this->foto();
        $this->laporan->update(['status' => 'pending']);
        $this->hapus($g, 601)->assertStatus(422);
        $this->assertNotNull(Galeri::find($g->id));
    }

    public function test_pembuat_boleh_saat_reject(): void
    {
        $g = $this->foto();
        $this->laporan->update(['status' => 'reject']);
        $this->hapus($g, 601)->assertOk();
        $this->assertNull(Galeri::find($g->id));
    }

    public function test_foto_tidak_ada(): void
    {
        $this->masuk(601, 'staff')->deleteJson('/delete-image/999999')->assertNotFound();
    }
}

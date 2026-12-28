<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use App\Models\User;
use App\Services\IsianLaporan;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Salinan isian form laporan di HP teknisi: saklar, konfigurasi halaman, dan penanda "sudah tersimpan". */
class SimpanIsianLaporanTest extends TestCase
{
    use RefreshDatabase;

    private const ID = 'abcdef1234567890abcdef12';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->palsukanApi();
        PengaturanTagihan::resetCache();
        User::forceCreate(['id' => 501, 'name' => 'Teknisi Uji', 'email' => 'u501@uji.test', 'password' => 'x', 'role' => 'staff']);
    }

    protected function tearDown(): void
    {
        PengaturanTagihan::resetCache();
        parent::tearDown();
    }

    private function isian(array $ubah = []): array
    {
        return $ubah + ['jenis_kegiatan' => 'perbaikan', 'tanggal_kegiatan' => '2026-12-28', 'jam_mulai' => '09:00', 'jam_selesai' => '10:00',
            'keterangan_kegiatan' => 'ganti konektor', 'alamat_kegiatan' => 'Desa Uji', 'status' => 'draft', 'isian_id' => self::ID];
    }

    public function test_bawaan_mati_halaman_seperti_dulu(): void
    {
        $this->assertFalse(IsianLaporan::aktif());
        $this->masuk(501, 'staff')->get('/laporan/create')->assertOk()->assertDontSee('simpan-isian.js', false);
        $this->masuk(501, 'staff')->get('/laporan')->assertOk()->assertDontSee('simpan-isian.js', false);
    }

    public function test_menyala_form_dan_daftar_memuat_skrip(): void
    {
        PengaturanTagihan::simpan([IsianLaporan::SAKLAR => '1']);
        $this->masuk(501, 'staff')->get('/laporan/create')->assertOk()->assertSee('simpan-isian.js', false)->assertSee('"kunci":"baru"', false)->assertSee('"gagal":false', false);
        $this->masuk(501, 'staff')->get('/laporan')->assertOk()->assertSee('id="isian-tertunda"', false);

        $this->post('/laporan', $this->isian())->assertSessionHas('success');
        $id = LaporanKerja::value('id');
        $this->get('/laporan/' . $id . '/edit')->assertOk()->assertSee('"kunci":"laporan-' . $id . '"', false);
    }

    public function test_id_isian_ditandai_hanya_setelah_tersimpan(): void
    {
        PengaturanTagihan::simpan([IsianLaporan::SAKLAR => '1']);
        $this->masuk(501, 'staff');
        // ditolak server: isian belum beres dan halaman diminta memulihkan
        $this->from('/laporan/create')->post('/laporan', $this->isian(['jenis_kegiatan' => 'mitra', 'status' => 'pending']))->assertSessionHasErrors('jenis_pekerjaan_mitra');
        $this->assertSame([], IsianLaporan::beres());
        $this->get('/laporan/create')->assertSee('"gagal":true', false);

        $this->post('/laporan', $this->isian())->assertSessionHas('success');
        $this->assertSame([self::ID], IsianLaporan::beres());
        $this->get('/laporan')->assertSee(self::ID, false);

        $laporan = LaporanKerja::first();
        $this->put('/laporan/' . $laporan->id, $this->isian(['isian_id' => 'zzzz1111yyyy2222', 'status' => 'pending']))->assertSessionHas('success');
        $this->assertSame([self::ID, 'zzzz1111yyyy2222'], IsianLaporan::beres());
    }

    public function test_id_aneh_dan_form_lama_diabaikan(): void
    {
        $this->masuk(501, 'staff')->post('/laporan', $this->isian(['isian_id' => '<script>']))->assertSessionHas('success');
        $this->post('/laporan', array_diff_key($this->isian(), ['isian_id' => 1]))->assertSessionHas('success');
        $this->post('/laporan', $this->isian(['isian_id' => ['x']]))->assertSessionHas('success');
        $this->assertSame([], IsianLaporan::beres());
        $this->assertSame(3, LaporanKerja::count());
    }
}

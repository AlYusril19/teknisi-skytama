<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use App\Models\Teknisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * C1 (K-7): di portal teknisi, laporan hanya bisa dibuka oleh pembuatnya dan rekan yang di-tag / gabung, dan hanya diubah pembuatnya
 * (keputusan owner 26 Des 2026: rekan hanya mengubah jam, tunda, dan barangnya sendiri).
 * Pengecualian (keputusan owner 5 Des 2026): laporan SELESAI seluruh tim tetap bisa dilihat lewat menu History (hanya baca).
 */
class AksesLaporanTeknisiTest extends TestCase
{
    use RefreshDatabase;

    private const PEMBUAT = 801;
    private const REKAN = 802;
    private const LAIN = 803;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
    }

    private function laporan(string $status): LaporanKerja
    {
        $l = LaporanKerja::create([
            'user_id' => self::PEMBUAT, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'isi asli', 'alamat_kegiatan' => 'Jl. Uji', 'status' => $status,
        ]);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => self::REKAN, 'helper' => false]);

        return $l;
    }

    private function lihat(LaporanKerja $l, int $oleh)
    {
        return $this->masuk($oleh, 'staff')->getJson('/laporan/' . $l->id);
    }

    public function test_lihat_detail_pembuat_dan_rekan_boleh(): void
    {
        $l = $this->laporan('pending');
        $this->lihat($l, self::PEMBUAT)->assertOk()->assertJsonPath('laporan.id', $l->id);
        $this->lihat($l, self::REKAN)->assertOk();
    }

    public function test_lihat_detail_orang_lain_ditolak_selama_belum_selesai(): void
    {
        foreach (['draft', 'pending', 'reject'] as $status) {
            $l = $this->laporan($status);
            $this->lihat($l, self::LAIN)->assertForbidden();
        }
    }

    public function test_laporan_selesai_tim_tetap_terbuka_di_history(): void
    {
        $l = $this->laporan('selesai');
        $this->lihat($l, self::LAIN)->assertOk()->assertJsonPath('laporan.id', $l->id);
        $this->masuk(self::LAIN, 'staff')->get('/laporan-all')->assertOk()->assertSee('isi asli');
    }

    public function test_form_edit_orang_lain_ditolak(): void
    {
        $l = $this->laporan('draft');
        $this->masuk(self::LAIN, 'staff')->get('/laporan/' . $l->id . '/edit')
            ->assertRedirect(route('laporan.index'))->assertSessionHas('error');
        $this->masuk(self::REKAN, 'staff')->get('/laporan/' . $l->id . '/edit')->assertRedirect(route('laporan-jam-saya.edit', $l->id));
        $this->masuk(self::PEMBUAT, 'staff')->get('/laporan/' . $l->id . '/edit')->assertOk();
    }

    private function simpanDraf(LaporanKerja $l, int $oleh, string $isi)
    {
        return $this->masuk($oleh, 'staff')->put('/laporan/' . $l->id, [
            'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => $isi, 'alamat_kegiatan' => 'Jl. Uji', 'status' => 'draft',
            'teknisi_ids' => [self::REKAN],
        ]);
    }

    public function test_simpan_orang_lain_ditolak_dan_data_tidak_berubah(): void
    {
        $l = $this->laporan('draft');
        $this->simpanDraf($l, self::LAIN, 'diubah orang lain')->assertRedirect(route('laporan.index'))->assertSessionHas('error');
        $this->assertSame('isi asli', $l->fresh()->keterangan_kegiatan);
        $this->assertSame(1, Teknisi::where('laporan_id', $l->id)->count(), 'tag rekan tidak tersentuh');
    }

    public function test_rekan_tidak_boleh_mengubah_laporan_utama(): void
    {
        $l = $this->laporan('draft');
        $this->simpanDraf($l, self::REKAN, 'dilengkapi rekan')->assertRedirect(route('laporan.index'))->assertSessionHas('error');
        $this->assertSame('isi asli', $l->fresh()->keterangan_kegiatan);
        $this->assertSame('draft', $l->fresh()->status);
    }

    public function test_rekan_tetap_tidak_boleh_mengirim(): void
    {
        $l = $this->laporan('draft');
        $this->masuk(self::REKAN, 'staff')->put('/laporan/' . $l->id, [
            'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'x', 'alamat_kegiatan' => 'Jl. Uji', 'status' => 'pending',
        ])->assertSessionHas('error');
        $this->assertSame('draft', $l->fresh()->status);
    }

    public function test_daftar_laporan_sendiri_tidak_berubah(): void
    {
        $milik = $this->laporan('draft');
        $this->masuk(self::REKAN, 'staff')->get('/laporan')->assertOk()->assertSee('isi asli');
        $this->masuk(self::LAIN, 'staff')->get('/laporan')->assertOk()->assertDontSee('isi asli');
        $this->assertNotNull($milik);
    }
}

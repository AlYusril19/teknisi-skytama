<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use App\Models\MitraLuar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Tampilan Laporan Kegiatan & Riwayat di portal teknisi dirapikan; aturan lama tetap:
 * Edit hanya draft/reject, Hapus hanya pembuat, pencarian & saring lembur sama, detail tetap dari JSON /laporan/{id}.
 */
class LaporanTeknisiTampilanTest extends TestCase
{
    use RefreshDatabase;

    private const TEKNISI = 501;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi(['/api/get-customer' => Http::response([['id' => 7, 'mitra_id' => 700, 'nama' => 'Mitra Satu', 'hp' => '0811']])]);
        $this->penggunaGudang[self::TEKNISI] = ['name' => 'Teknisi A', 'role' => 'staff'];
    }

    private function laporan(string $status, array $isi = []): LaporanKerja
    {
        return LaporanKerja::create($isi + [
            'user_id' => self::TEKNISI, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'kegiatan ' . $status, 'alamat_kegiatan' => 'Jl', 'status' => $status,
        ]);
    }

    public function test_daftar_laporan_saya_ringkasan_saring_dan_aturan_aksi(): void
    {
        $draft = $this->laporan('draft');
        $reject = $this->laporan('reject');
        $pending = $this->laporan('pending');
        $selesai = $this->laporan('selesai', ['jenis_kegiatan' => 'mitra', 'customer_id' => 7]);

        $html = $this->masuk(self::TEKNISI, 'staff')->get('/laporan')->assertOk()
            ->assertSee('Perlu diperbaiki')->assertSee('Menunggu admin')->assertSee('Mitra Satu')
            ->assertSee('kegiatan draft')->assertSee('kegiatan selesai')->getContent();
        // Edit/Perbaiki & Hapus hanya untuk draft & reject
        foreach ([$draft, $reject] as $l) {
            $this->assertStringContainsString(route('laporan.edit', $l->id), $html);
            $this->assertStringContainsString('action="' . route('laporan.destroy', $l->id) . '"', $html);
        }
        foreach ([$pending, $selesai] as $l) {
            $this->assertStringNotContainsString(route('laporan.edit', $l->id), $html);
            $this->assertStringNotContainsString('action="' . route('laporan.destroy', $l->id) . '"', $html);
        }
        $this->assertStringContainsString('data-chat-laporan="' . $reject->id . '"', $html);
        $this->assertStringContainsString('data-chat-laporan="' . $pending->id . '"', $html);
        $this->assertStringNotContainsString('data-chat-laporan="' . $draft->id . '"', $html);
        $this->assertStringContainsString('data-id="' . $selesai->id . '"', $html);

        // saring status (baru) & pencarian lama
        $this->masuk(self::TEKNISI, 'staff')->get('/laporan?status=reject')->assertOk()
            ->assertSee('kegiatan reject')->assertDontSee('kegiatan draft')->assertSee('Tampilkan semua');
        $this->masuk(self::TEKNISI, 'staff')->get('/laporan?search=pending')->assertOk()
            ->assertSee('kegiatan pending')->assertDontSee('kegiatan draft');
        $this->masuk(self::TEKNISI, 'staff')->get('/laporan?status=tidak-ada')->assertOk()->assertSee('kegiatan draft');

        // laporan rekan yang men-tag: hanya "Jam & barang saya"; Edit & Hapus hanya pembuat
        $this->penggunaGudang[502] = ['name' => 'Teknisi B', 'role' => 'staff'];
        $draft->teknisi()->create(['teknisi_id' => 502]);
        $html = $this->masuk(502, 'staff')->get('/laporan')->assertOk()->getContent();
        $this->assertStringContainsString(route('laporan-jam-saya.edit', $draft->id), $html);
        $this->assertStringNotContainsString(route('laporan.edit', $draft->id), $html);
        $this->assertStringNotContainsString('action="' . route('laporan.destroy', $draft->id) . '"', $html);
    }

    public function test_riwayat_dan_detail_laporan(): void
    {
        $mitra = MitraLuar::cariAtauBuat('Pak Budi', '081234567890');
        $l = $this->laporan('selesai', ['jenis_kegiatan' => 'mitra', 'mitra_luar_id' => $mitra->id, 'jam_selesai' => '18:00:00']);
        $this->laporan('draft');

        $this->masuk(502, 'staff')->get('/laporan-all')->assertOk()
            ->assertSee('Riwayat Laporan')->assertSee('kegiatan selesai')->assertDontSee('kegiatan draft')
            ->assertSee('Lembur')->assertSee('data-id="' . $l->id . '"', false);

        $this->masuk(self::TEKNISI, 'staff')->getJson('/laporan/' . $l->id)->assertOk()
            ->assertJsonPath('laporan.mitra', 'Pak Budi')->assertJsonPath('laporan.status', 'selesai');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Peran;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pengaturan Umum: saklar non-tagihan dipisah dari Pengaturan Tagihan, izin & nilai tidak berubah. */
class PengaturanUmumTest extends TestCase
{
    use RefreshDatabase;

    private const SAKLAR = ['beranda_kerja_awal', 'menu_modul', 'laporan_draf_otomatis_wo', 'laporan_wajib_wo', 'simpan_isian_laporan', 'catat_barang_wo', 'wo_proses_break', 'fsm_wajib_pelanggan_billing', 'pembayaran_perlu_persetujuan', 'gaji_perlu_persetujuan'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        PengaturanTagihan::resetCache();
    }

    public function test_isi_kedua_halaman_terpisah(): void
    {
        $umum = $this->masuk(1, 'superadmin')->get('/pengaturan-umum')->assertOk()->getContent();
        $tagihan = $this->masuk(1, 'superadmin')->get('/pengaturan-tagihan')->assertOk()->getContent();
        foreach (self::SAKLAR as $k) {
            $this->assertStringContainsString('name="' . $k . '"', $umum);
            $this->assertStringNotContainsString('name="' . $k . '"', $tagihan);
        }
        foreach (['tagihan_baru_aktif', 'pembagi_jam', 'mitra_luar_transport', 'invoice_logo_file'] as $k) {
            $this->assertStringContainsString('name="' . $k . '"', $tagihan);
            $this->assertStringNotContainsString('name="' . $k . '"', $umum);
        }
    }

    public function test_simpan_hanya_mengubah_saklar_umum(): void
    {
        PengaturanTagihan::simpan(['markup_persen' => '12', 'tagihan_baru_aktif' => '1']);
        $balik = [];
        foreach (self::SAKLAR as $k) {
            $balik[$k] = PengaturanTagihan::get($k) === '1' ? '0' : '1';
        }
        $this->masuk(1, 'superadmin')->put('/pengaturan-umum', $balik + ['markup_persen' => '99'])->assertSessionHas('success');
        PengaturanTagihan::resetCache();
        foreach ($balik as $k => $nilai) {
            $this->assertSame($nilai, PengaturanTagihan::get($k), $k);
        }
        $this->assertSame('12', PengaturanTagihan::get('markup_persen'));
        $this->assertSame('1', PengaturanTagihan::get('tagihan_baru_aktif'));
    }

    public function test_izin_sama_dan_saklar_persetujuan_tetap_terbatas(): void
    {
        $this->masuk(2, 'gm')->get('/pengaturan-umum')->assertRedirect();
        $this->masuk(2, 'gm')->put('/pengaturan-umum', ['menu_modul' => '1'])->assertForbidden();

        Peran::create(['kode' => 'uji_atur', 'nama' => 'Uji atur', 'portal' => 'admin', 'izin' => ['pengaturan_tagihan']]);
        $this->masuk(3, 'uji_atur')->get('/pengaturan-umum')->assertOk()->assertSee('name="menu_modul"', false)
            ->assertDontSee('name="pembayaran_perlu_persetujuan"', false)->assertDontSee('name="gaji_perlu_persetujuan"', false);
        $this->masuk(3, 'uji_atur')->put('/pengaturan-umum', ['pembayaran_perlu_persetujuan' => '1', 'gaji_perlu_persetujuan' => '1']);
        PengaturanTagihan::resetCache();
        $this->assertSame('0', PengaturanTagihan::get('pembayaran_perlu_persetujuan'));
        $this->assertSame('0', PengaturanTagihan::get('gaji_perlu_persetujuan'));
    }
}

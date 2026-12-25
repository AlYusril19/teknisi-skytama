<?php

namespace Tests\Feature;

use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tampilan baru (saklar tampilan_baru): sidebar bisa diciutkan, navbar menempel, kartu & grafik gaya baru. */
class TampilanBaruTest extends TestCase
{
    use RefreshDatabase;

    private const PORTAL = [[1, 'superadmin', '/admin'], [501, 'staff', '/laporan'], [70, 'mitra', '/mitra']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
    }

    public function test_bawaan_mati_tidak_mengubah_halaman(): void
    {
        foreach (self::PORTAL as [$id, $role, $url]) {
            $h = $this->masuk($id, $role)->get($url)->assertOk()->getContent();
            foreach (['data-gaya', 'tampilan-baru.', 'sisiTombol', 'class="dash-sambut', 'nav-item dropdown pintasan'] as $jejak) {
                $this->assertStringNotContainsString($jejak, $h, "$url: $jejak");
            }
        }
    }

    public function test_saklar_menyala_berlaku_di_semua_portal(): void
    {
        PengaturanTagihan::simpan(['tampilan_baru' => '1']);
        foreach (self::PORTAL as [$id, $role, $url]) {
            $this->masuk($id, $role)->get($url)->assertOk()
                ->assertSee('data-gaya="baru"', false)->assertSee('css/tampilan-baru.css', false)->assertSee('id="sisiTombol"', false)
                ->assertDontSee('css/tema.css?', false)       // tema pengguna tetap punya saklar sendiri
                ->assertDontSee('data-tema-mode', false);
        }
    }

    public function test_tema_pengguna_dan_tampilan_baru_bisa_bersamaan(): void
    {
        PengaturanTagihan::simpan(['tampilan_baru' => '1', 'tema_pengguna' => '1']);
        $this->masuk(1, 'superadmin')->putJson('/tema', ['tema' => 'gelap'])->assertOk();
        $h = $this->masuk(1, 'superadmin')->get('/admin')->assertOk()->assertSee('data-gaya="baru"', false)
            ->assertSee('data-tema="gelap"', false)->assertSee('data-tema-mode="terang"', false)->getContent();
        $this->assertLessThan(strpos($h, 'id="temaCss"'), strpos($h, 'css/tampilan-baru.css'), 'tema harus dimuat setelah tampilan baru');
    }

    public function test_pintasan_mengikuti_izin(): void
    {
        PengaturanTagihan::simpan(['tampilan_baru' => '1']);
        $this->masuk(1, 'superadmin')->get('/admin')->assertSee('Buat work order')->assertSee('Konfirmasi transfer');
        $this->masuk(501, 'staff')->get('/laporan')->assertDontSee('nav-item dropdown pintasan', false);
    }

    public function test_saklar_disimpan_dari_pengaturan_umum(): void
    {
        $this->masuk(1, 'superadmin')->put('/pengaturan-umum', ['tampilan_baru' => '1'])->assertRedirect();
        $this->assertSame('1', PengaturanTagihan::get('tampilan_baru'));
        $this->masuk(501, 'staff')->put('/pengaturan-umum', ['tampilan_baru' => '0']);
        $this->assertSame('1', PengaturanTagihan::get('tampilan_baru'));
    }

    public function test_semua_aturan_css_hanya_berlaku_bila_saklar_menyala(): void
    {
        $css = preg_replace('#/\*.*?\*/#s', '', file_get_contents(public_path('css/tampilan-baru.css')));
        preg_match_all('/(?:^|[{}])\s*([^{}@;]+)\{/', $css, $m);
        foreach ($m[1] as $selektor) {
            // kelas milik fitur ini sendiri tidak ada di HTML bila saklar mati
            $this->assertMatchesRegularExpression('/^\s*(html\[data-gaya=baru\]|\.pintasan|\.sisi-tombol)/', $selektor);
        }
        $this->assertGreaterThan(80, count($m[1]));
    }
}

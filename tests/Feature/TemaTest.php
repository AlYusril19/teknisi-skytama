<?php

namespace Tests\Feature;

use App\Services\PengaturanTagihan;
use App\Services\Tema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Tema tampilan per pengguna di balik saklar tema_pengguna. */
class TemaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        PengaturanTagihan::resetCache();
    }

    private function saklar(bool $nyala): void
    {
        PengaturanTagihan::simpan([Tema::SAKLAR => $nyala ? '1' : '0']);
    }

    public function test_bawaan_mati_dan_tidak_mengubah_halaman(): void
    {
        $this->assertFalse(Tema::aktif());
        DB::table('tema_pengguna')->insert(['user_id' => 1, 'isi' => json_encode(['tema' => 'gelap'])]);
        $this->masuk(1, 'superadmin')->get('/beranda-kerja')->assertOk()->assertDontSee('temaPanel', false)->assertDontSee('css/tema.css', false)->assertDontSee('data-sisi', false);
        $this->masuk(1, 'superadmin')->putJson('/tema', ['tema' => 'gelap'])->assertNotFound();
    }

    public function test_semua_portal_bisa_mengatur_dan_hanya_untuk_dirinya(): void
    {
        $this->saklar(true);
        foreach ([[1, 'superadmin', '/beranda-kerja'], [501, 'staff', '/teknisi'], [70, 'mitra', '/mitra']] as [$id, $role, $url]) {
            // belum memilih: panel ada, CSS tambahan tidak dimuat
            $this->masuk($id, $role)->get($url)->assertOk()->assertSee('id="temaPanel"', false)->assertDontSee('id="temaCss"', false)->assertDontSee('data-sisi=', false);
            $this->masuk($id, $role)->putJson('/tema', ['tema' => 'gelap'])->assertOk()->assertJsonPath('isi.tema', 'gelap');
            $this->masuk($id, $role)->putJson('/tema', ['warna' => '#0F8A5F'])->assertOk()->assertJsonPath('isi', ['tema' => 'gelap', 'warna' => '#0f8a5f'] + Tema::BAWAAN);
            $this->masuk($id, $role)->get($url)->assertOk()->assertSee('id="temaCss"', false)->assertSee('data-tema="gelap"', false)->assertSee('--tm-u:15,138,95;', false);
        }
        $this->assertSame(3, DB::table('tema_pengguna')->count());
        $this->masuk(2, 'superadmin')->get('/beranda-kerja')->assertOk()->assertDontSee('id="temaCss"', false);

        // kembali ke bawaan
        $this->masuk(1, 'superadmin')->putJson('/tema', ['bawaan' => true])->assertOk()->assertJsonPath('isi', Tema::BAWAAN);
        $this->masuk(1, 'superadmin')->get('/beranda-kerja')->assertDontSee('id="temaCss"', false);
        $this->assertSame(2, DB::table('tema_pengguna')->count());
    }

    public function test_panel_dan_pilihan_tata_letak(): void
    {
        $this->saklar(true);
        // pilihan yang hanya bekerja di tampilan baru tidak ditawarkan di tampilan lama
        $this->masuk(1, 'superadmin')->get('/beranda-kerja')->assertOk()->assertSee('class="tema-tombol"', false)
            ->assertSee('name="kulit"', false)->assertSee('name="isi"', false)->assertDontSee('name="menu"', false)->assertDontSee('name="bar"', false);
        PengaturanTagihan::simpan([Tema::SAKLAR_GAYA => '1']);
        $this->get('/beranda-kerja')->assertSee('name="menu"', false)->assertSee('name="bar"', false);

        $this->putJson('/tema', ['kulit' => 'garis', 'bar' => 'sembunyi', 'isi' => 'lebar', 'sisi' => 'gelap'])->assertOk();
        $this->get('/beranda-kerja')->assertSee('data-kulit="garis" data-sisi="gelap" data-bar="sembunyi" data-isi="lebar"', false);
    }

    public function test_nilai_asing_ditolak(): void
    {
        $this->saklar(true);
        foreach ([['tema' => 'neon'], ['warna' => 'red;}'], ['warna' => '#fff'], ['bar' => ['a']], ['kulit' => 'x'], ['isi' => 'x']] as $isi) {
            $this->masuk(1, 'superadmin')->putJson('/tema', $isi)->assertStatus(422);
        }
        // isi tabel rusak: kembali ke bawaan, bukan error
        DB::table('tema_pengguna')->insert(['user_id' => 1, 'isi' => '{"tema":"\"><script>","warna":5']);
        $this->masuk(1, 'superadmin')->get('/beranda-kerja')->assertOk()->assertDontSee('id="temaCss"', false);
    }

    public function test_warna_apa_pun_tetap_terbaca(): void
    {
        foreach (array_merge(array_keys(Tema::WARNA), ['#ffffff', '#000000', '#ffff00', '#00ff00', '#ff0000', '#c0c0c0', '#0000ff']) as $hex) {
            $t = Tema::turunan($hex);
            $this->assertGreaterThanOrEqual(3.0, Tema::kontras($t['u'], [255, 255, 255]), $hex);
            $this->assertGreaterThanOrEqual(4.0, Tema::kontras($t['ut'], [255, 255, 255]), $hex);
            $this->assertGreaterThanOrEqual(5.5, Tema::kontras($t['utg'], [43, 47, 66]), $hex);
        }
        $this->assertSame([105, 108, 255], Tema::turunan(Tema::BAWAAN['warna'])['u']); // ungu bawaan tidak bergeser
    }

    public function test_tabel_belum_ada_halaman_tetap_jalan(): void
    {
        $this->saklar(true);
        DB::shouldReceive('table')->with('tema_pengguna')->andThrow(new \RuntimeException('tidak ada tabel'));
        $this->assertSame(Tema::BAWAAN, Tema::milik(1));
    }

    public function test_saklar_diatur_dari_pengaturan_umum(): void
    {
        $this->masuk(1, 'superadmin')->get('/pengaturan-umum')->assertOk()->assertSee('name="tema_pengguna"', false);
        $this->put('/pengaturan-umum', ['tema_pengguna' => '1'])->assertSessionHas('success');
        PengaturanTagihan::resetCache();
        $this->assertTrue(Tema::aktif());
    }

    public function test_css_tema_punya_warna_bawaan(): void
    {
        // panel dibuka oleh pengguna tanpa pilihan: tema.css dimuat sebelum ada atribut di <html>
        $css = file_get_contents(public_path('css/tema.css'));
        foreach (Tema::turunan(Tema::BAWAAN['warna']) as $nama => $rgb) {
            $this->assertMatchesRegularExpression('/html\s*\{[^}]*--tm-' . $nama . ':\s*(rgb\()?' . implode(',\s*', $rgb) . '/', $css, $nama);
        }
    }

    public function test_css_tema_sesuai_dengan_sumbernya(): void
    {
        // CSS Sneat/aplikasi diubah tanpa `php artisan tema:css` = mode gelap tertinggal
        $css = public_path('css/tema.css');
        $lama = file_get_contents($css);
        try {
            $this->artisan('tema:css')->assertSuccessful();
            $this->assertSame(md5($lama), md5(file_get_contents($css)), 'jalankan: php artisan tema:css');
        } finally {
            file_put_contents($css, $lama);
        }
    }
}

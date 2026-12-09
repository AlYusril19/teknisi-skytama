<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Portal teknisi menampilkan ajakan mengaktifkan lokasi (banner + jendela izin); panel admin tidak. */
class IzinLokasiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
    }

    public function test_portal_teknisi_memuat_ajakan_lokasi(): void
    {
        foreach (['staff' => 501, 'magang' => 601] as $role => $id) {
            $this->masuk($id, $role)->get(route('jadwal-saya.index'))->assertOk()
                ->assertSee('data-izin-lokasi', false)
                ->assertSee('id="izinLokasiModal"', false)
                ->assertSee('navigator.geolocation.getCurrentPosition', false)
                ->assertSee('Izinkan lokasi');
        }
    }

    public function test_panel_admin_tanpa_ajakan_lokasi(): void
    {
        $this->masuk(1, 'superadmin')->get(route('jadwal-kerja.index'))->assertOk()
            ->assertDontSee('id="izinLokasiModal"', false);
    }
}

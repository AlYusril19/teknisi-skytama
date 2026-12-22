<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Logout otomatis di halaman NMS: sama dengan panel lain, bisa dijeda per tab untuk layar monitoring. */
class NmsSesiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['nms.aktif' => true, 'nms.pppoe.aktif' => true, 'nms.titik.aktif' => true, 'session.idle_timeout' => 10]);
        $this->palsukanApi([]);
    }

    public function test_halaman_nms_memuat_skrip_sesi_dan_tombol_jeda(): void
    {
        $this->masuk(1, 'superadmin');
        foreach (['nms.index', 'nms.peta-pelanggan', 'nms.titik'] as $r) {
            $this->get(route($r))->assertOk()->assertSee('js/sesi-idle.js', false)->assertSee('idleTimeout: 10', false)->assertSee('id="tombol-jeda-sesi"', false);
        }
        config(['session.idle_timeout' => 0]); // logout otomatis dimatikan: tidak ada yang perlu dijeda
        $this->get(route('nms.index'))->assertOk()->assertDontSee('id="tombol-jeda-sesi"', false);
    }

    public function test_segar_otomatis_tidak_memperpanjang_sesi_tapi_aktivitas_iya(): void
    {
        $this->masuk(1, 'superadmin');
        $lama = time() - 300;
        // segar otomatis (X-Idle-Ignore): penanda aktivitas tidak berubah
        $this->withSession(['last_activity_at' => $lama])->getJson(route('nms.peta-pelanggan.data'), ['X-Idle-Ignore' => '1'])->assertOk();
        $this->assertSame($lama, session('last_activity_at'));
        // laporan aktivitas dari browser (mouse / keyboard / jeda logout): diperpanjang
        $this->flushHeaders()->postJson('/sesi/ping')->assertOk();
        $this->assertGreaterThan($lama, session('last_activity_at'));
        // lewat batas: 401 supaya browser ke halaman login
        $this->withSession(['last_activity_at' => time() - 700])->getJson(route('nms.peta-pelanggan.data'), ['X-Idle-Ignore' => '1'])->assertStatus(401)->assertJsonPath('idle', true);
    }
}

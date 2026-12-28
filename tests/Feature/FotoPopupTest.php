<?php

namespace Tests\Feature;

use App\Models\JadwalKerjaPola;
use App\Models\PengajuanIzin;
use App\Models\User;
use App\Services\JadwalKerja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tautan foto dibuka sebagai popup (public/js/foto-popup.js). */
class FotoPopupTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        JadwalKerja::reset();
        parent::tearDown();
    }

    public function test_bukti_izin_foto_jadi_popup_pdf_tetap_tab_baru(): void
    {
        $this->palsukanApi();
        User::forceCreate(['id' => 761, 'name' => 'U761', 'email' => 'u761@uji.test', 'password' => 'x', 'role' => 'staff']);
        // daftar pengajuan hanya untuk yang terdaftar di Jadwal Kerja
        JadwalKerjaPola::create(['user_id' => 761, 'hari' => 1, 'jam_mulai' => '08:00:00', 'jam_selesai' => '17:00:00']);
        JadwalKerja::reset();
        $id = [];
        foreach (['jpg', 'PDF'] as $i => $ext) {
            $tgl = now()->addDays($i)->toDateString();
            $id[$ext] = PengajuanIzin::create(['user_id' => 761, 'jenis' => 'sakit', 'mulai' => $tgl, 'selesai' => $tgl, 'alasan' => 'Demam', 'status' => 'menunggu', 'bukti' => "izin/a.{$ext}"])->id;
        }
        $html = $this->masuk(761, 'staff')->get('/jadwal-saya')->assertOk()->assertSee('js/foto-popup.js', false)->getContent();
        $this->assertMatchesRegularExpression("#pengajuan-izin/{$id['jpg']}/bukti\"[^>]*data-foto#", $html);
        $this->assertMatchesRegularExpression("#pengajuan-izin/{$id['PDF']}/bukti\"[^>]*>#", $html);
        $this->assertDoesNotMatchRegularExpression("#pengajuan-izin/{$id['PDF']}/bukti\"[^>]*data-foto#", $html);
    }

    public function test_halaman_mitra_memuat_popup(): void
    {
        $this->palsukanApi();
        $this->masuk(762, 'mitra')->get('/booking-mitra')->assertOk()->assertSee('js/foto-popup.js', false);
    }
}

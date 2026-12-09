<?php

namespace Tests\Feature;

use App\Models\JadwalKerjaPola;
use App\Models\PengajuanIzin;
use App\Services\JadwalKerja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pengajuan sakit dengan bukti menyusul: diajukan tanpa surat, admin bisa langsung menyetujui,
 * staf mengunggah surat dokter paling lambat N hari (diatur admin). Alur lama (bukti di awal) tetap.
 */
class PengajuanBuktiMenyusulTest extends TestCase
{
    use RefreshDatabase;

    private const STAF = 501;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->palsukanApi();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-08 08:00:00'));
        JadwalKerjaPola::create(['user_id' => self::STAF, 'hari' => 1, 'jam_mulai' => '08:00:00', 'jam_selesai' => '17:00:00']);
        JadwalKerja::reset();
    }

    private function staf(): static
    {
        return $this->masuk(self::STAF, 'staff', 'Andi');
    }

    private function admin(): static
    {
        return $this->masuk(1, 'superadmin', 'Super');
    }

    private function ajukan(array $isi): \Illuminate\Testing\TestResponse
    {
        return $this->staf()->from(route('jadwal-saya.index'))->post(route('jadwal-saya.ajukan'), $isi + [
            'jenis' => 'sakit', 'mulai' => '2026-12-08', 'selesai' => '2026-12-09', 'alasan' => 'demam',
        ]);
    }

    public function test_sakit_bukti_menyusul_disetujui_langsung_lalu_bukti_diunggah(): void
    {
        // tanpa bukti & tanpa centang: tetap ditolak seperti dulu
        $this->ajukan([])->assertSessionHasErrors('bukti');
        // izin tidak boleh menyusul
        $this->ajukan(['jenis' => 'izin', 'bukti_menyusul' => '1'])->assertSessionHasErrors('bukti');

        $this->ajukan(['bukti_menyusul' => '1'])->assertSessionHas('success');
        $p = PengajuanIzin::firstOrFail();
        $this->assertNull($p->bukti);
        $this->assertSame('2026-12-11', $p->bukti_tenggat->toDateString()); // mulai + 3 hari (bawaan)
        $this->assertTrue($p->buktiMenyusul());

        // staf melihat pengingat & form unggah; admin melihat badge dan bisa langsung menyetujui
        $this->staf()->get(route('jadwal-saya.index'))->assertOk()->assertSee('belum dikirim')->assertSee(route('jadwal-saya.bukti', $p->id));
        $this->admin()->get(route('jadwal-kerja.index', ['tab' => 'pengajuan']))->assertOk()->assertSee('Bukti menyusul s/d')->assertSee('1 menunggu bukti');
        $this->admin()->post(route('jadwal-kerja.pengajuan.setujui', $p->id))->assertSessionHas('success');
        $this->assertSame('disetujui', $p->fresh()->status);

        // pengajuan orang lain tidak bisa diisi buktinya
        $this->masuk(502, 'staff')->post(route('jadwal-saya.bukti', $p->id), ['bukti' => UploadedFile::fake()->image('s.jpg')])->assertForbidden();

        // unggah sebelum tenggat (hari terakhir masih boleh)
        $this->travelTo(\Carbon\Carbon::parse('2026-12-11 20:00:00'));
        $this->staf()->post(route('jadwal-saya.bukti', $p->id), ['bukti' => UploadedFile::fake()->image('surat.jpg')])->assertSessionHas('success');
        $p->refresh();
        $this->assertNotNull($p->bukti);
        $this->assertNotNull($p->bukti_diunggah_at);
        Storage::disk('local')->assertExists($p->bukti);
        $this->assertFalse($p->buktiMenyusul());
        $this->staf()->get(route('pengajuan-izin.bukti', $p->id))->assertOk();
        $this->admin()->get(route('jadwal-kerja.index', ['tab' => 'pengajuan']))->assertOk()->assertSee('Bukti menyusul ✓');

        // sudah ada bukti: tidak bisa unggah lagi
        $this->staf()->post(route('jadwal-saya.bukti', $p->id), ['bukti' => UploadedFile::fake()->image('lagi.jpg')])->assertSessionHas('error');
    }

    public function test_lewat_batas_dan_batas_diatur_admin(): void
    {
        $this->admin()->post(route('jadwal-kerja.pengajuan.batas-bukti'), ['hari' => 5])->assertSessionHas('success');
        $this->admin()->post(route('jadwal-kerja.pengajuan.batas-bukti'), ['hari' => 0])->assertSessionHasErrors('hari');
        $this->assertSame(5, PengajuanIzin::batasHariMenyusul());

        // mulai sakit 3 hari lalu (masih dalam batas pengajuan 7 hari): tenggat dihitung dari hari ini
        $this->ajukan(['mulai' => '2026-12-05', 'selesai' => '2026-12-06', 'bukti_menyusul' => '1'])->assertSessionHas('success');
        $p = PengajuanIzin::firstOrFail();
        $this->assertSame('2026-12-13', $p->bukti_tenggat->toDateString());

        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 08:00:00'));
        $this->assertTrue($p->fresh()->buktiLewatBatas());
        $this->staf()->post(route('jadwal-saya.bukti', $p->id), ['bukti' => UploadedFile::fake()->image('telat.jpg')])->assertSessionHas('error');
        $this->assertNull($p->fresh()->bukti);
        $this->admin()->get(route('jadwal-kerja.index', ['tab' => 'pengajuan']))->assertOk()->assertSee('Bukti lewat batas')->assertSee('1 lewat batas');
        $this->staf()->get(route('jadwal-saya.index'))->assertOk()->assertSee('Bukti lewat batas')->assertDontSee(route('jadwal-saya.bukti', $p->id));
    }

    public function test_alur_lama_bukti_langsung_tidak_berubah(): void
    {
        $this->ajukan(['bukti' => UploadedFile::fake()->image('surat.jpg')])->assertSessionHas('success');
        \App\Models\HakCuti::create(['user_id' => self::STAF, 'jatah_hari' => 12]); // cuti hanya untuk pemegang hak cuti
        $this->ajukan(['jenis' => 'cuti', 'mulai' => '2026-12-20', 'selesai' => '2026-12-20'])->assertSessionHas('success');
        foreach (PengajuanIzin::all() as $p) {
            $this->assertNull($p->bukti_tenggat);
            $this->assertNull($p->badgeBukti());
            $this->assertFalse($p->bolehUnggahBukti());
        }
        // centang menyusul tapi bukti dilampirkan: dianggap bukti langsung
        $this->ajukan(['mulai' => '2026-12-22', 'selesai' => '2026-12-22', 'bukti_menyusul' => '1', 'bukti' => UploadedFile::fake()->image('a.jpg')])->assertSessionHas('success');
        $this->assertNull(PengajuanIzin::latest('id')->first()->bukti_tenggat);
    }
}

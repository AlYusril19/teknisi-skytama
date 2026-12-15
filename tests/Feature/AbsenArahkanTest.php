<?php

namespace Tests\Feature;

use App\Models\AbsenArea;
use App\Models\AbsenIzin;
use App\Models\JadwalKerjaPola;
use App\Services\Absensi;
use App\Services\ArahAbsen;
use App\Services\DivisiMagang;
use App\Services\JadwalKerja;
use App\Services\PushWeb;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Staf yang membuka web saat absen masuk dibuka & belum absen diarahkan ke Absen Saya (bisa "Lewati dulu"). */
class AbsenArahkanTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 900;
    private const STAF = 501;
    private const STAF2 = 502;

    private const LAT = -7.2575;
    private const LNG = 112.7521;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        Cache::flush();
        $this->palsukanApi();
        PushWeb::palsukan();
        $this->travelTo(Carbon::parse('2026-12-14 07:30:00')); // Senin, absen masuk dibuka 06:00 (shift 08:00)
        foreach ([self::ADMIN => 'admin', self::STAF => 'staff', self::STAF2 => 'staff'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role,
                'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([self::STAF, self::STAF2] as $id) {
            foreach ([1, 2] as $hari) {
                JadwalKerjaPola::create(['user_id' => $id, 'hari' => $hari, 'jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00']);
            }
        }
        AbsenArea::create(['nama' => 'Kantor', 'lat' => self::LAT, 'lng' => self::LNG, 'radius_m' => 100]);
        JadwalKerja::reset();
        DivisiMagang::reset();
        Absensi::reset();
        Absensi::simpan(['absen_aktif' => '1']);
    }

    protected function tearDown(): void
    {
        JadwalKerja::reset();
        DivisiMagang::reset();
        Absensi::reset();
        parent::tearDown();
    }

    public function test_staf_belum_absen_diarahkan_lalu_bisa_lewati(): void
    {
        $tujuan = route('teknisi.index');
        $this->masuk(self::STAF, 'staff', 'User 501')->get($tujuan)
            ->assertRedirect(route('absen-saya.index'))->assertSessionHas(ArahAbsen::SESI_TUJUAN, $tujuan);

        $this->get(route('absen-saya.index'))->assertOk()->assertSee('id="absenArahkan"', false)->assertSee('Lewati dulu');

        // permintaan ajax / unduhan tidak dialihkan
        $this->getJson($tujuan)->assertStatus(200);
        $this->get($tujuan, ['Sec-Fetch-Dest' => 'image'])->assertOk();

        $this->post(route('absen-saya.lewati'))->assertRedirect($tujuan);
        $this->get($tujuan)->assertOk();
        $this->get(route('absen-saya.index'))->assertOk()->assertDontSee('id="absenArahkan"', false);

        // shift berikutnya diarahkan lagi
        Cache::flush();
        $this->travelTo(Carbon::parse('2026-12-15 07:30:00'));
        $this->get($tujuan)->assertRedirect(route('absen-saya.index'));
    }

    public function test_setelah_absen_masuk_tidak_diarahkan_dan_ada_tombol_lanjut(): void
    {
        $tujuan = route('teknisi.index');
        $this->masuk(self::STAF, 'staff', 'User 501')->get($tujuan)->assertRedirect(route('absen-saya.index'));
        $this->post(route('absen-saya.kirim', 'masuk'), [
            'foto' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
            'lat' => self::LAT, 'lng' => self::LNG, 'akurasi' => 10, 'cara' => 'kamera',
        ])->assertRedirect(route('absen-saya.index'));

        $this->get(route('absen-saya.index'))->assertOk()->assertSee('Lanjut ke halaman tadi')->assertDontSee('id="absenArahkan"', false);
        $this->get($tujuan)->assertOk();
    }

    public function test_tidak_diarahkan_bila_saklar_mati_belum_dibuka_izin_atau_tanpa_jadwal(): void
    {
        $tujuan = route('teknisi.index');

        Absensi::simpan(['absen_arahkan' => '0']);
        $this->masuk(self::STAF, 'staff', 'User 501')->get($tujuan)->assertOk();
        Absensi::simpan(['absen_arahkan' => '1']);

        // absen masuk belum dibuka (lebih dari 2 jam sebelum shift)
        Cache::flush();
        $this->travelTo(Carbon::parse('2026-12-14 05:00:00'));
        $this->get($tujuan)->assertOk();

        // sudah mengajukan izin telat untuk shift ini
        $this->travelTo(Carbon::parse('2026-12-14 07:30:00'));
        AbsenIzin::create(['user_id' => self::STAF2, 'tanggal' => '2026-12-14', 'jenis' => 'telat', 'alasan' => 'Ban bocor',
            'status' => 'menunggu', 'sumber' => 'staf']);
        $this->masuk(self::STAF2, 'staff', 'User 502')->get($tujuan)->assertOk();

        // admin tanpa jadwal kerja tidak wajib absen
        $this->masuk(self::ADMIN, 'admin', 'User 900')->get(route('absensi.index'))->assertOk();
    }
}

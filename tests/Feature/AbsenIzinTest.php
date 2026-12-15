<?php

namespace Tests\Feature;

use App\Models\AbsenArea;
use App\Models\AbsenCatatan;
use App\Models\AbsenIzin;
use App\Models\Absensi as AbsensiModel;
use App\Models\JadwalKerjaPola;
use App\Models\MagangPengelola;
use App\Services\Absensi;
use App\Services\DivisiMagang;
use App\Services\JadwalKerja;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Absensi tahap A3 (docs/RANCANGAN-ABSENSI.md): izin telat / setengah hari / lewat telepon, catatan disiplin absen
 * (alasan -> putusan), tanda urgensi, lingkup magang.
 */
class AbsenIzinTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 900;
    private const STAF = 501;
    private const STAF2 = 502;
    private const STAF3 = 503;
    private const MAGANG = 601;
    private const ADMIN_MAGANG = 611;

    private const LAT = -7.2575;
    private const LNG = 112.7521;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        $this->palsukanApi();
        $this->travelTo(Carbon::parse('2026-12-14 07:00:00')); // Senin
        foreach ([self::ADMIN => 'admin', self::STAF => 'staff', self::STAF2 => 'staff', self::STAF3 => 'staff', self::MAGANG => 'magang', self::ADMIN_MAGANG => 'magang_admin'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role,
                'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([self::STAF, self::STAF2, self::STAF3, self::MAGANG] as $id) {
            foreach ([1, 2] as $hari) { // Senin & Selasa 08:00-16:00
                JadwalKerjaPola::create(['user_id' => $id, 'hari' => $hari, 'jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00']);
            }
        }
        MagangPengelola::create(['user_id' => self::ADMIN_MAGANG, 'status' => 'disetujui']);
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

    private function admin()
    {
        return $this->masuk(self::ADMIN, 'admin', 'User ' . self::ADMIN);
    }

    private function absen(int $uid, string $role, string $jenis = 'masuk')
    {
        return $this->masuk($uid, $role, "User {$uid}")->post(route('absen-saya.kirim', $jenis), [
            'foto' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
            'lat' => self::LAT, 'lng' => self::LNG, 'akurasi' => 10, 'cara' => 'kamera',
        ]);
    }

    private function izin(int $uid, string $role, array $d)
    {
        return $this->masuk($uid, $role, "User {$uid}")->post(route('absen-saya.izin.store'), $d + ['alasan' => 'Ban bocor']);
    }

    public function test_izin_telat_mencegah_tidak_hadir_dan_putusan_tanpa_potongan(): void
    {
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.index'))->assertOk()->assertSee('Izin telat / setengah hari');
        $this->izin(self::STAF, 'staff', ['tanggal' => '2026-12-14', 'jenis' => 'telat'])->assertSessionHasErrors('jam_tiba');
        $this->izin(self::STAF, 'staff', ['tanggal' => '2026-12-14', 'jenis' => 'telat', 'jam_tiba' => '12:30'])->assertSessionHas('success');
        $this->izin(self::STAF, 'staff', ['tanggal' => '2026-12-14', 'jenis' => 'setengah_hari'])->assertSessionHas('error', fn ($m) => str_contains($m, 'Sudah ada izin'));
        $izin = AbsenIzin::first();
        $this->assertSame(['menunggu', 'telat'], [$izin->status, $izin->jenis]);

        // datang lewat setengah shift: tetap "telat", bukan tidak hadir
        $this->travelTo(Carbon::parse('2026-12-14 12:30:00'));
        $this->absen(self::STAF, 'staff')->assertSessionHas('success');
        $a = AbsensiModel::where('user_id', self::STAF)->first();
        $this->assertSame(['telat', 270, $izin->id], [$a->status, $a->menit_telat, $a->izin_id]);
        $c = AbsenCatatan::where('user_id', self::STAF)->where('jenis', 'telat')->first();
        $this->assertSame(['aktif', 260, 'penuh'], [$c->status, $c->menit, $c->bobot]);

        // admin: tanpa potongan -> catatan otomatis dikecualikan
        $this->admin()->get(route('absensi.index', ['tab' => 'izin']))->assertOk()->assertSee(route('absensi.izin.putuskan', $izin->id));
        $this->admin()->post(route('absensi.izin.putuskan', $izin->id), ['keputusan' => 'tanpa'])->assertSessionHas('success');
        $this->assertSame(['disetujui', 'tanpa'], [$izin->fresh()->status, $izin->fresh()->potongan]);
        $this->assertSame('dikecualikan', $c->fresh()->status);
    }

    public function test_izin_ditolak_jadi_tidak_hadir_dan_potongan_ringan(): void
    {
        $this->izin(self::STAF, 'staff', ['tanggal' => '2026-12-14', 'jenis' => 'telat', 'jam_tiba' => '09:00'])->assertSessionHas('success');
        $this->izin(self::STAF2, 'staff', ['tanggal' => '2026-12-14', 'jenis' => 'telat', 'jam_tiba' => '09:00'])->assertSessionHas('success');
        $this->travelTo(Carbon::parse('2026-12-14 12:30:00'));
        $this->absen(self::STAF, 'staff');
        $this->travelTo(Carbon::parse('2026-12-14 09:00:00'));
        $this->absen(self::STAF2, 'staff');

        [$i1, $i2] = [AbsenIzin::where('user_id', self::STAF)->first(), AbsenIzin::where('user_id', self::STAF2)->first()];
        $this->admin()->post(route('absensi.izin.putuskan', $i1->id), ['keputusan' => 'ditolak'])->assertSessionHasErrors('catatan');
        $this->admin()->post(route('absensi.izin.putuskan', $i1->id), ['keputusan' => 'ditolak', 'catatan' => 'Tanpa bukti'])->assertSessionHas('success');
        $this->assertSame('tidak_hadir', AbsensiModel::where('user_id', self::STAF)->first()->status);
        $this->assertTrue(AbsenCatatan::where('user_id', self::STAF)->where('jenis', 'tidak_hadir')->exists());
        $this->assertFalse(AbsenCatatan::where('user_id', self::STAF)->where('jenis', 'telat')->exists());

        $this->admin()->post(route('absensi.izin.putuskan', $i2->id), ['keputusan' => 'ringan'])->assertSessionHas('success');
        $c = AbsenCatatan::where('user_id', self::STAF2)->where('jenis', 'telat')->first();
        $this->assertSame(['aktif', 'ringan', 50], [$c->status, $c->bobot, $c->menit]);
    }

    public function test_batas_bulanan_dan_tidak_bisa_setelah_shift_mulai(): void
    {
        Absensi::simpan(['absen_maks_izin_telat' => '1']);
        $this->izin(self::STAF, 'staff', ['tanggal' => '2026-12-14', 'jenis' => 'telat', 'jam_tiba' => '09:00'])->assertSessionHas('success');
        $this->izin(self::STAF, 'staff', ['tanggal' => '2026-12-15', 'jenis' => 'telat', 'jam_tiba' => '09:00'])->assertSessionHas('error', fn ($m) => str_contains($m, 'Batas izin telat'));
        $this->izin(self::STAF, 'staff', ['tanggal' => '2026-12-15', 'jenis' => 'setengah_hari'])->assertSessionHas('success'); // setengah hari tidak dibatasi

        $this->travelTo(Carbon::parse('2026-12-14 08:05:00'));
        $this->izin(self::STAF2, 'staff', ['tanggal' => '2026-12-14', 'jenis' => 'setengah_hari'])->assertSessionHas('error', fn ($m) => str_contains($m, 'belum dimulai'));

        // staf membatalkan izin menunggu
        $iz = AbsenIzin::where('user_id', self::STAF)->where('jenis', 'setengah_hari')->first();
        $this->masuk(self::STAF2, 'staff')->post(route('absen-saya.izin.batal', $iz->id))->assertSessionHas('error');
        $this->masuk(self::STAF, 'staff')->post(route('absen-saya.izin.batal', $iz->id))->assertSessionHas('success');
        $this->assertSame('batal', $iz->fresh()->status);
    }

    public function test_izin_telepon_setengah_hari_dan_catatan_tidak_hadir_lupa_pulang(): void
    {
        // STAF2 menelepon jam 11: setengah hari, potongan ringan
        $this->travelTo(Carbon::parse('2026-12-14 11:00:00'));
        $this->admin()->post(route('absensi.izin.telepon'), ['user_id' => self::STAF2, 'tanggal' => '2026-12-14', 'jenis' => 'setengah_hari',
            'potongan' => 'ringan', 'alasan' => 'Antar anak ke RS'])->assertSessionHas('success');
        $iz = AbsenIzin::where('user_id', self::STAF2)->first();
        $this->assertSame(['disetujui', self::ADMIN], [$iz->status, (int) $iz->dicatat_oleh]);
        $x = Absensi::rekapOrang(self::STAF2, Carbon::parse('2026-12-14'));
        $this->assertSame('izin', $x['keadaan']);

        $this->travelTo(Carbon::parse('2026-12-14 12:05:00')); // batas masuk = 12:00, toleransi 10 menit
        $this->absen(self::STAF2, 'staff')->assertSessionHas('success');
        $this->assertSame(['tepat', 5], [AbsensiModel::where('user_id', self::STAF2)->first()->status, AbsensiModel::where('user_id', self::STAF2)->first()->menit_telat]);

        // STAF tepat waktu tapi tidak absen pulang; STAF3 tidak datang
        $this->travelTo(Carbon::parse('2026-12-14 07:55:00'));
        $this->absen(self::STAF, 'staff');
        $this->travelTo(Carbon::parse('2026-12-14 23:00:00'));
        $this->artisan('absen:catatan')->assertSuccessful();
        $this->assertTrue(AbsenCatatan::where('user_id', self::STAF)->where('jenis', 'lupa_pulang')->exists());
        $this->assertTrue(AbsenCatatan::where('user_id', self::STAF2)->where('jenis', 'lupa_pulang')->exists());
        $c = AbsenCatatan::where('user_id', self::STAF3)->where('jenis', 'tidak_hadir')->first();
        $this->assertNotNull($c);
        $this->artisan('absen:catatan')->assertSuccessful(); // diulang: tidak dobel
        $this->assertSame(1, AbsenCatatan::where('user_id', self::STAF3)->count());

        // alasan -> putusan
        $this->masuk(self::STAF3, 'staff')->get(route('absen-saya.index'))->assertSee('Catatan disiplin absen');
        $this->masuk(self::STAF, 'staff')->post(route('absen-saya.catatan.ajukan', $c->id), ['alasan' => 'x'])->assertSessionHas('error'); // bukan miliknya
        $this->masuk(self::STAF3, 'staff')->post(route('absen-saya.catatan.ajukan', $c->id), ['alasan' => 'Sakit mendadak'])->assertSessionHas('success');
        $this->assertSame('diajukan', $c->fresh()->status);
        $this->admin()->get(route('absensi.index', ['tab' => 'catatan']))->assertOk()->assertSee('Sakit mendadak');
        $this->admin()->post(route('absensi.catatan.putuskan', $c->id), ['keputusan' => 'dikecualikan'])->assertSessionHas('success');
        $this->assertSame('dikecualikan', $c->fresh()->status);
    }

    public function test_urgensi_dan_lingkup_magang(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 07:20:00'));
        $this->absen(self::STAF, 'staff');
        $this->absen(self::MAGANG, 'magang');
        $a = AbsensiModel::where('user_id', self::STAF)->first();
        $m = AbsensiModel::where('user_id', self::MAGANG)->first();

        $this->admin()->post(route('absensi.urgensi', $a->id), ['nyala' => 1, 'catatan' => 'Gangguan massal'])->assertSessionHas('success');
        $this->assertTrue($a->fresh()->urgensi);
        $this->assertSame('Gangguan massal', $a->fresh()->urgensi_catatan);
        $this->admin()->post(route('absensi.urgensi', $m->id), ['nyala' => 1])->assertNotFound(); // magang bukan lingkup Skytama
        $this->masuk(self::STAF, 'staff')->post(route('absensi.urgensi', $a->id), ['nyala' => 0])->assertForbidden();

        // izin magang diputuskan admin magang, bukan admin Skytama
        $this->travelTo(Carbon::parse('2026-12-14 21:00:00'));
        $this->izin(self::MAGANG, 'magang', ['tanggal' => '2026-12-15', 'jenis' => 'telat', 'jam_tiba' => '09:00'])->assertSessionHas('success');
        $iz = AbsenIzin::where('user_id', self::MAGANG)->first();
        $this->assertSame('magang', $iz->divisi);
        $this->admin()->post(route('absensi.izin.putuskan', $iz->id), ['keputusan' => 'tanpa'])->assertNotFound();
        $this->masuk(self::ADMIN_MAGANG, 'magang_admin')->get(route('magang-absensi.index', ['tab' => 'izin']))->assertOk()->assertSee(route('magang-absensi.izin.putuskan', $iz->id));
        $this->masuk(self::ADMIN_MAGANG, 'magang_admin')->post(route('magang-absensi.izin.putuskan', $iz->id), ['keputusan' => 'tanpa'])->assertSessionHas('success');
        $this->masuk(self::ADMIN_MAGANG, 'magang_admin')->post(route('magang-absensi.urgensi', $m->id), ['nyala' => 1])->assertSessionHas('success');
        $this->assertTrue($m->fresh()->urgensi);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AbsenArea;
use App\Models\Absensi as AbsensiModel;
use App\Models\AbsenWajah as WajahModel;
use App\Models\JadwalKerjaPola;
use App\Models\MagangPengelola;
use App\Services\AbsenWajah;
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
 * Absensi tahap A2 (docs/RANCANGAN-ABSENSI.md): saklar wajah mati default (perilaku A1), pendaftaran wajah disetujui
 * admin, pencocokan + cek kedip, kedaluwarsa 90 hari, lingkup magang, pembersihan selfie 60 hari.
 */
class AbsenWajahTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 900;
    private const STAF = 501;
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
        $this->travelTo(Carbon::parse('2026-12-14 07:30:00')); // Senin
        foreach ([self::ADMIN => 'admin', self::STAF => 'staff', self::MAGANG => 'magang', self::ADMIN_MAGANG => 'magang_admin'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role,
                'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([self::STAF, self::MAGANG] as $id) {
            JadwalKerjaPola::create(['user_id' => $id, 'hari' => 1, 'jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00']);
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

    /** Ciri wajah tiruan: vektor 128 angka, digeser sedikit per sampel. */
    private function ciri(float $dasar, float $geser = 0.0): array
    {
        return array_map(fn ($i) => round(sin($i * $dasar) * 0.1 + $geser, 5), range(1, 128));
    }

    private function daftar(int $uid, string $role, float $dasar = 1.0, string $rute = 'absen-saya.wajah.daftar')
    {
        return $this->masuk($uid, $role, "User {$uid}")->post(route($rute), [
            'setuju' => '1', 'kedip' => '1',
            'ciri' => json_encode([$this->ciri($dasar), $this->ciri($dasar, 0.002), $this->ciri($dasar, -0.002)]),
            'foto' => UploadedFile::fake()->image('wajah.jpg', 480, 360),
        ]);
    }

    private function absen(int $uid, string $role, ?array $ciri, bool $kedip = true)
    {
        return $this->masuk($uid, $role, "User {$uid}")->post(route('absen-saya.kirim', 'masuk'), [
            'foto' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
            'lat' => self::LAT, 'lng' => self::LNG, 'akurasi' => 10, 'cara' => 'kamera',
            'wajah' => $ciri ? json_encode($ciri) : '', 'kedip' => $kedip ? '1' : '0',
        ]);
    }

    private function kirimAbsen(string $jenis, ?array $ciri)
    {
        return $this->masuk(self::STAF, 'staff', 'User ' . self::STAF)->post(route('absen-saya.kirim', $jenis), [
            'foto' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
            'lat' => self::LAT, 'lng' => self::LNG, 'akurasi' => 10, 'cara' => 'kamera',
            'wajah' => $ciri ? json_encode($ciri) : '', 'kedip' => '1',
        ]);
    }

    public function test_absen_wajah_tidak_cocok_atau_ditolak_bisa_diulang(): void
    {
        Absensi::simpan(['absen_wajah_aktif' => '1']);
        WajahModel::create(['user_id' => self::STAF, 'divisi' => 'skytama', 'ciri' => [$this->ciri(1.0), $this->ciri(1.0, 0.002)],
            'jumlah_sampel' => 2, 'status' => 'disetujui', 'berlaku_sampai' => '2027-03-14']);
        $index = route('absen-saya.index');

        // masuk: wajah tidak cocok (kendala kamera) = menunggu, staf bisa absen masuk ulang
        $this->kirimAbsen('masuk', $this->ciri(2.7, 0.05))->assertSessionHas('warning');
        $a = AbsensiModel::where('user_id', self::STAF)->first();
        $fotoLama = $a->masuk_foto;
        $this->get($index)->assertOk()->assertSee('id="absenUlang"', false)->assertSee('Absen masuk ulang')->assertSee('Kirim absen pulang');
        $this->get($index . '?ulang=masuk')->assertOk()->assertSee('Kirim absen masuk')->assertSee('Batal');
        $this->get($index . '?ulang=pulang')->assertOk()->assertSee('Kirim absen pulang'); // jenis ulang yang tidak berlaku diabaikan

        $this->travelTo(Carbon::parse('2026-12-14 07:40:00'));
        $this->kirimAbsen('masuk', $this->ciri(1.0, 0.001))->assertSessionHas('success');
        $a->refresh();
        $this->assertSame(['sah', 'cocok', '07:40'], [$a->masuk_sah, $a->masuk_wajah, $a->masuk_at->format('H:i')]);
        $this->assertSame(1, AbsensiModel::where('user_id', self::STAF)->count());
        Storage::disk('local')->assertMissing($fotoLama);
        Storage::disk('local')->assertExists($a->masuk_foto);
        // sudah sah: tidak bisa diulang lagi
        $this->get($index)->assertOk()->assertDontSee('id="absenUlang"', false);
        $this->kirimAbsen('masuk', $this->ciri(1.0))->assertSessionHas('error');

        // pulang: tidak cocok = menunggu, bisa diulang dari layar "sudah lengkap"
        $this->travelTo(Carbon::parse('2026-12-14 16:05:00'));
        $this->kirimAbsen('pulang', $this->ciri(2.7, 0.05))->assertSessionHas('warning');
        $this->get($index)->assertOk()->assertSee('sudah lengkap')->assertSee('Absen pulang ulang');
        $this->get($index . '?ulang=pulang')->assertOk()->assertSee('Kirim absen pulang');

        // admin menolak absen pulang: staf langsung bisa absen pulang lagi
        $this->masuk(self::ADMIN, 'admin')->post(route('absensi.putuskan', [$a->id, 'pulang']), ['keputusan' => 'ditolak', 'catatan' => 'Foto gelap'])
            ->assertSessionHas('success');
        $this->masuk(self::STAF, 'staff', 'User ' . self::STAF)->get($index)->assertOk()->assertSee('ditolak: Foto gelap')->assertSee('Kirim absen pulang');
        $this->kirimAbsen('pulang', $this->ciri(1.0, 0.001))->assertSessionHas('success');
        $this->assertSame('sah', $a->fresh()->pulang_sah);
        $this->kirimAbsen('pulang', $this->ciri(1.0))->assertSessionHas('error');
    }

    public function test_absen_masuk_ditolak_admin_bisa_diulang(): void
    {
        $this->masuk(self::STAF, 'staff')->post(route('absen-saya.kirim', 'masuk'), [
            'foto' => UploadedFile::fake()->image('selfie.jpg', 640, 480), 'cara' => 'unggah',
        ])->assertSessionHas('warning');
        $a = AbsensiModel::where('user_id', self::STAF)->first();
        $this->masuk(self::ADMIN, 'admin')->post(route('absensi.putuskan', [$a->id, 'masuk']), ['keputusan' => 'ditolak', 'catatan' => 'Wajah tidak jelas'])
            ->assertSessionHas('success');

        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.index'))->assertOk()
            ->assertSee('Absen masuk sebelumnya ditolak: Wajah tidak jelas')->assertSee('Kirim absen masuk');
        $this->kirimAbsen('masuk', null)->assertSessionHas('success');
        $this->assertSame('sah', $a->fresh()->masuk_sah);
    }

    public function test_saklar_wajah_mati_default_absen_seperti_a1(): void
    {
        $this->assertTrue(AbsenWajah::siap());
        $this->assertFalse(AbsenWajah::aktif());
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.wajah'))->assertNotFound();
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.index'))->assertOk()->assertDontSee('face-api.js');

        $this->absen(self::STAF, 'staff', null, false)->assertSessionHas('success');
        $a = AbsensiModel::where('user_id', self::STAF)->first();
        $this->assertSame('sah', $a->masuk_sah);
        $this->assertNull($a->masuk_wajah);
    }

    public function test_daftar_disetujui_lalu_absen_cocok_dan_tidak_cocok(): void
    {
        Absensi::simpan(['absen_wajah_aktif' => '1']);
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.index'))->assertOk()->assertSee('Daftarkan wajah')->assertSee('face-api.js');
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.wajah'))->assertOk()->assertSee('Mulai rekam');

        // tanpa persetujuan data wajah ditolak
        $this->masuk(self::STAF, 'staff')->post(route('absen-saya.wajah.daftar'), ['kedip' => '1', 'ciri' => json_encode([$this->ciri(1.0)]),
            'foto' => UploadedFile::fake()->image('w.jpg')])->assertSessionHasErrors('setuju');
        // sampel kurang
        $this->masuk(self::STAF, 'staff')->post(route('absen-saya.wajah.daftar'), ['setuju' => '1', 'kedip' => '1', 'ciri' => json_encode([$this->ciri(1.0)]),
            'foto' => UploadedFile::fake()->image('w.jpg')])->assertSessionHas('error');

        $this->daftar(self::STAF, 'staff')->assertSessionHas('success');
        $w = WajahModel::where('user_id', self::STAF)->first();
        $this->assertSame(['menunggu', 3], [$w->status, $w->jumlah_sampel]);
        Storage::disk('local')->assertExists($w->foto);
        // ciri tersimpan terenkripsi, bukan angka mentah
        $mentah = DB::table('absen_wajah')->where('id', $w->id)->value('ciri');
        $this->assertStringNotContainsString('0.0', $mentah);

        // sebelum disetujui: absen menunggu (belum terdaftar)
        $this->absen(self::STAF, 'staff', $this->ciri(1.0))->assertSessionHas('warning', fn ($m) => str_contains($m, 'belum terdaftar'));
        AbsensiModel::query()->delete();

        // admin melihat foto cek lalu menyetujui; foto cek dihapus
        $this->masuk(self::ADMIN, 'admin')->get(route('absensi.index', ['tab' => 'wajah']))->assertOk()->assertSee(route('absensi.wajah.putuskan', $w->id));
        $this->masuk(self::ADMIN, 'admin')->get(route('absensi.foto-wajah', $w->id))->assertOk();
        $this->masuk(self::STAF, 'staff')->get(route('absensi.foto-wajah', $w->id))->assertOk(); // pemiliknya
        $this->masuk(self::ADMIN, 'admin')->post(route('absensi.wajah.putuskan', $w->id), ['keputusan' => 'disetujui'])->assertSessionHas('success');
        $w->refresh();
        $this->assertSame('disetujui', $w->status);
        $this->assertSame('2027-03-14', $w->berlaku_sampai->toDateString()); // 90 hari
        $this->assertNull($w->foto);
        $this->assertCount(3, $w->ciri);

        // wajah cocok + kedip = sah
        $this->absen(self::STAF, 'staff', $this->ciri(1.0, 0.001))->assertSessionHas('success');
        $a = AbsensiModel::where('user_id', self::STAF)->first();
        $this->assertSame(['sah', 'cocok', true], [$a->masuk_sah, $a->masuk_wajah, $a->masuk_kedip]);
        $this->assertLessThan(0.1, $a->masuk_wajah_jarak);

        // wajah lain = tidak cocok, menunggu persetujuan
        AbsensiModel::query()->delete();
        $this->absen(self::STAF, 'staff', $this->ciri(2.7, 0.05))->assertSessionHas('warning', fn ($m) => str_contains($m, 'wajah tidak cocok'));
        $a = AbsensiModel::where('user_id', self::STAF)->first();
        $this->assertSame(['menunggu', 'tidak_cocok'], [$a->masuk_sah, $a->masuk_wajah]);

        // tanpa kedip = menunggu
        AbsensiModel::query()->delete();
        $this->absen(self::STAF, 'staff', $this->ciri(1.0), false)->assertSessionHas('warning', fn ($m) => str_contains($m, 'tanpa cek gerak wajah'));

        // wajah tidak terbaca (HP tidak mendukung) = menunggu
        AbsensiModel::query()->delete();
        $this->absen(self::STAF, 'staff', null, false)->assertSessionHas('warning', fn ($m) => str_contains($m, 'wajah tidak terdeteksi'));
    }

    public function test_kedaluwarsa_pengingat_dan_hapus_admin(): void
    {
        Absensi::simpan(['absen_wajah_aktif' => '1']);
        $this->daftar(self::STAF, 'staff');
        $w = WajahModel::first();
        // menunggu persetujuan: tombol rekam disembunyikan, kiriman baru ditolak
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.wajah'))->assertOk()->assertDontSee('Mulai rekam');
        $this->daftar(self::STAF, 'staff')->assertSessionHas('error');
        AbsenWajah::putuskan($w, 'disetujui', null, self::ADMIN);
        // sudah terdaftar & belum masa daftar ulang: tetap tersembunyi
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.wajah'))->assertOk()->assertDontSee('Mulai rekam');
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.index'))->assertOk()->assertDontSee('Daftar ulang');

        $this->travelTo(Carbon::parse('2027-03-01 07:30:00')); // 13 hari sebelum kedaluwarsa
        $this->assertTrue(AbsenWajah::statusPengguna(self::STAF)['segera']);
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.wajah'))->assertOk()->assertSee('Mulai rekam'); // masa daftar ulang

        $this->travelTo(Carbon::parse('2027-03-15 07:30:00')); // Senin, sudah lewat
        $s = AbsenWajah::statusPengguna(self::STAF);
        $this->assertTrue($s['kedaluwarsa']);
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.index'))->assertSee('sudah kedaluwarsa');
        $this->absen(self::STAF, 'staff', $this->ciri(1.0))->assertSessionHas('warning', fn ($m) => str_contains($m, 'kedaluwarsa'));

        // daftar ulang: lama tetap berlaku sampai yang baru disetujui, lalu diganti
        $this->daftar(self::STAF, 'staff', 1.0);
        $baru = WajahModel::where('status', 'menunggu')->first();
        $this->assertSame('disetujui', $w->fresh()->status);
        AbsenWajah::putuskan($baru, 'disetujui', null, self::ADMIN);
        $this->assertSame('diganti', $w->fresh()->status);
        $this->assertNull($w->fresh()->ciri);

        // tolak butuh catatan; hapus oleh admin
        $this->masuk(self::ADMIN, 'admin')->delete(route('absensi.wajah.hapus', $baru->id))->assertSessionHas('success');
        $this->assertSame('dihapus', $baru->fresh()->status);
        $this->assertNull(AbsenWajah::terdaftar(self::STAF));
    }

    public function test_magang_disetujui_admin_magang_bukan_admin_skytama(): void
    {
        Absensi::simpan(['absen_wajah_aktif' => '1']);
        $this->daftar(self::MAGANG, 'magang')->assertSessionHas('success');
        $w = WajahModel::where('user_id', self::MAGANG)->first();
        $this->assertSame('magang', $w->divisi);

        // admin Skytama: tidak muncul & tidak bisa memutuskan
        $this->masuk(self::ADMIN, 'admin')->get(route('absensi.index', ['tab' => 'wajah']))->assertOk()->assertDontSee(route('absensi.foto-wajah', $w->id));
        $this->masuk(self::ADMIN, 'admin')->post(route('absensi.wajah.putuskan', $w->id), ['keputusan' => 'disetujui'])->assertNotFound();

        $this->masuk(self::ADMIN_MAGANG, 'magang_admin')->get(route('magang-absensi.index', ['tab' => 'wajah']))->assertOk()->assertSee(route('magang-absensi.wajah.putuskan', $w->id));
        $this->masuk(self::ADMIN_MAGANG, 'magang_admin')->post(route('magang-absensi.wajah.putuskan', $w->id), ['keputusan' => 'ditolak'])
            ->assertSessionHasErrors('catatan');
        $this->masuk(self::ADMIN_MAGANG, 'magang_admin')->post(route('magang-absensi.wajah.putuskan', $w->id), ['keputusan' => 'ditolak', 'catatan' => 'Gelap'])
            ->assertSessionHas('success');
        $this->assertSame('ditolak', $w->fresh()->status);
        $this->assertNull($w->fresh()->ciri);
        $this->masuk(self::MAGANG, 'magang')->get(route('absen-saya.wajah'))->assertSee('Gelap');
    }

    public function test_pengaturan_wajah_dan_bersihkan_selfie_lama(): void
    {
        $this->masuk(self::ADMIN, 'admin')->post(route('absensi.pengaturan'), [
            'absen_aktif' => '1', 'absen_toleransi_menit' => 10, 'absen_awal_min' => 10, 'absen_buka_menit' => 120,
            'absen_batas_pulang_jam' => 6, 'absen_akurasi_maks_m' => 100,
            'absen_wajah_aktif' => '1', 'absen_wajah_ambang' => '0.45', 'absen_wajah_berlaku_hari' => 60, 'absen_wajah_ingat_hari' => 7, 'absen_foto_simpan_hari' => 30,
        ])->assertSessionHas('success');
        Absensi::reset();
        $this->assertTrue(AbsenWajah::aktif());
        $this->assertSame(0.45, AbsenWajah::ambang());
        $this->masuk(self::ADMIN, 'admin')->post(route('absensi.pengaturan'), [
            'absen_toleransi_menit' => 10, 'absen_awal_min' => 10, 'absen_buka_menit' => 120, 'absen_batas_pulang_jam' => 6, 'absen_akurasi_maks_m' => 100,
            'absen_wajah_ambang' => '0.95',
        ])->assertSessionHasErrors('absen_wajah_ambang');

        // selfie > 30 hari dihapus, catatan absen tetap
        Storage::disk('local')->put('absensi/2026-11/lama.jpg', 'x');
        Storage::disk('local')->put('absensi/2026-12/baru.jpg', 'x');
        $lama = AbsensiModel::create(['user_id' => self::STAF, 'tanggal' => '2026-11-02', 'masuk_at' => '2026-11-02 08:00:00', 'masuk_foto' => 'absensi/2026-11/lama.jpg', 'masuk_sah' => 'sah']);
        $baru = AbsensiModel::create(['user_id' => self::STAF, 'tanggal' => '2026-12-01', 'masuk_at' => '2026-12-01 08:00:00', 'masuk_foto' => 'absensi/2026-12/baru.jpg', 'masuk_sah' => 'sah']);
        // data wajah akun nonaktif dihapus
        $w = WajahModel::create(['user_id' => self::MAGANG, 'divisi' => 'magang', 'ciri' => [$this->ciri(1.0)], 'jumlah_sampel' => 1, 'status' => 'disetujui']);
        DB::table('users')->where('id', self::MAGANG)->update(['status' => 'nonaktif']);

        $this->artisan('absen:bersihkan')->assertSuccessful();
        Storage::disk('local')->assertMissing('absensi/2026-11/lama.jpg');
        Storage::disk('local')->assertExists('absensi/2026-12/baru.jpg');
        $this->assertNull($lama->fresh()->masuk_foto);
        $this->assertNotNull($lama->fresh()->masuk_at);
        $this->assertSame('absensi/2026-12/baru.jpg', $baru->fresh()->masuk_foto);
        $this->assertSame('dihapus', $w->fresh()->status);
        $this->assertNull($w->fresh()->ciri);
    }
}

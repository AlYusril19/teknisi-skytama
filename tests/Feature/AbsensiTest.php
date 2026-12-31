<?php

namespace Tests\Feature;

use App\Models\AbsenArea;
use App\Models\Absensi as AbsensiModel;
use App\Models\JadwalKerjaPola;
use App\Models\MagangPengelola;
use App\Models\Notifikasi;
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
 * Absensi tahap A1 (docs/RANCANGAN-ABSENSI.md): saklar mati default, absen masuk / pulang dengan selfie + lokasi,
 * status dari shift, di luar area = menunggu persetujuan, lingkup magang terpisah, pantau magang hanya baca.
 */
class AbsensiTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 900;
    private const STAF = 501;
    private const STAF2 = 502;
    private const MAGANG = 601;
    private const ADMIN_MAGANG = 611;

    // area kantor uji
    private const LAT = -7.2575;
    private const LNG = 112.7521;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        $this->palsukanApi();
        $this->travelTo(Carbon::parse('2026-12-14 07:00:00')); // Senin
        foreach ([self::ADMIN => 'admin', self::STAF => 'staff', self::STAF2 => 'staff', self::MAGANG => 'magang', self::ADMIN_MAGANG => 'magang_admin'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role,
                'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([self::STAF, self::STAF2, self::MAGANG] as $id) {
            JadwalKerjaPola::create(['user_id' => $id, 'hari' => 1, 'jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00']);
        }
        MagangPengelola::create(['user_id' => self::ADMIN_MAGANG, 'status' => 'disetujui']);
        JadwalKerja::reset();
        DivisiMagang::reset();
        Absensi::reset();
    }

    protected function tearDown(): void
    {
        // cache statis jadwal / divisi / pengaturan tidak boleh terbawa ke tes lain (mis. rumus tagihan per shift)
        JadwalKerja::reset();
        DivisiMagang::reset();
        Absensi::reset();
        parent::tearDown();
    }

    private function admin()
    {
        return $this->masuk(self::ADMIN, 'admin', 'User ' . self::ADMIN);
    }

    private function nyalakan(): void
    {
        AbsenArea::create(['nama' => 'Kantor', 'lat' => self::LAT, 'lng' => self::LNG, 'radius_m' => 100]);
        Absensi::simpan(['absen_aktif' => '1']);
    }

    private function absen(int $uid, string $role, string $jenis, array $lokasi = [], string $cara = 'kamera')
    {
        return $this->masuk($uid, $role, "User {$uid}")->post(route('absen-saya.kirim', $jenis), [
            'foto' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
            'lat' => $lokasi[0] ?? self::LAT + 0.0002, 'lng' => $lokasi[1] ?? self::LNG, 'akurasi' => $lokasi[2] ?? 15,
            'cara' => $cara,
        ]);
    }

    public function test_saklar_mati_secara_default_dan_butuh_area_untuk_dinyalakan(): void
    {
        $this->assertFalse(Absensi::aktif());
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.index'))->assertNotFound();
        $this->masuk(self::STAF, 'staff')->get(route('jadwal-saya.index'))->assertOk()->assertDontSee('Absen Saya');

        $atur = ['absen_aktif' => '1', 'absen_toleransi_menit' => 10, 'absen_awal_min' => 10, 'absen_buka_menit' => 120,
            'absen_batas_pulang_jam' => 6, 'absen_akurasi_maks_m' => 100];
        $this->admin()->post(route('absensi.pengaturan'), $atur)->assertSessionHas('error', fn ($m) => str_contains($m, 'area kerja'));
        $this->assertFalse(Absensi::aktif());

        $this->admin()->post(route('absensi.area.store'), ['nama' => 'Kantor', 'titik' => 'https://www.google.com/maps?q=-7.2575,112.7521', 'radius_m' => 100, 'aktif' => 1])
            ->assertSessionHas('success');
        $this->assertEqualsWithDelta(-7.2575, AbsenArea::first()->lat, 0.00001);

        $this->admin()->post(route('absensi.pengaturan'), $atur)->assertSessionHas('success');
        Absensi::reset();
        $this->assertTrue(Absensi::aktif());
        $this->assertSame('2026-12-14', Absensi::get('absen_mulai'));
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.index'))->assertOk()->assertSee('Absen Saya')->assertSee('Kirim absen masuk');
    }

    public function test_status_masuk_dari_shift_dan_absen_pulang(): void
    {
        $this->nyalakan();
        $this->travelTo(Carbon::parse('2026-12-14 05:30:00'));
        $this->absen(self::STAF, 'staff', 'masuk')->assertSessionHas('error'); // belum dibuka (120 menit sebelum shift)

        $this->travelTo(Carbon::parse('2026-12-14 07:40:00'));
        $this->absen(self::STAF, 'staff', 'masuk')->assertSessionHas('success', fn ($m) => str_contains($m, 'lebih awal'));
        $a = AbsensiModel::where('user_id', self::STAF)->first();
        $this->assertSame(['awal', 20, 'sah'], [$a->status, $a->menit_awal, $a->masuk_sah]);
        $this->assertSame('2026-12-14', $a->tanggal->toDateString());
        Storage::disk('local')->assertExists($a->masuk_foto);
        $this->absen(self::STAF, 'staff', 'masuk')->assertSessionHas('error', fn ($m) => str_contains($m, 'absen pulang'));

        $this->travelTo(Carbon::parse('2026-12-14 08:25:00'));
        $this->absen(self::STAF2, 'staff', 'masuk')->assertSessionHas('success');
        $b = AbsensiModel::where('user_id', self::STAF2)->first();
        $this->assertSame(['telat', 25], [$b->status, $b->menit_telat]);

        $this->travelTo(Carbon::parse('2026-12-14 15:30:00'));
        $this->absen(self::STAF, 'staff', 'pulang')->assertSessionHas('success');
        $this->assertSame(30, $a->fresh()->menit_pulang_cepat);
        $this->absen(self::STAF, 'staff', 'pulang')->assertSessionHas('error');

        // rekap: STAF2 belum absen pulang, lewat 16:00 + 6 jam = lupa pulang
        $this->travelTo(Carbon::parse('2026-12-14 23:00:00'));
        $r = Absensi::rekapBulan(collect([(object) ['id' => self::STAF], (object) ['id' => self::STAF2]]), Carbon::parse('2026-12-01'));
        $this->assertSame(1, $r[self::STAF]['awal']);
        $this->assertSame(1, $r[self::STAF]['pulang_cepat']);
        $this->assertSame([1, 15, 1], [$r[self::STAF2]['telat'], $r[self::STAF2]['menit_telat'], $r[self::STAF2]['lupa_pulang']]);
    }

    public function test_lewat_setengah_shift_tidak_hadir_dan_rekap_harian(): void
    {
        $this->nyalakan();
        $this->travelTo(Carbon::parse('2026-12-14 09:00:00'));
        $this->admin()->get(route('absensi.index', ['tab' => 'hari']))->assertOk()->assertSee('Belum absen')->assertDontSee('User ' . self::MAGANG);

        $this->travelTo(Carbon::parse('2026-12-14 12:30:00'));
        $this->absen(self::STAF, 'staff', 'masuk')->assertSessionHas('success');
        $this->assertSame('tidak_hadir', AbsensiModel::where('user_id', self::STAF)->value('status'));
        $rekap = Absensi::rekapHari(collect([(object) ['id' => self::STAF], (object) ['id' => self::STAF2]]), today());
        $this->assertSame('tidak_hadir', $rekap[self::STAF2]['keadaan']);

        // setelah shift selesai tidak bisa absen masuk lagi
        $this->travelTo(Carbon::parse('2026-12-14 16:30:00'));
        $this->absen(self::STAF2, 'staff', 'masuk')->assertSessionHas('error');
    }

    public function test_di_luar_area_menunggu_persetujuan_admin(): void
    {
        $this->nyalakan();
        $this->travelTo(Carbon::parse('2026-12-14 07:55:00'));
        $this->absen(self::STAF, 'staff', 'masuk', [self::LAT + 0.02, self::LNG, 10])->assertSessionHas('warning', fn ($m) => str_contains($m, 'di luar area'));
        $a = AbsensiModel::where('user_id', self::STAF)->first();
        $this->assertSame('menunggu', $a->masuk_sah);
        $this->assertTrue(Notifikasi::where('user_id', self::ADMIN)->where('jenis', 'absensi')->exists());
        $this->assertFalse(Notifikasi::where('user_id', self::ADMIN_MAGANG)->exists());

        // tanpa lokasi + unggah foto juga menunggu
        $this->masuk(self::STAF2, 'staff')->post(route('absen-saya.kirim', 'masuk'), [
            'foto' => UploadedFile::fake()->image('s.jpg', 300, 300), 'cara' => 'unggah',
        ])->assertSessionHas('warning', fn ($m) => str_contains($m, 'lokasi tidak tersedia') && str_contains($m, 'kamera'));

        $this->admin()->get(route('absensi.index', ['tab' => 'menunggu']))->assertOk()->assertSee('User ' . self::STAF)->assertSee('Setujui');
        $this->admin()->post(route('absensi.putuskan', [$a->id, 'masuk']), ['keputusan' => 'ditolak'])->assertSessionHasErrors('catatan');
        $this->admin()->post(route('absensi.putuskan', [$a->id, 'masuk']), ['keputusan' => 'disetujui'])->assertSessionHas('success');
        $this->assertSame('disetujui', $a->fresh()->masuk_sah);
        $this->assertTrue(Notifikasi::where('user_id', self::STAF)->where('jenis', 'absensi')->exists());

        // foto: pemilik & admin boleh, rekan tidak
        $this->masuk(self::STAF, 'staff')->get(route('absensi.foto', [$a->id, 'masuk']))->assertOk();
        $this->admin()->get(route('absensi.foto', [$a->id, 'masuk']))->assertOk();
        $this->masuk(self::STAF2, 'staff')->get(route('absensi.foto', [$a->id, 'masuk']))->assertForbidden();
    }

    public function test_magang_dikelola_admin_magang_dan_dipantau_skytama_hanya_baca(): void
    {
        $this->nyalakan();
        $this->travelTo(Carbon::parse('2026-12-14 07:55:00'));
        $this->absen(self::MAGANG, 'magang', 'masuk', [self::LAT + 0.02, self::LNG, 10])->assertSessionHas('warning');
        $a = AbsensiModel::where('user_id', self::MAGANG)->first();
        $this->assertSame('magang', $a->divisi);
        $this->assertTrue(Notifikasi::where('user_id', self::ADMIN_MAGANG)->where('jenis', 'absensi')->exists());
        $this->assertFalse(Notifikasi::where('user_id', self::ADMIN)->where('jenis', 'absensi')->exists());

        // admin Skytama tidak bisa memutuskan absen magang, hanya memantau
        $this->admin()->post(route('absensi.putuskan', [$a->id, 'masuk']), ['keputusan' => 'disetujui'])->assertNotFound();
        $this->admin()->get(route('absensi.index', ['tab' => 'menunggu']))->assertOk()->assertDontSee('User ' . self::MAGANG);
        $this->admin()->get(route('pantau-absensi-magang.index', ['tab' => 'menunggu']))->assertOk()->assertSee('User ' . self::MAGANG)
            ->assertSee('hanya baca')->assertDontSee('Setujui');
        $this->admin()->get(route('absensi.foto', [$a->id, 'masuk']))->assertOk(); // izin absen.pantau_magang

        // admin magang memutuskan; area kerja hanya diatur admin Skytama, area khusus magang yang sudah ada tetap berlaku
        $am = fn () => $this->masuk(self::ADMIN_MAGANG, 'magang_admin', 'User ' . self::ADMIN_MAGANG);
        $am()->get(route('magang-absensi.index', ['tab' => 'menunggu']))->assertOk()->assertSee('User ' . self::MAGANG)->assertSee('Setujui');
        $am()->post(route('magang-absensi.putuskan', [$a->id, 'masuk']), ['keputusan' => 'disetujui'])->assertSessionHas('success');
        AbsenArea::create(['nama' => 'Lab magang', 'lat' => self::LAT + 0.02, 'lng' => self::LNG, 'radius_m' => 50, 'divisi' => 'magang']);
        $am()->get(route('magang-absensi.index', ['tab' => 'area']))->assertOk()->assertSee('Lab magang')->assertDontSee('Tambah area')->assertDontSee('Hapus area');
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('magang-absensi.area.store'));
        $am()->post('/magang/absensi-area', ['nama' => 'X', 'titik' => '-7,112', 'radius_m' => 50])->assertNotFound();
        $this->admin()->put(route('absensi.area.update', AbsenArea::where('nama', 'Lab magang')->value('id')), ['nama' => 'Lab magang', 'titik' => (self::LAT + 0.02) . ',' . self::LNG, 'radius_m' => 60, 'aktif' => 1])
            ->assertSessionHas('success');
        $this->assertSame(['magang', 60], [AbsenArea::where('nama', 'Lab magang')->value('divisi'), (int) AbsenArea::where('nama', 'Lab magang')->value('radius_m')]);
        $am()->post(route('absensi.pengaturan'), ['absen_aktif' => '0'])->assertForbidden();
        Absensi::reset();
        $this->assertTrue(Absensi::aktif());

        // area khusus magang tidak berlaku untuk staf Skytama
        $this->assertTrue(Absensi::cekArea(self::LAT + 0.02, self::LNG, 10, 'magang')['dalam']);
        $this->assertFalse(Absensi::cekArea(self::LAT + 0.02, self::LNG, 10, 'skytama')['dalam']);
    }

    public function test_shift_malam_dicatat_di_tanggal_mulai_shift(): void
    {
        $this->nyalakan();
        JadwalKerjaPola::where('user_id', self::STAF)->update(['jam_mulai' => '22:00:00', 'jam_selesai' => '06:00:00']);
        JadwalKerja::reset();
        $this->travelTo(Carbon::parse('2026-12-14 22:05:00'));
        $this->absen(self::STAF, 'staff', 'masuk')->assertSessionHas('success');
        $this->travelTo(Carbon::parse('2026-12-15 06:10:00'));
        $this->absen(self::STAF, 'staff', 'pulang')->assertSessionHas('success');
        $a = AbsensiModel::where('user_id', self::STAF)->first();
        $this->assertSame(['2026-12-14', 'tepat', 0], [$a->tanggal->toDateString(), $a->status, $a->menit_pulang_cepat]);
    }
}

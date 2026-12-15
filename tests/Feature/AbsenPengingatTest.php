<?php

namespace Tests\Feature;

use App\Models\AbsenArea;
use App\Models\AbsenCatatan;
use App\Models\AbsenIzin;
use App\Models\AbsenSapaan;
use App\Models\JadwalKerjaPola;
use App\Models\Notifikasi;
use App\Models\PengajuanIzin;
use App\Models\PushLangganan;
use App\Services\Absensi;
use App\Services\DivisiMagang;
use App\Services\JadwalKerja;
use App\Services\PengingatAbsen;
use App\Services\PushWeb;
use App\Services\SapaanAbsen;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Absensi tahap A4 (docs/RANCANGAN-ABSENSI.md §3.5–3.6): runner per menit (ingat, tegur, tidak hadir, lupa pulang),
 * langganan push web, sapaan web dari bank template.
 */
class AbsenPengingatTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 900;
    private const STAF = 501;
    private const STAF2 = 502;
    private const STAF3 = 503;

    private const LAT = -7.2575;
    private const LNG = 112.7521;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/uji-501';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        $this->palsukanApi();
        config(['webpush.public_key' => 'BKunciPublikUji', 'webpush.private_key' => 'kunci-privat-uji']);
        PushWeb::palsukan();
        $this->travelTo(Carbon::parse('2026-12-14 07:00:00')); // Senin
        foreach ([self::ADMIN => 'admin', self::STAF => 'staff', self::STAF2 => 'staff', self::STAF3 => 'staff'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role,
                'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([self::STAF, self::STAF2, self::STAF3] as $id) {
            foreach ([1, 2] as $hari) { // Senin & Selasa 08:00-16:00
                JadwalKerjaPola::create(['user_id' => $id, 'hari' => $hari, 'jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00']);
            }
        }
        AbsenArea::create(['nama' => 'Kantor', 'lat' => self::LAT, 'lng' => self::LNG, 'radius_m' => 100]);
        JadwalKerja::reset();
        DivisiMagang::reset();
        Absensi::reset();
        PengingatAbsen::reset();
        Absensi::simpan(['absen_aktif' => '1']);
    }

    protected function tearDown(): void
    {
        JadwalKerja::reset();
        DivisiMagang::reset();
        Absensi::reset();
        PengingatAbsen::reset();
        parent::tearDown();
    }

    private function absen(int $uid, string $jenis = 'masuk')
    {
        return $this->masuk($uid, 'staff', "User {$uid}")->post(route('absen-saya.kirim', $jenis), [
            'foto' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
            'lat' => self::LAT, 'lng' => self::LNG, 'akurasi' => 10, 'cara' => 'kamera',
        ]);
    }

    private function jalan(string $jam): array
    {
        $this->travelTo(Carbon::parse('2026-12-14 ' . $jam));

        return PengingatAbsen::jalankan();
    }

    private function lonceng(int $uid, string $judul): int
    {
        return Notifikasi::where('user_id', $uid)->where('judul', 'like', $judul . '%')->count();
    }

    public function test_langganan_push_simpan_uji_dan_henti(): void
    {
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.index'))->assertOk()->assertSee('Notifikasi pengingat absen')->assertSee(route('absen-saya.push.langgan'));
        $this->masuk(self::STAF, 'staff')->postJson(route('absen-saya.push.langgan'), ['endpoint' => 'http://tidak-aman.test/x', 'keys' => ['p256dh' => 'a', 'auth' => 'b']])
            ->assertUnprocessable();
        $this->masuk(self::STAF, 'staff')->postJson(route('absen-saya.push.langgan'), ['endpoint' => self::ENDPOINT, 'keys' => ['p256dh' => 'p', 'auth' => 'a']])->assertOk();
        $this->masuk(self::STAF, 'staff')->postJson(route('absen-saya.push.langgan'), ['endpoint' => self::ENDPOINT, 'keys' => ['p256dh' => 'p2', 'auth' => 'a2']])->assertOk();
        $this->assertSame(1, PushLangganan::count()); // endpoint sama = diperbarui, bukan dobel
        $this->assertSame('p2', PushLangganan::first()->p256dh);

        $this->masuk(self::STAF, 'staff')->postJson(route('absen-saya.push.uji'))->assertJson(['ok' => true, 'perangkat' => 1]);
        $this->assertSame('Uji notifikasi absensi', PushWeb::terkirim()[0]['judul']);

        $this->masuk(self::STAF2, 'staff')->postJson(route('absen-saya.push.henti'), ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(1, PushLangganan::count()); // bukan miliknya
        $this->masuk(self::STAF, 'staff')->postJson(route('absen-saya.push.henti'), ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(0, PushLangganan::count());
    }

    public function test_tanpa_kunci_vapid_push_dilewati_tapi_lonceng_tetap(): void
    {
        config(['webpush.public_key' => null]);
        $this->masuk(self::STAF, 'staff')->get(route('absen-saya.index'))->assertOk()->assertDontSee('Notifikasi pengingat absen');
        PushLangganan::create(['user_id' => self::STAF, 'endpoint' => self::ENDPOINT, 'endpoint_hash' => hash('sha256', self::ENDPOINT), 'p256dh' => 'p', 'auth' => 'a']);
        $this->assertSame(1, $this->jalan('07:46:00')['ingat'] > 0 ? 1 : 0);
        $this->assertSame(1, $this->lonceng(self::STAF, 'Segera absen masuk'));
        $this->assertSame([], PushWeb::terkirim());
    }

    public function test_runner_ingat_tegur_tidak_hadir_lupa_pulang_sekali_saja(): void
    {
        PushLangganan::create(['user_id' => self::STAF, 'endpoint' => self::ENDPOINT, 'endpoint_hash' => hash('sha256', self::ENDPOINT), 'p256dh' => 'p', 'auth' => 'a']);
        // STAF2 izin telat (menunggu): tidak diingatkan / ditegur
        AbsenIzin::create(['user_id' => self::STAF2, 'divisi' => 'skytama', 'tanggal' => '2026-12-14', 'jenis' => 'telat', 'jam_tiba' => '10:00', 'alasan' => 'Ban bocor', 'status' => 'menunggu']);

        $this->assertSame(0, $this->jalan('07:40:00')['ingat']); // belum masuk rentang 15 menit
        $this->assertSame(2, $this->jalan('07:46:00')['ingat']); // STAF & STAF3
        $this->assertSame(0, $this->jalan('07:47:00')['ingat']); // sekali saja
        $this->assertSame(1, $this->lonceng(self::STAF, 'Segera absen masuk'));
        $this->assertSame(0, $this->lonceng(self::STAF2, 'Segera absen masuk'));
        $this->assertSame([self::STAF], array_column(PushWeb::terkirim(), 'user_id'));

        $this->travelTo(Carbon::parse('2026-12-14 07:55:00'));
        $this->absen(self::STAF3)->assertSessionHas('success');

        $this->assertSame(0, $this->jalan('08:09:00')['tegur']); // masih dalam toleransi 10 menit
        $this->assertSame(1, $this->jalan('08:11:00')['tegur']); // hanya STAF
        $this->assertSame(0, $this->jalan('08:30:00')['tegur']);
        $this->assertSame(1, $this->lonceng(self::STAF, 'Anda belum absen masuk'));

        $h = $this->jalan('12:01:00'); // lewat setengah shift
        $this->assertSame(1, $h['tidak_hadir']);
        $this->assertTrue(AbsenCatatan::where('user_id', self::STAF)->where('jenis', 'tidak_hadir')->exists());
        $this->assertFalse(AbsenCatatan::where('user_id', self::STAF2)->exists()); // izin: belum tidak hadir
        $this->assertSame(1, $this->lonceng(self::ADMIN, '1 staf tidak hadir'));
        $this->assertSame(0, $this->jalan('12:02:00')['tidak_hadir']);

        $this->assertSame(0, $this->jalan('21:59:00')['lupa_pulang']);
        $h = $this->jalan('22:01:00'); // shift selesai 16:00 + batas 6 jam
        $this->assertSame(1, $h['lupa_pulang']);
        $this->assertTrue(AbsenCatatan::where('user_id', self::STAF3)->where('jenis', 'lupa_pulang')->exists());
        $this->assertSame(1, $this->lonceng(self::STAF3, 'Catatan absen'));

        // perintah terjadwal berjalan tanpa error; absensi mati = tidak melakukan apa pun
        $this->artisan('absen:jalankan')->assertSuccessful();
        Absensi::simpan(['absen_aktif' => '0']);
        $this->travelTo(Carbon::parse('2026-12-15 07:50:00'));
        $this->assertSame(0, PengingatAbsen::jalankan()['ingat']);
    }

    public function test_pengingat_bisa_dimatikan(): void
    {
        Absensi::simpan(['absen_ingat_menit' => '0', 'absen_tegur_aktif' => '0']);
        $this->assertSame(0, $this->jalan('07:50:00')['ingat']);
        $this->assertSame(0, $this->jalan('08:20:00')['tegur']);
        $this->assertSame(0, Notifikasi::where('user_id', self::STAF)->count());
    }

    public function test_sapaan_pagi_awal_sakit_dan_kembali(): void
    {
        AbsenSapaan::query()->delete();
        AbsenSapaan::insert([
            ['jenis' => 'pagi', 'teks' => 'Pagi {nama}, shift mulai {jam}', 'aktif' => true],
            ['jenis' => 'awal', 'teks' => 'Datang awal pukul {jam}', 'aktif' => true],
            ['jenis' => 'tepat', 'teks' => 'Tepat waktu', 'aktif' => true],
            ['jenis' => 'sakit', 'teks' => 'Lekas sembuh sampai {sampai}', 'aktif' => true],
            ['jenis' => 'kembali', 'teks' => 'Selamat datang kembali {nama}', 'aktif' => true],
            ['jenis' => 'kembali', 'teks' => 'Senang Anda kembali', 'aktif' => false],
        ]);
        $this->travelTo(Carbon::parse('2026-12-14 06:30:00'));
        $this->assertNull(SapaanAbsen::untuk(self::STAF)); // di luar rentang 60 menit
        $this->travelTo(Carbon::parse('2026-12-14 07:30:00'));
        $this->assertSame(['jenis' => 'pagi', 'teks' => 'Pagi User, shift mulai 08:00'], SapaanAbsen::untuk(self::STAF));
        $this->masuk(self::STAF, 'staff', 'User 501')->get(route('absen-saya.index'))->assertSee('shift mulai 08:00');

        Absensi::simpan(['absen_sapaan_pagi' => '0']);
        $this->assertNull(SapaanAbsen::untuk(self::STAF));

        $this->absen(self::STAF)->assertSessionHas('success');
        $this->assertSame(['jenis' => 'awal', 'teks' => 'Datang awal pukul 07:30'], SapaanAbsen::untuk(self::STAF));

        // STAF2 sakit Senin, kembali Selasa
        PengajuanIzin::create(['user_id' => self::STAF2, 'jenis' => 'sakit', 'mulai' => '2026-12-14', 'selesai' => '2026-12-14', 'alasan' => 'Demam', 'status' => 'disetujui']);
        $this->assertSame(['jenis' => 'sakit', 'teks' => 'Lekas sembuh sampai 14-12-2026'], SapaanAbsen::untuk(self::STAF2));
        $this->travelTo(Carbon::parse('2026-12-15 09:00:00'));
        $this->assertSame(['jenis' => 'kembali', 'teks' => 'Selamat datang kembali User'], SapaanAbsen::untuk(self::STAF2));
    }

    public function test_admin_kelola_bank_sapaan(): void
    {
        $admin = fn () => $this->masuk(self::ADMIN, 'admin');
        $admin()->get(route('absensi.index', ['tab' => 'sapaan']))->assertOk()->assertSee('Sapaan di halaman Absen Saya')->assertSee('Selamat bekerja kembali');
        $admin()->post(route('absensi.sapaan.store'), ['jenis' => 'pagi', 'teks' => 'Kalimat baru {nama}'])->assertSessionHas('success');
        $s = AbsenSapaan::where('teks', 'Kalimat baru {nama}')->first();
        $this->assertNotNull($s);
        $admin()->put(route('absensi.sapaan.update', $s->id), ['teks' => 'Kalimat diubah', 'aktif' => '0'])->assertSessionHas('success');
        $this->assertSame(['Kalimat diubah', false], [$s->fresh()->teks, $s->fresh()->aktif]);
        $admin()->post(route('absensi.sapaan.store'), ['saklar' => 1, 'nyala' => ['pagi', 'tepat']])->assertSessionHas('success');
        $this->assertSame(['1', '1', '0'], [Absensi::get('absen_sapaan_pagi'), Absensi::get('absen_sapaan_tepat'), Absensi::get('absen_sapaan_kembali')]);
        $admin()->delete(route('absensi.sapaan.destroy', $s->id))->assertSessionHas('success');
        $this->assertNull($s->fresh());

        $this->masuk(self::STAF, 'staff')->post(route('absensi.sapaan.store'), ['jenis' => 'pagi', 'teks' => 'x'])->assertForbidden();

        $admin()->post(route('absensi.pengaturan'), [
            'absen_aktif' => '1', 'absen_toleransi_menit' => 10, 'absen_awal_min' => 10, 'absen_buka_menit' => 120, 'absen_batas_pulang_jam' => 6,
            'absen_akurasi_maks_m' => 100, 'absen_ingat_menit' => 20, 'absen_tegur_aktif' => '0', 'absen_sapaan_pagi_menit' => 45,
        ])->assertSessionHas('success');
        $this->assertSame(['20', '0', '45'], [Absensi::get('absen_ingat_menit'), Absensi::get('absen_tegur_aktif'), Absensi::get('absen_sapaan_pagi_menit')]);
    }

    public function test_perintah_vapid_menampilkan_kunci(): void
    {
        config(['webpush.public_key' => null]);
        if (PHP_OS_FAMILY === 'Windows' && ! getenv('OPENSSL_CONF')) {
            // OpenSSL XAMPP tanpa openssl.cnf tidak bisa membuat kunci EC: perintah memberi petunjuk, bukan error mentah
            $this->artisan('absen:vapid')->expectsOutputToContain('OPENSSL_CONF')->assertFailed();

            return;
        }
        $this->artisan('absen:vapid')->expectsOutputToContain('VAPID_PUBLIC_KEY=')->assertSuccessful();
    }
}

<?php

namespace Tests\Feature;

use App\Models\JadwalKerjaTanggal;
use App\Models\ShiftKerja;
use App\Services\JadwalKerja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Akun nonaktif tidak muncul di pilihan / inputan user (Role, Jadwal Shift, KPI), tetapi riwayat tetap menampilkannya.
 * Status mirror disegarkan dari gudang (UserMirror::segarkanStatus).
 */
class UserNonaktifPilihanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        foreach ([701 => 'aktif', 702 => 'nonaktif', 703 => null] as $id => $status) {
            DB::table('users')->insert(['id' => $id, 'name' => "Teknisi {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x',
                'role' => 'staff', 'status' => $status]);
        }
    }

    public function test_halaman_role_menyembunyikan_akun_nonaktif(): void
    {
        $res = $this->masuk(1, 'superadmin', 'Super')->get(route('peran.index'))->assertOk();
        $this->assertSame(['Teknisi 701', 'Teknisi 703'], $res->viewData('users')->pluck('name')->intersect(['Teknisi 701', 'Teknisi 702', 'Teknisi 703'])->values()->all());
        $res->assertSee('1 akun')->assertSee('data-toggle-nonaktif', false);
        $this->assertSame(2, $res->viewData('jumlahPerPeran')['staff'], 'akun nonaktif tidak dihitung');

        $this->masuk(1, 'superadmin', 'Super')->get(route('peran.index', ['nonaktif' => 1]))->assertOk()
            ->assertSee('Teknisi 702')->assertSee('>nonaktif</span>', false);
    }

    public function test_status_dari_gudang_disegarkan_saat_halaman_role_dibuka(): void
    {
        // mirror lokal masih "aktif", di gudang sudah dinonaktifkan
        $this->palsukanApi(['/api/get-user/701' => Http::response(['id' => 701, 'name' => 'Teknisi 701', 'email' => 'u701@uji.test',
            'role' => 'staff', 'status' => 'nonaktif'])]);

        $nama = $this->masuk(1, 'superadmin', 'Super')->get(route('peran.index'))->assertOk()->viewData('users')->pluck('name');

        $this->assertNotContains('Teknisi 701', $nama);
        $this->assertSame('nonaktif', DB::table('users')->where('id', 701)->value('status'));
    }

    public function test_sesi_terputus_setelah_status_gudang_disegarkan(): void
    {
        $this->palsukanApi(['/api/get-user/701' => Http::response(['id' => 701, 'name' => 'Teknisi 701', 'email' => 'u701@uji.test',
            'role' => 'staff', 'status' => 'nonaktif'])]);

        // request pertama masih lolos; setelah respons terkirim status semua user disegarkan dari gudang
        $this->masuk(701, 'staff')->get('/teknisi')->assertOk();
        $this->assertSame('nonaktif', DB::table('users')->where('id', 701)->value('status'));
        $this->masuk(701, 'staff')->get('/teknisi')->assertRedirect(route('login'));
    }

    public function test_jadwal_shift_tanpa_akun_nonaktif_tetapi_riwayat_tetap(): void
    {
        $s = ShiftKerja::create(['nama' => 'Shift 1', 'jam_mulai' => '08:00:00', 'jam_selesai' => '17:00:00', 'aktif' => true]);
        foreach ([701, 702] as $id) {
            JadwalKerjaTanggal::create(['user_id' => $id, 'tanggal' => now()->toDateString(), 'status' => 'kerja', 'shift_kerja_id' => $s->id, 'sumber' => 'admin']);
        }
        JadwalKerja::reset();

        $res = $this->masuk(1, 'superadmin', 'Super')->get(route('jadwal-kerja.index', ['semua' => 1]))->assertOk();

        $this->assertNotContains(702, $res->viewData('semuaPengguna')->pluck('id')->all(), 'pilihan pengguna');
        $this->assertNotContains(702, $res->viewData('pengguna')->pluck('id')->all(), 'daftar jadwal tetap');
        $this->assertSame([701], $res->viewData('anggota')->pluck('id')->all(), 'kalender');
        $this->assertContains(702, $res->viewData('tanggal')->pluck('user_id')->map(fn ($x) => (int) $x)->all(), 'riwayat isian tetap');
        $this->assertSame('Teknisi 702', $res->viewData('nama')[702], 'nama di riwayat tetap ada');
    }

    public function test_pilihan_skema_kpi_tanpa_akun_nonaktif(): void
    {
        $res = $this->masuk(1, 'superadmin', 'Super')->get(route('kpi-skema.index', ['semua' => 1]))->assertOk();
        $ids = $res->viewData('pengguna')->pluck('id')->merge($res->viewData('tersembunyi')->pluck('id'))->all();

        $this->assertContains(701, $ids);
        $this->assertContains(703, $ids);
        $this->assertNotContains(702, $ids);
    }

    public function test_inputan_untuk_akun_nonaktif_ditolak(): void
    {
        $s = ShiftKerja::create(['nama' => 'Shift 1', 'jam_mulai' => '08:00:00', 'jam_selesai' => '17:00:00', 'aktif' => true]);
        $admin = fn () => $this->masuk(1, 'superadmin', 'Super');

        $admin()->post(route('jadwal-kerja.tanggal.store'), ['user_id' => 702, 'tanggal' => '2026-12-10', 'status' => 'libur'])->assertSessionHasErrors('user_id');
        $admin()->post(route('jadwal-kerja.batch'), ['user_id' => [702], 'dari' => '2026-12-10', 'sampai' => '2026-12-11', 'nilai' => 'L'])->assertSessionHasErrors('user_id.0');
        $admin()->post(route('jadwal-kerja.pola', 702), ['hari' => [1 => $s->id]])->assertSessionHas('error');
        $this->assertSame(0, DB::table('jadwal_kerja_pola')->where('user_id', 702)->count() + DB::table('jadwal_kerja_tanggal')->where('user_id', 702)->count());

        $admin()->put(route('peran.atur-user', 702), ['peran_kode' => 'admin'])->assertSessionHas('error');
        $this->assertSame(0, DB::table('peran_user')->where('user_id', 702)->count());

        // akun aktif tetap bisa
        $admin()->post(route('jadwal-kerja.tanggal.store'), ['user_id' => 701, 'tanggal' => '2026-12-10', 'status' => 'libur'])->assertSessionHas('success');
    }
}

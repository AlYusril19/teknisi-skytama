<?php

namespace Tests\Feature;

use App\Models\MagangPengelola;
use App\Models\Peran;
use App\Models\PeranUser;
use App\Services\DivisiMagang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Kelola user magang (izin magang.user): pindah anggota magang antara Magang dan Admin magang tanpa superadmin.
 * Role pengguna non-magang tetap hanya bisa diubah superadmin.
 */
class KelolaUserMagangTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->palsukanApi();
        foreach ([1 => 'admin', 601 => 'magang', 602 => 'magang', 603 => 'staff', 610 => 'magang_admin', 611 => 'magang_admin', 612 => 'magang'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role,
                'status' => $id === 612 ? 'nonaktif' : 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        }
        MagangPengelola::create(['user_id' => 611, 'status' => 'disetujui']);
        DivisiMagang::reset();
    }

    private function adminSkytama(): static
    {
        return $this->masuk(1, 'admin', 'Admin Skytama');
    }

    private function atur(int $user, string $kode)
    {
        return $this->from(route('magang-user.index'))->put(route('magang-user.peran', $user), ['peran_kode' => $kode]);
    }

    public function test_migrasi_memberi_izin_ke_admin_dan_admin_magang(): void
    {
        $this->assertContains('magang.user', Peran::where('kode', 'admin')->value('izin'));
        $this->assertContains('magang.user', Peran::where('kode', 'magang_admin')->value('izin'));
        $this->assertNotContains('magang.user', Peran::where('kode', 'staff')->value('izin') ?? []);
    }

    public function test_admin_skytama_menaikkan_dan_menurunkan_anggota_magang(): void
    {
        $this->adminSkytama()->get(route('magang-user.index'))->assertOk()
            ->assertSee('User 601')->assertDontSee('User 603')->assertDontSee('User 612')
            ->assertSee(route('magang-user.peran', 601));

        $this->adminSkytama()->atur(601, 'magang_admin')->assertSessionHas('success');
        $this->assertSame('magang_admin', PeranUser::where('user_id', 601)->value('peran_kode'));

        // diturunkan lagi = sama dengan role gudang: penimpaan dihapus
        $this->adminSkytama()->atur(601, 'magang')->assertSessionHas('success');
        $this->assertFalse(PeranUser::where('user_id', 601)->exists());

        // admin magang yang sudah disetujui diturunkan admin Skytama: penunjukannya dicabut
        $this->adminSkytama()->atur(611, 'magang')->assertSessionHas('success');
        $this->assertSame('magang', PeranUser::where('user_id', 611)->value('peran_kode'));
        $this->assertSame('dicabut', MagangPengelola::where('user_id', 611)->value('status'));
        $this->assertDatabaseHas('audit_log', ['aksi' => 'magang.atur_role']);
    }

    public function test_tidak_bisa_menyentuh_user_non_magang_atau_role_lain(): void
    {
        $this->adminSkytama()->atur(603, 'magang_admin')->assertSessionHas('error');
        $this->assertFalse(PeranUser::where('user_id', 603)->exists());

        $this->adminSkytama()->atur(601, 'admin')->assertSessionHasErrors('peran_kode');
        $this->adminSkytama()->atur(612, 'magang_admin')->assertSessionHas('error'); // akun nonaktif
        $this->assertFalse(PeranUser::exists());
    }

    public function test_admin_magang_harus_disetujui_dan_tidak_bisa_menurunkan_admin_disetujui(): void
    {
        // belum disetujui: halaman dialihkan, aksi ditolak
        $this->masuk(610, 'magang_admin')->get(route('magang-user.index'))->assertRedirect(route('divisi-magang.index'));
        $this->masuk(610, 'magang_admin')->atur(601, 'magang_admin')->assertForbidden();

        // sudah disetujui: bisa menaikkan anggota magang
        $this->masuk(611, 'magang_admin')->get(route('magang-user.index'))->assertOk()->assertSee('User 602');
        $this->masuk(611, 'magang_admin')->atur(602, 'magang_admin')->assertSessionHas('success');
        $this->assertSame('magang_admin', PeranUser::where('user_id', 602)->value('peran_kode'));
        // tapi bukan role sendiri
        $this->masuk(611, 'magang_admin')->atur(611, 'magang')->assertSessionHas('error');

        // admin magang disetujui lain hanya bisa diturunkan admin Skytama
        MagangPengelola::create(['user_id' => 610, 'status' => 'disetujui']);
        $this->masuk(611, 'magang_admin')->atur(610, 'magang')->assertSessionHas('error');
        $this->assertFalse(PeranUser::where('user_id', 610)->exists());
    }

    public function test_ringkasan_magang_tampil_dengan_tautan_user_magang(): void
    {
        // admin magang disetujui: tautan User Magang muncul; belum disetujui: halaman tetap terbuka tanpa tautan
        $this->masuk(611, 'magang_admin')->get(route('divisi-magang.index'))->assertOk()
            ->assertSee('Anggota divisi magang')->assertSee(route('magang-user.index'));
        $this->masuk(610, 'magang_admin')->get(route('divisi-magang.index'))->assertOk()
            ->assertSee('Ajukan diri sebagai admin magang')->assertDontSee('>User Magang</a>', false);
        $this->adminSkytama()->get(route('divisi-magang.evaluasi'))->assertOk()->assertSee(route('magang-user.index'));
    }

    public function test_tanpa_izin_tidak_bisa_masuk(): void
    {
        $this->masuk(601, 'magang')->get(route('magang-user.index'))->assertRedirect();
        $this->masuk(601, 'magang')->atur(602, 'magang_admin')->assertForbidden();
        $this->masuk(5, 'operator')->atur(602, 'magang_admin')->assertForbidden();
        $this->assertFalse(PeranUser::exists());
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Akun mitra yang belum pernah login (belum ada di mirror users) tetap bisa dikelola admin:
 * mirror diisi dari gudang GET /api/get-user-mitra (UserMirror::syncMitra).
 */
class MitraBelumLoginTest extends TestCase
{
    use RefreshDatabase;

    private function mitraGudang(): array
    {
        return [
            ['id' => 801, 'name' => 'Mitra Baru', 'email' => 'mitra801@uji.test', 'role' => 'mitra', 'status' => 'aktif'],
            ['id' => 802, 'name' => 'Mitra Lama Nonaktif', 'email' => 'mitra802@uji.test', 'role' => 'mitra', 'status' => 'nonaktif'],
            ['id' => 803, 'name' => 'Salah Role', 'email' => 'staf803@uji.test', 'role' => 'staff', 'status' => 'aktif'],
        ];
    }

    public function test_mitra_belum_login_muncul_di_booking_admin_beserta_pelanggannya(): void
    {
        $this->palsukanApi([
            '/api/get-user-mitra' => Http::response($this->mitraGudang()),
            '/api/get-customer' => Http::response([['id' => 51, 'nama' => 'Pelanggan A', 'mitra_id' => 801, 'status' => 'aktif']]),
        ]);
        $this->assertFalse(DB::table('users')->where('id', 801)->exists());

        $res = $this->masuk(1, 'superadmin', 'Super')->get(route('booking-admin.create'))->assertOk();

        $this->assertSame([801 => 'Mitra Baru'], $res->viewData('mitra'), 'mitra nonaktif & role lain tidak ditawarkan');
        $this->assertSame([801 => [51 => 'Pelanggan A']], $res->viewData('pelangganPerMitra'));
        $this->assertNull(DB::table('users')->where('id', 801)->value('last_login_at'), 'bukan login: last_login_at tetap kosong');
        $this->assertFalse(DB::table('users')->where('id', 803)->exists(), 'akun non-mitra tidak disalin lewat jalur ini');
    }

    public function test_halaman_role_menampilkan_mitra_belum_login_dan_mitra_baru_langsung_muncul(): void
    {
        $daftar = $this->mitraGudang();
        $this->palsukanApi(['/api/get-user-mitra' => function () use (&$daftar) {
            return Http::response($daftar);
        }]);

        $nama = $this->masuk(1, 'superadmin', 'Super')->get(route('peran.index'))->assertOk()->viewData('users')->pluck('name');
        $this->assertContains('Mitra Baru', $nama);
        $this->assertNotContains('Mitra Lama Nonaktif', $nama);

        // mitra dibuat di gudang sesudah halaman pertama dibuka: tidak perlu menunggu jeda cache
        $daftar[] = ['id' => 804, 'name' => 'Mitra Barusan Dibuat', 'email' => 'mitra804@uji.test', 'role' => 'mitra', 'status' => 'aktif'];
        $nama = $this->masuk(1, 'superadmin', 'Super')->get(route('peran.index'))->assertOk()->viewData('users')->pluck('name');
        $this->assertContains('Mitra Barusan Dibuat', $nama);
    }

    public function test_gudang_gagal_diberi_jeda_supaya_tidak_dipanggil_di_setiap_halaman(): void
    {
        $this->palsukanApi(['/api/get-user-mitra' => Http::response('error', 500)]);

        $this->masuk(1, 'superadmin', 'Super')->get(route('peran.index'))->assertOk();
        $this->masuk(1, 'superadmin', 'Super')->get(route('peran.index'))->assertOk();
        $panggil = collect($this->kirimanGudang)->filter(fn ($k) => str_ends_with($k[1], '/api/get-user-mitra'))->count();
        $this->assertSame(1, $panggil);
    }

    public function test_gudang_lama_tanpa_endpoint_tetap_memakai_mirror(): void
    {
        DB::table('users')->insert(['id' => 810, 'name' => 'Mitra Pernah Login', 'email' => 'm810@uji.test', 'password' => 'x', 'role' => 'mitra', 'status' => 'aktif']);
        $this->palsukanApi(['/api/get-user-mitra' => Http::response(['message' => 'Not Found'], 404)]);

        $res = $this->masuk(1, 'superadmin', 'Super')->get(route('booking-admin.create'))->assertOk();

        $this->assertSame([810 => 'Mitra Pernah Login'], $res->viewData('mitra'));
    }
}

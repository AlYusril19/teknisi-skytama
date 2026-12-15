<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Popup profil rekan (klik foto/nama di komentar): data kerja saja, mitra tidak bisa melihat sesama mitra. */
class ProfilRekanTest extends TestCase
{
    use RefreshDatabase;

    private function gudang(array $user): void
    {
        $this->palsukanApi(['/api/get-user/'.$user['id'] => Http::response($user + [
            'alamat' => 'Jl. Rahasia 9', 'tanggal_lahir' => '1990-01-01', 'id_telegram' => '555',
        ])]);
    }

    public function test_rekan_melihat_data_kerja_tanpa_data_pribadi(): void
    {
        $this->gudang(['id' => 701, 'name' => 'Sari Teknisi', 'email' => 'sari@uji.test', 'nohp' => '0812', 'role' => 'teknisi', 'status' => 'aktif', 'photo' => 'photos/sari.jpg']);

        $res = $this->masuk(700, 'teknisi')->getJson('/profil-rekan/701')->assertOk()
            ->assertJson(['id' => 701, 'name' => 'Sari Teknisi', 'email' => 'sari@uji.test', 'nohp' => '0812', 'status' => 'aktif'])
            ->assertJsonMissingPath('alamat')->assertJsonMissingPath('tanggal_lahir')->assertJsonMissingPath('id_telegram');
        $this->assertStringEndsWith('/storage/photos/sari.jpg', $res->json('photo'));
        $this->assertNotEmpty($res->json('role'));
    }

    public function test_mitra_tidak_bisa_melihat_sesama_mitra_tapi_bisa_staf(): void
    {
        $this->gudang(['id' => 702, 'name' => 'Mitra Lain', 'role' => 'mitra', 'status' => 'aktif']);
        $this->masuk(703, 'mitra')->getJson('/profil-rekan/702')->assertForbidden();

        $this->gudang(['id' => 704, 'name' => 'Admin', 'role' => 'admin', 'status' => 'aktif']);
        $this->masuk(703, 'mitra')->getJson('/profil-rekan/704')->assertOk()->assertJson(['name' => 'Admin']);
    }

    public function test_user_tidak_ada_404_dan_belum_login_ditolak(): void
    {
        $this->palsukanApi(['/api/get-user/799' => Http::response(['message' => 'not found'], 404)]);
        $this->masuk(700, 'teknisi')->getJson('/profil-rekan/799')->assertNotFound();
    }

    public function test_belum_login_ditolak(): void
    {
        $this->palsukanApi();
        $this->get('/profil-rekan/701')->assertRedirect();
        $this->assertEmpty($this->kirimanGudang);
    }

    public function test_modal_ada_di_layout(): void
    {
        \App\Models\User::forceCreate(['id' => 705, 'name' => 'Budi', 'email' => 'u705@uji.test', 'password' => 'x', 'role' => 'admin', 'status' => 'aktif']);
        $this->palsukanApi();
        $this->masuk(705, 'admin', 'Budi')->get('/admin/create?menu=account')->assertOk()->assertSee('modalProfilRekan');
    }
}

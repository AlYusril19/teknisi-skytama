<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Ganti foto profil: lewat server, dikompres ke JPEG < 2 MB, lalu diteruskan ke Gudang. */
class FotoProfilTest extends TestCase
{
    use RefreshDatabase;

    private array $kiriman = [];

    protected function setUp(): void
    {
        parent::setUp();
        User::forceCreate(['id' => 501, 'name' => 'Budi', 'email' => 'u501@uji.test', 'password' => 'x', 'role' => 'staff', 'status' => 'aktif', 'photo' => 'photos/lama.png']);
    }

    private function gudang(int $status = 200, array $body = ['message' => 'ok', 'photo_url' => '/storage/photos/baru.jpg'], string $fotoGudang = 'photos/baru.jpg'): void
    {
        $this->palsukanApi([
            '/api/user/profile-update' => function ($req) use ($status, $body) {
                $this->kiriman[] = $req;

                return Http::response($body, $status);
            },
            '/api/get-user/501' => Http::response(['id' => 501, 'name' => 'Budi', 'email' => 'u501@uji.test', 'role' => 'staff', 'status' => 'aktif', 'photo' => $fotoGudang]),
        ]);
    }

    public function test_foto_besar_dikompres_lalu_diteruskan_ke_gudang(): void
    {
        $this->gudang();
        // foto kamera HP besar (> 2 MB), dulu ditolak
        $foto = UploadedFile::fake()->image('kamera.png', 4000, 3000)->size(6000);

        $this->masuk(501, 'staff', 'Budi')->postJson(route('profil.foto'), ['photo' => $foto])
            ->assertOk()->assertJsonPath('message', 'Foto profil berhasil diperbarui!');

        $this->assertCount(1, $this->kiriman);
        $req = $this->kiriman[0];
        $this->assertSame('POST', $req->method());
        $this->assertTrue($req->hasHeader('Authorization', 'Bearer tok-uji'));
        $berkas = collect($req->data())->firstWhere('name', 'photo');
        $this->assertNotNull($berkas);
        $this->assertSame('PUT', collect($req->data())->firstWhere('name', '_method')['contents']);
        $info = getimagesizefromstring($berkas['contents']);
        $this->assertSame(IMAGETYPE_JPEG, $info[2], 'Gudang hanya menerima jpeg/png/gif, bukan WebP');
        $this->assertLessThanOrEqual(600, max($info[0], $info[1]));
        $this->assertLessThan(2000 * 1024, strlen($berkas['contents']));

        // mirror lokal ikut memakai foto baru (foto lama sudah dihapus Gudang)
        $this->assertSame('photos/baru.jpg', User::find(501)->photo);
    }

    public function test_penolakan_gudang_dan_berkas_bukan_gambar(): void
    {
        $this->gudang(422, ['message' => 'The photo must be an image.'], 'photos/lama.png');
        $this->masuk(501, 'staff')->postJson(route('profil.foto'), ['photo' => UploadedFile::fake()->image('a.jpg', 800, 800)])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'The photo must be an image.'));
        $this->assertSame('photos/lama.png', User::find(501)->photo, 'gagal: data lama tidak berubah');

        $this->masuk(501, 'staff')->postJson(route('profil.foto'), ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
            ->assertStatus(422);
        $this->assertCount(1, $this->kiriman, 'berkas bukan gambar tidak dikirim ke Gudang');
    }

    public function test_token_gudang_tidak_lagi_tampil_di_halaman(): void
    {
        $this->gudang();
        $this->masuk(501, 'staff')->get('/teknisi')->assertOk()->assertDontSee('tok-uji')->assertDontSee('apiToken');
    }
}

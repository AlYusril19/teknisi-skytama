<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UserMirror;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * API gudang dibatasi 60 request/menit per IP (semua user web ini berbagi IP server). Saat jatah habis gudang
 * membalas 429 berupa halaman HTML: halaman profil tidak boleh error dan foto tidak boleh "hilang".
 */
class ProfilGudangGagalTest extends TestCase
{
    use RefreshDatabase;

    private const HTML_429 = '<!DOCTYPE html><html><body>Too Many Requests</body></html>';

    protected function setUp(): void
    {
        parent::setUp();
        User::forceCreate(['id' => 501, 'name' => 'Budi', 'email' => 'u501@uji.test', 'password' => 'x', 'role' => 'admin', 'status' => 'aktif', 'photo' => 'photos/budi.jpg']);
    }

    public function test_jatah_api_habis_halaman_profil_tetap_tampil_dan_simpan_ditolak(): void
    {
        $this->palsukanApi(['/api/get-user/' => Http::response(self::HTML_429, 429, ['Content-Type' => 'text/html'])]);

        $this->masuk(501, 'admin', 'Budi')->get('/admin/create?menu=account')->assertOk()
            ->assertSee('sedang tidak bisa diambil')
            ->assertSee('storage/photos/budi.jpg', false); // foto dari salinan lokal, bukan avatar bawaan

        // simpan ditolak: kolom yang tidak ada di form (alamat, tanggal lahir) tidak boleh terkirim kosong ke gudang
        $this->masuk(501, 'admin', 'Budi')->from('/admin/create?menu=notification')
            ->post(route('admin.store'), ['id_telegram' => '123456789'])->assertRedirect()->assertSessionHas('error');
        $this->assertEmpty(array_filter($this->kirimanGudang, fn ($k) => str_contains($k[1], '/api/user/update')));
    }

    public function test_token_ditolak_gudang_diminta_login_ulang(): void
    {
        $this->palsukanApi(['/api/get-user/' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        $this->masuk(501, 'admin', 'Budi')->get('/admin/create?menu=account')
            ->assertRedirect('/login')->assertSessionHas('error', fn ($p) => str_contains($p, 'login ulang'));
    }

    public function test_foto_baru_tersimpan_walau_get_user_sesudahnya_gagal(): void
    {
        $this->palsukanApi([
            '/api/user/profile-update' => Http::response(['message' => 'ok', 'photo_url' => '/storage/photos/baru.jpg']),
            '/api/get-user/' => Http::response(self::HTML_429, 429, ['Content-Type' => 'text/html']),
        ]);

        $this->masuk(501, 'admin', 'Budi')->postJson(route('profil.foto'), ['photo' => UploadedFile::fake()->image('a.jpg', 900, 900)])->assertOk();
        $this->assertSame('photos/baru.jpg', User::find(501)->photo);
        $this->masuk(501, 'admin', 'Budi')->get('/admin/create?menu=account')->assertOk()->assertSee('storage/photos/baru.jpg', false);
    }

    public function test_segarkan_status_per_kelompok_dan_berhenti_saat_jatah_habis(): void
    {
        foreach (range(1, 25) as $i) {
            User::forceCreate(['id' => 600 + $i, 'name' => "U{$i}", 'email' => "x{$i}@uji.test", 'password' => 'x', 'role' => 'staff', 'status' => 'aktif']);
        }
        $this->palsukanApi();
        Cache::forget('user-mirror:segar');
        UserMirror::segarkanStatus('tok-uji', 300);
        $panggilan = count(array_filter($this->kirimanGudang, fn ($k) => str_contains($k[1], '/api/get-user/')));
        $this->assertSame(UserMirror::PER_PUTARAN, $panggilan, 'tidak lagi memanggil gudang untuk semua user sekaligus');

        // jatah habis (429): langsung berhenti
        $this->kirimanGudang = [];
        $this->palsukanApi(['/api/get-user/' => Http::response(self::HTML_429, 429)]);
        Cache::forget('user-mirror:segar');
        UserMirror::segarkanStatus('tok-uji', 300);
        $this->assertCount(1, array_filter($this->kirimanGudang, fn ($k) => str_contains($k[1], '/api/get-user/')));
    }
}

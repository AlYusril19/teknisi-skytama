<?php

namespace Tests\Feature;

use App\Http\Controllers\LoginController;
use App\Jobs\SendTelegramNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Akun berstatus nonaktif tidak bisa login, sesinya dihentikan, dan tidak menerima notifikasi apa pun. */
class AkunNonaktifTest extends TestCase
{
    use RefreshDatabase;

    private function pengguna(int $id, string $status, string $telegram, string $role = 'staff'): void
    {
        DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x',
            'role' => $role, 'status' => $status, 'id_telegram' => $telegram]);
    }

    private function apiLogin(string $status): void
    {
        $this->palsukanApi(['/api/login' => Http::response(['token' => 'tok-baru', 'user' => [
            'id' => 601, 'name' => 'Teknisi Lama', 'role' => 'staff', 'email' => 'lama@uji.test', 'photo' => null,
            'id_telegram' => 'tg601', 'nohp' => null, 'status' => $status,
        ]])]);
    }

    public function test_login_akun_nonaktif_ditolak_tanpa_sesi(): void
    {
        $this->apiLogin('nonaktif');

        $this->post('/login', ['email' => 'lama@uji.test', 'password' => 'rahasia'])
            ->assertRedirect('/login')->assertSessionHas('error', LoginController::PESAN_NONAKTIF)
            ->assertSessionMissing('user_id')->assertSessionMissing('api_token');
        $this->assertSame('nonaktif', DB::table('users')->where('id', 601)->value('status'), 'status mirror lokal diperbarui');

        // dulu sesi sudah terisi walau nonaktif: sekarang halaman lain tetap tertutup
        $this->get('/teknisi')->assertRedirect();
    }

    public function test_login_akun_aktif_tetap_seperti_dulu(): void
    {
        $this->apiLogin('aktif');

        $this->post('/login', ['email' => 'lama@uji.test', 'password' => 'rahasia'])
            ->assertRedirect(route('teknisi.index'))->assertSessionHas('user_id', 601);
    }

    public function test_sesi_akun_yang_kini_nonaktif_dihentikan(): void
    {
        $this->palsukanApi();
        $this->pengguna(602, 'nonaktif', 'tg602', 'admin');

        $this->masuk(602, 'admin')->get('/beranda-kerja')
            ->assertRedirect(route('login'))->assertSessionHas('error', LoginController::PESAN_NONAKTIF)->assertSessionMissing('user_id');
        $this->masuk(602, 'admin')->getJson('/beranda-kerja')->assertStatus(401);
    }

    public function test_sesi_tanpa_mirror_atau_aktif_tidak_terganggu(): void
    {
        $this->palsukanApi();
        $this->pengguna(603, 'aktif', 'tg603', 'admin');

        $this->masuk(603, 'admin')->get('/beranda-kerja')->assertOk();
        $this->masuk(604, 'admin')->get('/beranda-kerja')->assertOk(); // belum ada di tabel users: perilaku lama
    }

    public function test_telegram_tidak_dikirim_ke_akun_nonaktif(): void
    {
        $this->palsukanApi();
        $this->pengguna(605, 'nonaktif', 'tg605');
        $this->pengguna(606, 'aktif', 'tg606');

        (new SendTelegramNotification('message', ['message' => 'uji', 'chat_id' => 'tg605'], 'tok'))->handle();
        (new SendTelegramNotification('photo', ['file_path' => 'x.jpg', 'chat_id' => 'tg605'], 'tok'))->handle();
        (new SendTelegramNotification('message', ['message' => 'uji', 'chat_id' => 'tg606'], 'tok'))->handle();
        (new SendTelegramNotification('message', ['message' => 'uji', 'chat_id' => '-100grup'], 'tok'))->handle(); // chat tak dikenal

        $kirim = collect($this->kirimanGudang)->filter(fn ($k) => str_contains($k[1], '/api/send-'))->pluck(2)->pluck('chat_id')->all();
        $this->assertSame(['tg606', '-100grup'], $kirim);
    }

    public function test_daftar_admin_gudang_melewati_admin_nonaktif(): void
    {
        $this->palsukanApi(['/api/get-user-admin' => Http::response([
            ['id' => 1, 'id_telegram' => 'tgA', 'status' => 'aktif'],
            ['id' => 2, 'id_telegram' => 'tgB', 'status' => 'nonaktif'],
            ['id' => 3, 'id_telegram' => 'tgC'], // respons lama tanpa status
        ])]);

        sendMessageAdmin('uji admin');

        $chat = [];
        Bus::assertDispatched(SendTelegramNotification::class, function ($job) use (&$chat) {
            $chat[] = (fn () => $this->data['chat_id'])->call($job);

            return true;
        });
        $this->assertSame(['tgA', 'tgC'], $chat);
    }
}

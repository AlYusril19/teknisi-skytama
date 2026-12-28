<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Services\FormKedaluwarsa;
use App\Services\HakAkses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * "Page Expired" (419) pada form dialihkan ke halaman GET, sehingga Refresh tidak mengulang 419.
 * CSRF dimatikan Laravel saat test, jadi 419 ditiru dengan abort(419).
 */
class FormKedaluwarsaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->post('/_uji/419', fn () => abort(419));
        $this->withHeader('Accept', 'text/html');
    }

    public function test_tamu_ke_login_dengan_pesan(): void
    {
        $this->from(url('/login'))->post('/_uji/419', ['email' => 'a@uji.test', 'password' => 'rahasia'])
            ->assertRedirect(route('login'))->assertSessionHas('error', FormKedaluwarsa::PESAN_LOGIN)
            ->assertSessionHasInput('email', 'a@uji.test')->assertSessionMissing('_old_input.password');
        $this->get('/login')->assertOk()->assertSee(FormKedaluwarsa::PESAN_LOGIN)
            ->assertSee('data-login-segar', false)->assertSee('js/login-segar.js', false);
    }

    public function test_masih_login_kembali_ke_form_dengan_isian(): void
    {
        $this->palsukanApi();
        $this->masuk(901, 'superadmin')->from(url('/panduan'))->post('/_uji/419', ['judul' => 'Uji', 'password' => 'x'])
            ->assertRedirect(url('/panduan'))->assertSessionHas('error', FormKedaluwarsa::PESAN_ULANG)
            ->assertSessionHasInput('judul', 'Uji')->assertSessionMissing('_old_input.password');
        $this->from('https://situs-lain.test/x')->post('/_uji/419')->assertRedirect(HakAkses::halamanAwal('superadmin'));
    }

    public function test_ajax_dan_fetch_tetap_419(): void
    {
        $this->postJson('/_uji/419')->assertStatus(419);
        $this->post('/_uji/419', [], ['Accept' => '*/*'])->assertStatus(419);
        $this->post('/_uji/419', [], ['Accept' => 'text/html', 'Sec-Fetch-Mode' => 'cors'])->assertStatus(419);
    }

    /** Tab kedua mengirim logout otomatis dengan token yang sudah diganti tab pertama. */
    public function test_logout_tidak_memerlukan_token_csrf(): void
    {
        $except = (new \ReflectionProperty(VerifyCsrfToken::class, 'except'))->getDefaultValue();
        $this->assertSame(['logout'], $except);
        $this->post('/logout', ['reason' => 'idle'])->assertRedirect('/login');
    }
}

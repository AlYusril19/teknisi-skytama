<?php

use App\Http\Controllers\AdminBerandaController;
use App\Http\Controllers\BiayaController;
use App\Http\Controllers\ChatLaporanController;
use App\Http\Controllers\GajiDetailDefaultController;
use App\Http\Controllers\GajiStaffController;
use App\Http\Controllers\ItemGajiController;
use App\Http\Controllers\LaporanKerjaAdminController;
use App\Http\Controllers\LaporanKerjaController;
use App\Http\Controllers\LaporanKerjaMitraController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MitraBerandaController;
use App\Http\Controllers\PembayaranController;
use App\Http\Controllers\PembayaranMitraController;
use App\Http\Controllers\PenagihanController;
use App\Http\Controllers\PenagihanMitraController;
use App\Http\Controllers\TeknisiBerandaController;
use App\Http\Controllers\KendaraanController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', [LoginController::class, 'loginForm'])->name('index');
Route::get('/login', [LoginController::class, 'loginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// role didaftarkan di kernel dan middleware

Route::middleware(['auth.api', 'role:mitra'])->group(function () {
    Route::resource('/mitra', MitraBerandaController::class);
    Route::resource('/laporan-mitra', LaporanKerjaMitraController::class);
    Route::resource('/penagihan-mitra', PenagihanMitraController::class);
    Route::get('/coming-soon', [PenagihanMitraController::class, 'indexComingSoon'])->name('coming-soon.index');
    Route::get('/show-barang', [PenagihanMitraController::class, 'showBarang'])->name('show-barang');
    Route::resource('/pembayaran-mitra', PembayaranMitraController::class);
});

Route::middleware(['auth.api', 'role:staff,magang'])->group(function () {
    Route::resource('/teknisi', TeknisiBerandaController::class);
    Route::resource('/laporan', LaporanKerjaController::class);
    Route::get('/laporan-all', [LaporanKerjaController::class, 'indexAll'])->name('laporan-all.index');
    Route::delete('/delete-image/{id}', [LaporanKerjaController::class, 'deleteImage'])->name('delete-image');
});

Route::middleware(['auth.api', 'role:admin,superadmin'])->group(function () {
    Route::resource('/admin', AdminBerandaController::class);
    Route::resource('/laporan-admin', LaporanKerjaAdminController::class);
    Route::resource('/biaya-admin', BiayaController::class);
    Route::resource('/penagihan-admin', PenagihanController::class);
    Route::resource('/pembayaran-admin', PembayaranController::class);
    Route::resource('/item-gaji', ItemGajiController::class);
    Route::resource('/gaji-staff', GajiStaffController::class);
    Route::resource('/gaji-default', GajiDetailDefaultController::class);
    Route::resource('/kendaraan', KendaraanController::class);
    // Route::resource('/chat-laporan',ChatLaporanController::class);
    // Route::get('/chat-laporan/{laporan}/fetch', [ChatLaporanController::class, 'fetch']);
    Route::get('/tagihan-show/{id}', [PembayaranController::class, 'indexShow'])->name('penagihan-show.index');
});

// Komentar laporan & notifikasi: semua role yang login, akses per laporan dicek di controller
Route::middleware(['auth.api'])->group(function () {
    Route::get('/notifikasi', [ChatLaporanController::class, 'notifikasi'])->name('notifikasi.index');
    Route::post('/notifikasi/baca-semua', [ChatLaporanController::class, 'bacaSemua'])->name('notifikasi.baca-semua');
    Route::get('/chat-laporan/show', [ChatLaporanController::class, 'show'])->name('chat-laporan.show');
    Route::get('/chat-laporan/{laporan}/fetch', [ChatLaporanController::class, 'fetch'])->name('chat-laporan.fetch');
    Route::post('/chat-laporan', [ChatLaporanController::class, 'store'])->name('chat-laporan.store');

    // tanda masih ada aktivitas (mouse/keyboard) dari browser, lihat public/js/sesi-idle.js
    Route::post('/sesi/ping', fn () => response()->json([
        'ok' => true,
        'idle_timeout' => (int) config('session.idle_timeout', 10),
    ]))->name('sesi.ping');
});

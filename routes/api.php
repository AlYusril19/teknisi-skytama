<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

/*
| API finance v1 (integrasi finance tahap 5): hanya baca, token khusus integrasi (bukan login Gudang),
| batas per token (config/finance.php). Dokumentasi: docs/API-FINANCE-V1.md
*/
Route::prefix('finance/v1')->name('finance.')->withoutMiddleware('throttle:api')->group(function () {
    Route::middleware(['token.finance', 'throttle:finance'])->controller(\App\Http\Controllers\Api\FinanceController::class)->group(function () {
        Route::get('/invoice', 'invoice')->name('invoice');
        Route::get('/uang-masuk', 'uangMasuk')->name('uang-masuk');
        Route::get('/uang-keluar', 'uangKeluar')->name('uang-keluar');
        Route::get('/rekening', 'rekening')->name('rekening');
        Route::get('/kas', 'kas')->name('kas');
        Route::get('/ringkasan', 'ringkasan')->name('ringkasan');
        Route::get('/{jenis}/{id}', 'satu')->whereIn('jenis', ['invoice', 'uang-masuk', 'uang-keluar'])->where('id', '(saldo-)?[0-9]+')->name('satu');
    });
    // bukti / nota: cukup tanda tangan URL (dibuat endpoint detail), supaya bisa dibuka langsung di browser finance
    Route::get('/berkas', [\App\Http\Controllers\Api\FinanceController::class, 'berkas'])->middleware(['signed', 'throttle:60,1'])->name('berkas');
});

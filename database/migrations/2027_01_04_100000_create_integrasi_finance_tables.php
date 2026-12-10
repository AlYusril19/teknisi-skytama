<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integrasi finance tahap 5: API baca untuk web finance.
 * - klien_integrasi: pemilik token Sanctum (personal_access_tokens, token disimpan ter-hash), tidak bergantung login Gudang;
 * - log_api_finance: setiap tarikan dicatat (waktu, token, endpoint, jumlah baris).
 * Tabel baru saja.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('klien_integrasi')) {
            Schema::create('klien_integrasi', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 100);
                $table->text('ip_diizinkan')->nullable(); // dipisah koma / baris; kosong = semua IP
                $table->boolean('aktif')->default(true);
                $table->unsignedBigInteger('dibuat_oleh')->nullable();
                $table->unsignedBigInteger('dicabut_oleh')->nullable();
                $table->dateTime('dicabut_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('log_api_finance')) {
            Schema::create('log_api_finance', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('klien_id')->nullable();
                $table->unsignedBigInteger('token_id')->nullable();
                $table->string('endpoint', 120);
                $table->json('parameter')->nullable();
                $table->unsignedInteger('jumlah_baris')->default(0);
                $table->unsignedSmallInteger('status_http')->default(200);
                $table->string('ip', 45)->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['klien_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('log_api_finance');
        Schema::dropIfExists('klien_integrasi');
    }
};

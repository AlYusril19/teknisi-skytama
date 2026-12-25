<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak pengajuan reimburse yang dihapus pemiliknya, supaya notifikasi lama yang menunjuk ke pengajuan itu
 * tetap bisa dibuka dan menerangkan "sudah dihapus oleh ...". Aditif: tabel baru, tidak menyentuh tabel lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reimburse_terhapus')) {
            Schema::create('reimburse_terhapus', function (Blueprint $table) {
                $table->unsignedBigInteger('reimburse_id')->primary();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('judul')->nullable();
                $table->decimal('nominal', 15, 2)->nullable();
                $table->unsignedBigInteger('dihapus_oleh')->nullable();
                $table->string('dihapus_nama')->nullable();
                $table->timestamp('dihapus_pada')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reimburse_terhapus');
    }
};

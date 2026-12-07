<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pusat notifikasi: riwayat setiap notifikasi per user (Telegram, komentar laporan, mention).
 * Aditif: tabel baru, tidak mengubah tabel lain. Lonceng lama tetap jalan tanpa tabel ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notifikasi')) {
            return;
        }
        Schema::create('notifikasi', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('jenis', 30)->default('telegram'); // telegram | komentar | mention
            $table->string('judul', 191);
            $table->text('isi')->nullable();
            $table->string('url', 500)->nullable();
            $table->unsignedBigInteger('laporan_id')->nullable();
            $table->timestamp('dibaca_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'dibaca_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi');
    }
};

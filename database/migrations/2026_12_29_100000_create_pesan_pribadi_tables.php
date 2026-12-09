<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pesan pribadi antar user (1 lawan 1): teks, foto (dikompres WebP/JPEG), voice note.
 * Pesan bisa terkait laporan kerja (komentar private dari admin). Tabel baru saja, tidak mengubah data lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pesan_percakapan')) {
            Schema::create('pesan_percakapan', function (Blueprint $table) {
                $table->id();
                // user_satu selalu id yang lebih kecil, supaya satu pasangan hanya punya satu percakapan
                $table->unsignedBigInteger('user_satu');
                $table->unsignedBigInteger('user_dua');
                $table->unsignedBigInteger('baca_satu')->default(0); // id pesan terakhir yang sudah dibaca user_satu
                $table->unsignedBigInteger('baca_dua')->default(0);
                $table->unsignedBigInteger('pesan_terakhir_id')->nullable();
                $table->timestamp('pesan_terakhir_at')->nullable()->index();
                $table->timestamps();
                $table->unique(['user_satu', 'user_dua']);
                $table->index('user_dua');
            });
        }

        if (! Schema::hasTable('pesan')) {
            Schema::create('pesan', function (Blueprint $table) {
                $table->id();
                $table->foreignId('percakapan_id')->constrained('pesan_percakapan')->cascadeOnDelete();
                $table->unsignedBigInteger('pengirim_id');
                $table->unsignedBigInteger('reply_to_id')->nullable();
                $table->string('jenis', 10)->default('teks'); // teks | foto | suara
                $table->text('isi')->nullable();
                $table->string('lampiran')->nullable(); // path di disk local (privat)
                $table->string('lampiran_mime', 60)->nullable();
                $table->unsignedInteger('lampiran_ukuran')->nullable(); // byte
                $table->unsignedSmallInteger('durasi')->nullable(); // detik, untuk voice note
                $table->unsignedBigInteger('laporan_id')->nullable()->index(); // komentar private terkait laporan kerja
                $table->boolean('penting')->default(false); // ditandai penting: ikut dikabari lewat Telegram
                $table->timestamps();
                $table->index(['percakapan_id', 'id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pesan');
        Schema::dropIfExists('pesan_percakapan');
    }
};

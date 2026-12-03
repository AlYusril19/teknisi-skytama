<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penanda baca komentar per user.
     * Kolom chat_laporan.is_read bersifat global (satu user membaca = semua dianggap membaca),
     * tabel ini menyimpan id komentar terakhir yang sudah dibaca oleh masing-masing user.
     */
    public function up(): void
    {
        Schema::create('chat_laporan_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('laporan_id')->constrained('laporan_kerja')->onDelete('cascade');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('last_read_id')->default(0);
            $table->timestamps();

            $table->unique(['laporan_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_laporan_reads');
    }
};

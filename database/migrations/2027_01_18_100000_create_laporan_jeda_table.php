<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Waktu tunda / break pada laporan kerja (bisa beberapa kali), mengurangi jam kerja.
 * Aditif: laporan tanpa baris di sini dihitung persis seperti sebelumnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('laporan_jeda')) {
            Schema::create('laporan_jeda', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('laporan_id');
                $table->string('user_id')->nullable(); // null = tim yang ikut jam laporan; terisi = orang dengan jam sendiri
                $table->dateTime('mulai');
                $table->dateTime('selesai');
                $table->string('alasan', 20)->default('istirahat'); // JedaLaporan::ALASAN
                $table->string('catatan')->nullable();
                $table->string('diinput_oleh')->nullable();
                $table->timestamps();
                $table->foreign('laporan_id')->references('id')->on('laporan_kerja')->onDelete('cascade');
                $table->index(['laporan_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_jeda');
    }
};

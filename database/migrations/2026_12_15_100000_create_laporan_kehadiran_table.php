<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jam hadir per orang pada satu laporan (tim susulan / serah terima / pulang lebih awal).
 * Aditif: orang tanpa baris di sini tetap memakai jam laporan, jadi laporan lama
 * dihitung persis seperti sebelumnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('laporan_kehadiran')) {
            Schema::create('laporan_kehadiran', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('laporan_id');
                $table->string('user_id'); // sama seperti teknisi.teknisi_id (id user gudang)
                $table->dateTime('mulai');
                $table->dateTime('selesai');
                $table->string('alasan_keluar')->nullable(); // mis. "lembur terlalu lama, digantikan tim B"
                $table->string('sumber', 12)->default('form'); // form / gabung / otomatis
                $table->string('diinput_oleh')->nullable();
                $table->timestamps();
                $table->foreign('laporan_id')->references('id')->on('laporan_kerja')->onDelete('cascade');
                $table->unique(['laporan_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_kehadiran');
    }
};

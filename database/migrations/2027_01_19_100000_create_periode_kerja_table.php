<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanggal mulai periode kerja (pengajuan admin, persetujuan superadmin / owner) sekaligus riwayatnya.
 * Aditif: tabel baru. Kosong = periode lama (teknisi 29–28, dashboard admin 27–26).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('periode_kerja')) {
            Schema::create('periode_kerja', function (Blueprint $table) {
                $table->id();
                $table->unsignedTinyInteger('tanggal_mulai'); // 1-31
                $table->date('berlaku'); // tanggal 1 bulan periode pertama yang memakai aturan ini
                $table->string('status', 12)->default('menunggu')->index(); // menunggu | disetujui | ditolak | ditarik
                $table->string('alasan')->nullable();
                $table->unsignedBigInteger('diajukan_oleh')->nullable();
                $table->string('diajukan_nama')->nullable();
                $table->unsignedBigInteger('diputus_oleh')->nullable();
                $table->string('diputus_nama')->nullable();
                $table->timestamp('diputus_at')->nullable();
                $table->string('catatan_putusan')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('periode_kerja');
    }
};

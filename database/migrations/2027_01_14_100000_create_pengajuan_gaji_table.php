<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan perubahan gaji (persetujuan superadmin / owner) sekaligus riwayat perubahannya.
 * Aditif: tabel baru, tidak menyentuh tabel lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pengajuan_gaji')) {
            Schema::create('pengajuan_gaji', function (Blueprint $table) {
                $table->id();
                $table->string('jenis', 12); // tambah | ubah | hapus | kosongkan | item
                $table->string('status', 12)->default('menunggu')->index(); // menunggu | disetujui | ditolak | ditarik
                $table->unsignedBigInteger('teknisi_id')->nullable()->index(); // pemilik gaji: user ...
                $table->string('role')->nullable(); // ... atau role
                $table->string('pemilik_nama')->nullable();
                $table->unsignedBigInteger('baris_id')->nullable(); // gaji_detail_default.id (ubah / hapus)
                $table->unsignedBigInteger('item_gaji_id')->nullable()->index();
                $table->string('item_nama')->nullable();
                $table->string('alasan')->nullable();
                $table->json('sebelum')->nullable();
                $table->json('sesudah')->nullable();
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
        Schema::dropIfExists('pengajuan_gaji');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan ubah / batal pembayaran (persetujuan superadmin) sekaligus riwayatnya.
 * Aditif: tabel baru, tidak menyentuh tabel lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pengajuan_pembayaran')) {
            Schema::create('pengajuan_pembayaran', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('pembayaran_id')->index();
                $table->unsignedBigInteger('penagihan_id')->nullable()->index();
                $table->string('jenis', 10); // edit | batal
                $table->string('status', 12)->default('menunggu')->index(); // menunggu | disetujui | ditolak | ditarik
                $table->string('alasan')->nullable();
                $table->json('sebelum')->nullable(); // hanya kolom yang berubah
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
        Schema::dropIfExists('pengajuan_pembayaran');
    }
};

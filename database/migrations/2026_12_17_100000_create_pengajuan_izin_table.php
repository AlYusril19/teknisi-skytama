<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pengajuan cuti / izin / sakit oleh staff (Tahap 5c). Disetujui → masuk jadwal_kerja_tanggal (sumber = pengajuan). Aditif. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pengajuan_izin')) {
            Schema::create('pengajuan_izin', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('user_nama')->nullable();
                $table->string('jenis', 10); // cuti | izin | sakit
                $table->date('mulai');
                $table->date('selesai');
                $table->string('alasan', 500);
                $table->string('bukti')->nullable(); // wajib untuk izin & sakit
                $table->string('status', 12)->default('menunggu'); // menunggu | disetujui | ditolak | dibatalkan
                $table->unsignedBigInteger('diputuskan_oleh')->nullable();
                $table->timestamp('diputuskan_at')->nullable();
                $table->string('catatan_admin', 500)->nullable();
                $table->timestamps();
                $table->index(['status', 'mulai']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan_izin');
    }
};

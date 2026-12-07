<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Booking order jasa dari portal mitra. Aditif: tabel baru saja.
 * Booking yang diterima admin dijadikan Work Order (work_order_id); tabel work_order tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('booking_mitra')) {
            return;
        }
        Schema::create('booking_mitra', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 20)->unique();
            $table->unsignedBigInteger('mitra_id');              // user mitra yang memesan
            $table->string('mitra_nama', 100)->nullable();
            $table->unsignedBigInteger('customer_id');           // pelanggan (Gudang) milik mitra
            $table->string('jenis_pekerjaan', 20);               // perbaikan / pemasangan / migrasi / pemutusan
            $table->dateTime('jadwal_minta');                    // permintaan mitra, belum pasti
            $table->dateTime('jadwal_setuju')->nullable();       // jadwal yang disetujui admin
            $table->string('alamat', 255);
            $table->string('link_maps', 500)->nullable();
            $table->string('kontak_nama', 100)->nullable();
            $table->string('kontak_hp', 30)->nullable();
            $table->text('deskripsi');
            $table->json('foto')->nullable();
            $table->string('status', 20)->default('menunggu'); // menunggu / diterima / ditolak / dibatalkan / selesai
            $table->text('tanggapan')->nullable();              // tanggapan admin untuk mitra (terlihat mitra)
            $table->unsignedBigInteger('work_order_id')->nullable();
            $table->unsignedBigInteger('diproses_oleh')->nullable();
            $table->timestamp('diproses_at')->nullable();
            $table->timestamp('selesai_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
            $table->index('status');
            $table->index('work_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_mitra');
    }
};

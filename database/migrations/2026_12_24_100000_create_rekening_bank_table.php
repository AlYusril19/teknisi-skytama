<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rekening bank perusahaan (tujuan transfer pembayaran tagihan mitra) + metode bayar di pembayaran.
 * Hanya MENAMBAH: kolom pembayaran.bank_id sudah ada sejak awal (nullable, belum pernah diisi) dan kini
 * menunjuk ke rekening_bank.id. Kolom baru di pembayaran semuanya nullable, jadi data lama tetap utuh
 * (metode = null berarti "tidak dicatat").
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rekening_bank')) {
            Schema::create('rekening_bank', function (Blueprint $table) {
                $table->id();
                $table->string('nama_bank', 60);              // mis. BCA, BRI, Mandiri
                $table->string('kode_bank', 20)->nullable();   // kode untuk pencocokan API mutasi, mis. bca / 014
                $table->string('nomor_rekening', 40);
                $table->string('atas_nama', 100);
                $table->string('cabang', 100)->nullable();
                $table->string('catatan', 255)->nullable();
                $table->boolean('aktif')->default(true);
                $table->unsignedInteger('urutan')->default(0);
                $table->timestamps();
            });
        }

        Schema::table('pembayaran', function (Blueprint $table) {
            if (! Schema::hasColumn('pembayaran', 'metode')) {
                $table->string('metode', 20)->nullable()->after('bank_id'); // transfer | tunai
            }
            if (! Schema::hasColumn('pembayaran', 'nama_pengirim')) {
                $table->string('nama_pengirim', 100)->nullable()->after('metode'); // atas nama rekening pengirim
            }
        });
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->index('bank_id');
        });
    }

    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->dropIndex(['bank_id']);
            $table->dropColumn(['metode', 'nama_pengirim']);
        });
        Schema::dropIfExists('rekening_bank');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mitra tidak terdaftar: pekerjaan mitra untuk pelanggan yang tidak punya akun di Billing.
 * Hanya MENAMBAH tabel & kolom nullable; satu-satunya perubahan kolom lama adalah
 * pembayaran.customer_id yang dilonggarkan menjadi boleh kosong (data lama tidak berubah).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mitra_luar')) {
            Schema::create('mitra_luar', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 100);
                $table->string('telepon', 30)->nullable();
                $table->string('alamat', 255)->nullable();
                $table->string('catatan', 255)->nullable();
                $table->unsignedBigInteger('dibuat_oleh')->nullable();
                $table->timestamps();
                $table->index('nama');
            });
        }

        if (! Schema::hasColumn('laporan_kerja', 'mitra_luar_id')) {
            Schema::table('laporan_kerja', function (Blueprint $table) {
                $table->unsignedBigInteger('mitra_luar_id')->nullable()->after('customer_id')->index();
            });
        }

        if (! Schema::hasColumn('penagihan', 'mitra_luar_id')) {
            Schema::table('penagihan', function (Blueprint $table) {
                $table->unsignedBigInteger('mitra_luar_id')->nullable()->after('customer_id')->index();
            });
        }

        // pembayaran mitra tidak terdaftar tidak punya customer Billing: kolom dilonggarkan (NOT NULL -> NULL)
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE pembayaran MODIFY customer_id BIGINT UNSIGNED NULL');
        }
    }

    public function down(): void
    {
        // pembayaran.customer_id dibiarkan nullable: mengembalikan NOT NULL bisa gagal bila sudah ada pembayaran mitra tidak terdaftar
        foreach (['penagihan', 'laporan_kerja'] as $tabel) {
            if (Schema::hasColumn($tabel, 'mitra_luar_id')) {
                Schema::table($tabel, function (Blueprint $table) {
                    $table->dropIndex([ 'mitra_luar_id' ]);
                    $table->dropColumn('mitra_luar_id');
                });
            }
        }
        Schema::dropIfExists('mitra_luar');
    }
};

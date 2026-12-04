<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kendaraan per orang pada laporan + reimburse BBM kendaraan mandiri.
 * Semua aditif: laporan lama tetap kendaraan_per_orang = false dan memakai alur lama
 * (input jumlah kendaraan & mobil di halaman approval).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('laporan_kerja', 'kendaraan_per_orang')) {
            Schema::table('laporan_kerja', function (Blueprint $table) {
                $table->boolean('kendaraan_per_orang')->default(false)->after('kendaraan_id');
            });
        }

        if (! Schema::hasTable('laporan_kendaraan')) {
            Schema::create('laporan_kendaraan', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('laporan_id');
                $table->string('user_id'); // sama seperti teknisi.teknisi_id (id user gudang)
                $table->string('peran', 10)->default('pelapor'); // pelapor / teknisi / helper
                $table->unsignedBigInteger('kendaraan_id')->nullable(); // null = bersama (ikut kendaraan rekan)
                $table->json('koreksi')->nullable(); // catatan koreksi admin saat approval
                $table->timestamps();
                $table->foreign('laporan_id')->references('id')->on('laporan_kerja')->onDelete('cascade');
                $table->foreign('kendaraan_id')->references('id')->on('kendaraan')->nullOnDelete();
                $table->unique(['laporan_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('reimburse')) {
            Schema::create('reimburse', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('laporan_id');
                $table->string('user_id');
                $table->unsignedBigInteger('kendaraan_id')->nullable();
                $table->string('jenis', 20)->default('bbm');
                $table->decimal('nominal', 12, 2);
                $table->string('foto_nota')->nullable();
                $table->string('keterangan')->nullable();
                $table->string('status', 12)->default('diajukan'); // diajukan / disetujui / ditolak
                $table->decimal('nominal_disetujui', 12, 2)->nullable();
                $table->string('catatan_admin')->nullable();
                $table->string('diproses_oleh')->nullable();
                $table->timestamp('diproses_pada')->nullable();
                $table->timestamps();
                $table->foreign('laporan_id')->references('id')->on('laporan_kerja')->onDelete('cascade');
                $table->foreign('kendaraan_id')->references('id')->on('kendaraan')->nullOnDelete();
                $table->index(['status', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reimburse');
        Schema::dropIfExists('laporan_kendaraan');
        if (Schema::hasColumn('laporan_kerja', 'kendaraan_per_orang')) {
            Schema::table('laporan_kerja', function (Blueprint $table) {
                $table->dropColumn('kendaraan_per_orang');
            });
        }
    }
};

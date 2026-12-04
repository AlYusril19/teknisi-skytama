<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jenis pekerjaan untuk laporan kerja mitra (perbaikan / pemasangan / migrasi / pemutusan).
 * Aditif: kolom nullable, laporan lama tetap kosong (tampil "Belum ditentukan").
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('laporan_kerja') && ! Schema::hasColumn('laporan_kerja', 'jenis_pekerjaan_mitra')) {
            Schema::table('laporan_kerja', function (Blueprint $table) {
                $table->string('jenis_pekerjaan_mitra', 20)->nullable()->after('jenis_kegiatan');
                $table->index(['customer_id', 'jenis_pekerjaan_mitra'], 'laporan_kerja_mitra_jenis_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('laporan_kerja', 'jenis_pekerjaan_mitra')) {
            Schema::table('laporan_kerja', function (Blueprint $table) {
                $table->dropIndex('laporan_kerja_mitra_jenis_idx');
                $table->dropColumn('jenis_pekerjaan_mitra');
            });
        }
    }
};

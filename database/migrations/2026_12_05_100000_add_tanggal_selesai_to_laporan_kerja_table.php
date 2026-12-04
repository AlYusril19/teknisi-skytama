<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanggal selesai kegiatan untuk pekerjaan yang lewat hari.
 * Nullable: laporan lama tetap dihitung seperti sebelumnya
 * (jam selesai <= jam mulai = selesai keesokan harinya).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('laporan_kerja', 'tanggal_selesai')) {
            Schema::table('laporan_kerja', function (Blueprint $table) {
                $table->date('tanggal_selesai')->nullable()->after('tanggal_kegiatan');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('laporan_kerja', 'tanggal_selesai')) {
            Schema::table('laporan_kerja', function (Blueprint $table) {
                $table->dropColumn('tanggal_selesai');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aturan shift kerja (diatur admin). Jam di dalam shift = jam normal, di luar = lembur.
 * jam_selesai <= jam_mulai berarti shift melewati tengah malam (mis. 22:00 - 07:00).
 * laporan_kerja.shift_id (nullable) mencatat shift yang dipilih admin saat Accept;
 * kolom lama laporan_kerja.shift tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shift_kerja')) {
            Schema::create('shift_kerja', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 50);
                $table->time('jam_mulai');
                $table->time('jam_selesai');
                $table->boolean('aktif')->default(true);
                $table->unsignedSmallInteger('urutan')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('laporan_kerja', 'shift_id')) {
            Schema::table('laporan_kerja', function (Blueprint $table) {
                $table->unsignedBigInteger('shift_id')->nullable()->after('shift');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('laporan_kerja', 'shift_id')) {
            Schema::table('laporan_kerja', function (Blueprint $table) {
                $table->dropColumn('shift_id');
            });
        }
        Schema::dropIfExists('shift_kerja');
    }
};

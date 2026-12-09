<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Foto (dari kamera) yang menyertai catatan teknisi saat Mulai / Tunda / Lanjut / Selesai. Kolom baru nullable. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('work_order_log') && ! Schema::hasColumn('work_order_log', 'foto')) {
            Schema::table('work_order_log', function (Blueprint $table) {
                $table->json('foto')->nullable(); // daftar path di disk public (sudah dikompres)
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('work_order_log', 'foto')) {
            Schema::table('work_order_log', function (Blueprint $table) {
                $table->dropColumn('foto');
            });
        }
    }
};

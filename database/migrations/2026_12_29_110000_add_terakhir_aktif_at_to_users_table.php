<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Waktu terakhir user membuka aplikasi (status online / "terakhir online" di Pesan).
 * Kolom baru nullable: baris lama tetap null (tampil "belum pernah online" sampai user aktif lagi).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'terakhir_aktif_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('terakhir_aktif_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'terakhir_aktif_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('terakhir_aktif_at');
            });
        }
    }
};

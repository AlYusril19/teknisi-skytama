<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Booking yang dicatat admin atas permintaan mitra lewat telepon: siapa yang mencatat.
 * Aditif & nullable: booking lama / dari portal mitra bernilai NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('booking_mitra') || Schema::hasColumn('booking_mitra', 'dibuat_oleh')) {
            return;
        }
        Schema::table('booking_mitra', function (Blueprint $table) {
            $table->unsignedBigInteger('dibuat_oleh')->nullable()->after('mitra_nama');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('booking_mitra') && Schema::hasColumn('booking_mitra', 'dibuat_oleh')) {
            Schema::table('booking_mitra', function (Blueprint $table) {
                $table->dropColumn('dibuat_oleh');
            });
        }
    }
};

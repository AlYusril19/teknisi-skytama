<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Komentar (diskusi terbuka) per work order antara tim teknisi WO & admin, plus tanda baca per user.
 * Pesan pribadi bisa terkait work order (komentar private). Hanya tabel / kolom baru (nullable).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('work_order_komentar')) {
            Schema::create('work_order_komentar', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('work_order_id')->index();
                $table->unsignedBigInteger('user_id');
                $table->text('isi');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('work_order_komentar_reads')) {
            Schema::create('work_order_komentar_reads', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('work_order_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('last_read_id')->default(0);
                $table->timestamps();
                $table->unique(['work_order_id', 'user_id']);
            });
        }
        if (Schema::hasTable('pesan') && ! Schema::hasColumn('pesan', 'work_order_id')) {
            Schema::table('pesan', function (Blueprint $table) {
                $table->unsignedBigInteger('work_order_id')->nullable()->index(); // komentar private terkait work order
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pesan', 'work_order_id')) {
            Schema::table('pesan', function (Blueprint $table) {
                $table->dropIndex(['work_order_id']);
                $table->dropColumn('work_order_id');
            });
        }
        Schema::dropIfExists('work_order_komentar_reads');
        Schema::dropIfExists('work_order_komentar');
    }
};

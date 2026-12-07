<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengingat WO belum diambil + jeda oleh admin.
 * Aditif: semua kolom nullable, WO lama tetap seperti dulu (belum pernah diingatkan, tidak dijeda).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('work_order') || Schema::hasColumn('work_order', 'pengingat_at')) {
            return;
        }
        Schema::table('work_order', function (Blueprint $table) {
            $table->timestamp('pengingat_at')->nullable(); // pengingat terakhir terkirim
            $table->timestamp('pengingat_jeda_sampai')->nullable();
            $table->string('pengingat_jeda_alasan', 255)->nullable();
            $table->unsignedBigInteger('pengingat_jeda_oleh')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('work_order', 'pengingat_at')) {
            Schema::table('work_order', function (Blueprint $table) {
                $table->dropColumn(['pengingat_at', 'pengingat_jeda_sampai', 'pengingat_jeda_alasan', 'pengingat_jeda_oleh']);
            });
        }
    }
};

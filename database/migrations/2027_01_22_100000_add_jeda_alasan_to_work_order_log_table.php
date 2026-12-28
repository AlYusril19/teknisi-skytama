<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Alasan break (JedaLaporan::ALASAN) pada log aksi "tunda"; null = tunda biasa / data lama. Aditif. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('work_order_log') && ! Schema::hasColumn('work_order_log', 'jeda_alasan')) {
            Schema::table('work_order_log', fn (Blueprint $table) => $table->string('jeda_alasan', 20)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('work_order_log', 'jeda_alasan')) {
            Schema::table('work_order_log', fn (Blueprint $table) => $table->dropColumn('jeda_alasan'));
        }
    }
};

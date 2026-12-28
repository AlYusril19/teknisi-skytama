<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Work order yang diajukan teknisi sendiri (App\Services\PengajuanWo).
 * Aditif: kolom nullable. pengajuan NULL = WO buatan admin seperti selama ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('work_order') || Schema::hasColumn('work_order', 'pengajuan')) {
            return;
        }
        Schema::table('work_order', function (Blueprint $table) {
            $table->string('pengajuan', 12)->nullable()->index(); // menunggu | disetujui | ditolak
            $table->unsignedBigInteger('pengajuan_diputus_oleh')->nullable();
            $table->timestamp('pengajuan_diputus_at')->nullable();
            $table->string('pengajuan_catatan', 500)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('work_order') && Schema::hasColumn('work_order', 'pengajuan')) {
            Schema::table('work_order', function (Blueprint $table) {
                $table->dropColumn(['pengajuan', 'pengajuan_diputus_oleh', 'pengajuan_diputus_at', 'pengajuan_catatan']);
            });
        }
    }
};

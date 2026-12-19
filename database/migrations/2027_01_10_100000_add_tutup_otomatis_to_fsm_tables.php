<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tutup otomatis WO & tiket yang terbengkalai (docs/DOKUMENTASI.md §10.2b). Aditif: kolom nullable saja.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_order', function (Blueprint $table) {
            if (! Schema::hasColumn('work_order', 'tutup_otomatis')) {
                $table->string('tutup_otomatis', 10)->nullable()->after('status'); // kerja | tunda | baru
                $table->timestamp('tutup_otomatis_at')->nullable()->after('tutup_otomatis');
            }
        });
        Schema::table('tiket', function (Blueprint $table) {
            if (! Schema::hasColumn('tiket', 'tutup_otomatis_at')) {
                $table->timestamp('tutup_otomatis_at')->nullable();
                $table->timestamp('batas_tutup_at')->nullable(); // dijadwalkan ulang admin: batas tutup otomatis baru
                $table->string('batas_tutup_alasan', 255)->nullable();
                $table->unsignedBigInteger('batas_tutup_oleh')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('work_order', function (Blueprint $table) {
            if (Schema::hasColumn('work_order', 'tutup_otomatis')) {
                $table->dropColumn(['tutup_otomatis', 'tutup_otomatis_at']);
            }
        });
        Schema::table('tiket', function (Blueprint $table) {
            if (Schema::hasColumn('tiket', 'tutup_otomatis_at')) {
                $table->dropColumn(['tutup_otomatis_at', 'batas_tutup_at', 'batas_tutup_alasan', 'batas_tutup_oleh']);
            }
        });
    }
};

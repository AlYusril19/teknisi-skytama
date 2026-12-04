<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KPI teknisi (docs/RANCANGAN-FSM.md bagian 11.1). Aditif: dua tabel baru + kolom nullable porsi di work_order_teknisi.
 * Tidak mengubah tabel gaji yang sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kpi_periode')) {
            Schema::create('kpi_periode', function (Blueprint $table) {
                $table->id();
                $table->char('periode', 7)->unique(); // YYYY-MM
                $table->string('status', 10)->default('draf'); // draf | terkunci
                $table->unsignedInteger('rupiah_per_poin')->default(0);
                $table->json('pengaturan')->nullable(); // salinan pengaturan saat dihitung
                $table->timestamp('dihitung_at')->nullable();
                $table->unsignedBigInteger('dihitung_oleh')->nullable();
                $table->timestamp('dikunci_at')->nullable();
                $table->unsignedBigInteger('dikunci_oleh')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('kpi_nilai')) {
            Schema::create('kpi_nilai', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kpi_periode_id')->constrained('kpi_periode')->cascadeOnDelete();
                $table->string('kelompok', 20)->default('teknisi'); // teknisi | operator
                $table->unsignedBigInteger('user_id');
                $table->string('nama')->nullable();
                $table->string('peran', 30)->nullable(); // teknisi | helper | operator
                $table->json('rincian')->nullable();
                $table->decimal('nilai_sistem', 6, 2)->default(0);
                $table->decimal('koreksi', 6, 2)->nullable(); // nilai pengganti dari admin
                $table->string('koreksi_alasan', 500)->nullable();
                $table->unsignedBigInteger('koreksi_oleh')->nullable();
                $table->timestamp('koreksi_at')->nullable();
                $table->decimal('nilai_akhir', 6, 2)->default(0);
                $table->unsignedInteger('insentif')->default(0); // rupiah
                $table->timestamps();
                $table->unique(['kpi_periode_id', 'kelompok', 'user_id']);
                $table->index('user_id');
            });
        }

        Schema::table('work_order_teknisi', function (Blueprint $table) {
            if (! Schema::hasColumn('work_order_teknisi', 'porsi')) {
                $table->decimal('porsi', 5, 2)->nullable()->after('menit_respons'); // persen KPI pengganti dari admin; null = otomatis
                $table->string('porsi_alasan', 500)->nullable()->after('porsi');
                $table->unsignedBigInteger('porsi_oleh')->nullable()->after('porsi_alasan');
                $table->timestamp('porsi_at')->nullable()->after('porsi_oleh');
            }
        });
    }

    public function down(): void
    {
        Schema::table('work_order_teknisi', function (Blueprint $table) {
            if (Schema::hasColumn('work_order_teknisi', 'porsi')) {
                $table->dropColumn(['porsi', 'porsi_alasan', 'porsi_oleh', 'porsi_at']);
            }
        });
        Schema::dropIfExists('kpi_nilai');
        Schema::dropIfExists('kpi_periode');
    }
};

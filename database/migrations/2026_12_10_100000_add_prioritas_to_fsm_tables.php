<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prioritas work order (rating pelanggan, gangguan massal, urgensi) + data persiapan KPI.
 * Aditif: hanya menambah kolom nullable / berdefault ke tabel FSM baru. Tabel lama tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_order', function (Blueprint $table) {
            if (! Schema::hasColumn('work_order', 'terdampak')) {
                $table->unsignedInteger('terdampak')->nullable()->after('jumlah_pelanggan_desa'); // perkiraan pelanggan terdampak
                $table->boolean('massal')->default(false)->after('terdampak');
                $table->boolean('urgen')->default(false)->after('massal');
                $table->unsignedTinyInteger('rating_maks')->nullable()->after('urgen');
                $table->unsignedInteger('nilai_blok')->nullable()->after('rating_maks'); // Σ rating pelanggan terdampak
                $table->json('rating_ringkas')->nullable()->after('nilai_blok');
                $table->string('saran_prioritas', 20)->nullable()->after('rating_ringkas'); // menunggu | diterima | ditolak
                $table->string('saran_alasan')->nullable()->after('saran_prioritas');
                $table->unsignedBigInteger('saran_oleh')->nullable()->after('saran_alasan');
                $table->timestamp('saran_at')->nullable()->after('saran_oleh');
                $table->boolean('diutamakan')->default(false)->after('saran_at');
                $table->timestamp('antre_at')->nullable()->after('diutamakan'); // waktu masuk antrean (tiket tertua / WO dibuat)
                $table->timestamp('diambil_at')->nullable()->after('antre_at');
                $table->index(['status', 'urgen', 'massal']);
            }
        });

        Schema::table('work_order_teknisi', function (Blueprint $table) {
            if (! Schema::hasColumn('work_order_teknisi', 'luar_jam_kerja')) {
                $table->boolean('luar_jam_kerja')->nullable()->after('ditugaskan_oleh'); // null = shift belum diatur
                $table->unsignedInteger('menit_respons')->nullable()->after('luar_jam_kerja'); // antre → ambil/gabung
            }
        });

        Schema::table('tiket', function (Blueprint $table) {
            if (! Schema::hasColumn('tiket', 'rating')) {
                $table->unsignedTinyInteger('rating')->nullable()->after('pelanggan_manual');
                $table->string('rating_tier', 10)->nullable()->after('rating');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            $table->dropColumn(['rating', 'rating_tier']);
        });
        Schema::table('work_order_teknisi', function (Blueprint $table) {
            $table->dropColumn(['luar_jam_kerja', 'menit_respons']);
        });
        Schema::table('work_order', function (Blueprint $table) {
            $table->dropIndex(['status', 'urgen', 'massal']);
            $table->dropColumn(['terdampak', 'massal', 'urgen', 'rating_maks', 'nilai_blok', 'rating_ringkas', 'saran_prioritas',
                'saran_alasan', 'saran_oleh', 'saran_at', 'diutamakan', 'antre_at', 'diambil_at']);
        });
    }
};

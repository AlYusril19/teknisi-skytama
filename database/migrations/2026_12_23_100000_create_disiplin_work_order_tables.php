<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Garansi perbaikan & disiplin status WO (aditif, aman untuk data produksi):
 * - work_order_catatan: catatan disiplin per teknisi per WO (garansi, telat mulai, terlalu lama, status sekaligus,
 *   di luar lokasi, laporan telat) + alur pengecualian (alasan + bukti → admin).
 * - work_order: titik lokasi manual (lat/lng) + tautan garansi ke WO lama + penyebab kendala berulang.
 * - work_order_log: lokasi GPS saat aksi teknisi.
 * - jenis_pekerjaan.garansi: jenis yang dihitung sebagai keluhan berulang (masa garansi).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('work_order_catatan')) {
            Schema::create('work_order_catatan', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('work_order_id');
                $t->unsignedBigInteger('user_id');
                $t->string('jenis', 20); // garansi | telat_mulai | lama_kerja | sekaligus | lokasi | laporan
                $t->decimal('bobot', 5, 2)->default(1); // garansi: porsi teknisi di WO lama
                $t->string('keterangan', 500)->nullable();
                $t->unsignedBigInteger('referensi_wo_id')->nullable(); // garansi: WO keluhan berulang
                $t->string('status', 12)->default('aktif'); // aktif | diajukan | dikecualikan
                $t->string('penyebab', 30)->nullable();
                $t->string('alasan', 1000)->nullable();
                $t->string('bukti', 255)->nullable();
                $t->unsignedBigInteger('diajukan_oleh')->nullable();
                $t->timestamp('diajukan_at')->nullable();
                $t->unsignedBigInteger('diputus_oleh')->nullable();
                $t->timestamp('diputus_at')->nullable();
                $t->string('catatan_admin', 500)->nullable();
                $t->timestamps();
                $t->unique(['work_order_id', 'user_id', 'jenis']);
                $t->index(['user_id', 'created_at']);
                $t->index('status');
            });
        }

        Schema::table('work_order', function (Blueprint $t) {
            if (! Schema::hasColumn('work_order', 'lat')) {
                $t->decimal('lat', 10, 7)->nullable();
                $t->decimal('lng', 10, 7)->nullable();
            }
            if (! Schema::hasColumn('work_order', 'garansi_dari_id')) {
                $t->unsignedBigInteger('garansi_dari_id')->nullable()->index();
                $t->string('garansi_penyebab', 30)->nullable();
            }
        });

        Schema::table('work_order_log', function (Blueprint $t) {
            if (! Schema::hasColumn('work_order_log', 'lat')) {
                $t->decimal('lat', 10, 7)->nullable();
                $t->decimal('lng', 10, 7)->nullable();
                $t->unsignedInteger('akurasi_m')->nullable();
                $t->unsignedInteger('jarak_m')->nullable();
            }
        });

        if (! Schema::hasColumn('jenis_pekerjaan', 'garansi')) {
            Schema::table('jenis_pekerjaan', function (Blueprint $t) {
                $t->boolean('garansi')->default(true);
            });
            // jenis yang bukan keluhan (pasang baru, putus, pindah) tidak memicu garansi; admin bisa mengubahnya
            DB::table('jenis_pekerjaan')->where(function ($q) {
                foreach (['instalasi', 'pasang', 'pemutusan', 'putus', 'dismantle', 'migrasi', 'relokasi', 'pindah'] as $k) {
                    $q->orWhere('nama', 'like', '%' . $k . '%');
                }
            })->update(['garansi' => false]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_catatan');
        Schema::table('work_order', function (Blueprint $t) {
            foreach (['lat', 'lng', 'garansi_dari_id', 'garansi_penyebab'] as $c) {
                if (Schema::hasColumn('work_order', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
        Schema::table('work_order_log', function (Blueprint $t) {
            foreach (['lat', 'lng', 'akurasi_m', 'jarak_m'] as $c) {
                if (Schema::hasColumn('work_order_log', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
        if (Schema::hasColumn('jenis_pekerjaan', 'garansi')) {
            Schema::table('jenis_pekerjaan', fn (Blueprint $t) => $t->dropColumn('garansi'));
        }
    }
};

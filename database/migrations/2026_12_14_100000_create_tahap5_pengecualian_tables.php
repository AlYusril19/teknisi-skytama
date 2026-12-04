<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 5 (docs/RANCANGAN-FSM.md): pengecualian gangguan jaringan & jadwal ulang work order.
 * Aditif saja: tabel baru + kolom nullable / berdefault. Aman dijalankan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        // gangguan yang dijadwalkan (pelanggan tidak di rumah) + tanggapan pertama operator
        Schema::table('gangguan_jaringan', function (Blueprint $table) {
            if (! Schema::hasColumn('gangguan_jaringan', 'jadwal_at')) {
                $table->timestamp('jadwal_at')->nullable()->after('tindakan_catatan');
                $table->string('jadwal_alasan', 500)->nullable()->after('jadwal_at');
                $table->timestamp('respon_at')->nullable()->after('jadwal_alasan');
                $table->unsignedBigInteger('respon_oleh')->nullable()->after('respon_at');
                $table->unsignedBigInteger('pengecualian_id')->nullable()->after('respon_oleh');
            }
        });

        // pengecualian di muka: pelanggan sengaja dimatikan / tidak di rumah sampai tanggal tertentu
        if (! Schema::hasTable('gangguan_pengecualian')) {
            Schema::create('gangguan_pengecualian', function (Blueprint $table) {
                $table->id();
                $table->string('customer_code', 30);
                $table->string('nama')->nullable();
                $table->string('jenis', 20)->default('sengaja'); // sengaja | tidak_di_rumah
                $table->string('alasan', 500);
                $table->timestamp('mulai_at')->nullable();
                $table->timestamp('sampai_at')->nullable(); // null = sampai dicabut
                $table->unsignedBigInteger('dibuat_oleh')->nullable();
                $table->string('dibuat_nama')->nullable();
                $table->timestamp('dicabut_at')->nullable();
                $table->unsignedBigInteger('dicabut_oleh')->nullable();
                $table->timestamps();
                $table->index(['customer_code', 'dicabut_at']);
            });
        }

        // jadwal ulang WO karena pelanggan tidak di rumah
        Schema::table('work_order', function (Blueprint $table) {
            if (! Schema::hasColumn('work_order', 'jadwal_ulang')) {
                $table->unsignedSmallInteger('jadwal_ulang')->default(0)->after('jadwal');
                $table->timestamp('jadwal_awal')->nullable()->after('jadwal_ulang');
            }
        });
        if (! Schema::hasTable('work_order_jadwal_ulang')) {
            Schema::create('work_order_jadwal_ulang', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('work_order_id')->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('user_nama')->nullable();
                $table->string('alasan', 500);
                $table->string('foto')->nullable();
                $table->timestamp('jadwal_lama')->nullable();
                $table->timestamp('jadwal_baru')->nullable();
                $table->string('status', 10)->default('berlaku'); // berlaku | ditolak
                $table->unsignedBigInteger('diputuskan_oleh')->nullable();
                $table->timestamp('diputuskan_at')->nullable();
                $table->string('catatan_admin', 500)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_jadwal_ulang');
        Schema::dropIfExists('gangguan_pengecualian');
        Schema::table('work_order', function (Blueprint $table) {
            if (Schema::hasColumn('work_order', 'jadwal_ulang')) {
                $table->dropColumn(['jadwal_ulang', 'jadwal_awal']);
            }
        });
        Schema::table('gangguan_jaringan', function (Blueprint $table) {
            if (Schema::hasColumn('gangguan_jaringan', 'jadwal_at')) {
                $table->dropColumn(['jadwal_at', 'jadwal_alasan', 'respon_at', 'respon_oleh', 'pengecualian_id']);
            }
        });
    }
};

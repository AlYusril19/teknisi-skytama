<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gangguan jaringan (pelanggan / router down, dipantau dari API Billing) dan aduan kejanggalan dari mitra.
 * Aditif: tabel baru + kolom nullable ditangani_at / ditangani_oleh di tiket (KPI operator).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gangguan_jaringan')) {
            Schema::create('gangguan_jaringan', function (Blueprint $table) {
                $table->id();
                $table->string('jenis', 10)->default('pelanggan'); // pelanggan | router
                $table->unsignedBigInteger('billing_service_id')->nullable();
                $table->unsignedBigInteger('router_id')->nullable();
                $table->string('router_nama')->nullable();
                $table->string('customer_code', 30)->nullable();
                $table->string('nama')->nullable();
                $table->string('pppoe')->nullable();
                $table->timestamp('down_at')->nullable(); // pertama terdeteksi down
                $table->timestamp('terlihat_at')->nullable(); // terakhir masih terlihat down
                $table->timestamp('up_at')->nullable(); // terdeteksi pulih
                $table->string('status', 10)->default('down'); // down | pulih
                $table->string('tindakan', 20)->nullable(); // tiket | work_order | bukan_gangguan
                $table->timestamp('tindakan_at')->nullable();
                $table->unsignedBigInteger('tindakan_oleh')->nullable();
                $table->string('tindakan_catatan', 500)->nullable();
                $table->unsignedBigInteger('tiket_id')->nullable();
                $table->unsignedBigInteger('work_order_id')->nullable();
                $table->timestamps();
                $table->index(['status', 'jenis']);
                $table->index(['customer_code', 'status']);
                $table->index('down_at');
            });
        }

        Schema::table('tiket', function (Blueprint $table) {
            if (! Schema::hasColumn('tiket', 'ditangani_at')) {
                $table->timestamp('ditangani_at')->nullable()->after('work_order_id'); // pertama dibuatkan / ditautkan WO atau ditutup
                $table->unsignedBigInteger('ditangani_oleh')->nullable()->after('ditangani_at');
            }
        });

        if (! Schema::hasTable('aduan_mitra')) {
            Schema::create('aduan_mitra', function (Blueprint $table) {
                $table->id();
                $table->string('nomor', 30)->unique();
                $table->unsignedBigInteger('mitra_id');
                $table->string('mitra_nama')->nullable();
                $table->unsignedBigInteger('penagihan_id')->nullable();
                $table->unsignedBigInteger('laporan_kerja_id')->nullable();
                $table->string('kategori', 20); // hitungan | pekerjaan | lainnya
                $table->string('dugaan', 20)->default('tidak_tahu'); // admin | teknisi | tidak_tahu
                $table->text('isi');
                $table->string('status', 10)->default('baru'); // baru | diproses | diterima | ditolak
                $table->text('keputusan_catatan')->nullable();
                $table->unsignedBigInteger('pelanggar_id')->nullable(); // user yang dinyatakan salah (bila diterima)
                $table->string('pelanggar_nama')->nullable();
                $table->string('pelanggar_kelompok', 20)->nullable(); // teknisi | operator
                $table->unsignedBigInteger('diputuskan_oleh')->nullable();
                $table->timestamp('diputuskan_at')->nullable();
                $table->timestamps();
                $table->index(['mitra_id', 'status']);
                $table->index(['status', 'diputuskan_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            if (Schema::hasColumn('tiket', 'ditangani_at')) {
                $table->dropColumn(['ditangani_at', 'ditangani_oleh']);
            }
        });
        Schema::dropIfExists('aduan_mitra');
        Schema::dropIfExists('gangguan_jaringan');
    }
};

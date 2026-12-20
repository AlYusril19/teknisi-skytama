<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NMS: mitra dedicated IP statis (PTP per VLAN). Daftar dari Billing (type=dedicated), bandwidth dari interface VLAN
 * di router (dicocokkan lewat subnet IP), ping dari server. Aditif: tabel baru + kolom nullable nms_kejadian.mitra_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nms_mitra')) {
            Schema::create('nms_mitra', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('layanan_id')->unique();          // service_id Billing
                $t->string('layanan_no', 40)->nullable();
                $t->string('pelanggan_kode', 40)->nullable()->index();
                $t->string('pelanggan_nama', 120)->nullable();
                $t->string('paket', 80)->nullable();
                $t->string('ip', 45)->nullable();
                $t->string('router_billing', 80)->nullable();            // nama router di Billing (info saja)
                $t->boolean('di_billing')->default(true);                // false = sudah tidak ada di daftar Billing
                // VLAN di router NMS: otomatis dari subnet, atau dipilih manual
                $t->unsignedBigInteger('perangkat_id')->nullable()->index();
                $t->unsignedBigInteger('interface_id')->nullable()->index();
                $t->string('subnet', 50)->nullable();
                $t->boolean('vlan_manual')->default(false);
                // kondisi terakhir
                $t->string('status', 12)->default('unknown');           // up | peringatan | down | unknown
                $t->timestamp('status_sejak')->nullable();
                $t->boolean('vlan_up')->nullable();
                $t->double('unduh_bps')->nullable();                     // ke mitra (keluar dari router)
                $t->double('unggah_bps')->nullable();                    // dari mitra
                $t->float('ping_ms')->nullable();
                $t->float('ping_loss')->nullable();
                $t->timestamp('ping_at')->nullable();
                $t->timestamp('terakhir_cek')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('nms_mitra_sampel')) {
            Schema::create('nms_mitra_sampel', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('mitra_id');
                $t->dateTime('waktu');
                $t->double('unduh_bps')->nullable();
                $t->double('unggah_bps')->nullable();
                $t->unsignedBigInteger('byte_unduh')->nullable();
                $t->unsignedBigInteger('byte_unggah')->nullable();
                $t->float('ping_ms')->nullable();
                $t->float('ping_loss')->nullable();
                $t->unique(['mitra_id', 'waktu']);
                $t->index('waktu');
            });
        }

        if (! Schema::hasTable('nms_mitra_rollup')) {
            Schema::create('nms_mitra_rollup', function (Blueprint $t) {
                $t->id();
                $t->string('tingkat', 5);                                // jam | hari
                $t->unsignedBigInteger('mitra_id');
                $t->dateTime('waktu');
                $t->double('unduh_avg')->nullable();
                $t->double('unduh_max')->nullable();
                $t->double('unggah_avg')->nullable();
                $t->double('unggah_max')->nullable();
                $t->unsignedBigInteger('byte_unduh')->default(0);
                $t->unsignedBigInteger('byte_unggah')->default(0);
                $t->float('ping_ms')->nullable();
                $t->float('ping_loss')->nullable();
                $t->unsignedInteger('jumlah')->default(0);
                $t->unsignedInteger('jumlah_ping')->default(0);
                $t->unique(['tingkat', 'mitra_id', 'waktu'], 'nms_mitra_rollup_unik');
                $t->index(['tingkat', 'waktu']);
            });
        }

        if (Schema::hasTable('nms_kejadian') && ! Schema::hasColumn('nms_kejadian', 'mitra_id')) {
            Schema::table('nms_kejadian', function (Blueprint $t) {
                $t->unsignedBigInteger('mitra_id')->nullable()->after('tautan_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nms_kejadian') && Schema::hasColumn('nms_kejadian', 'mitra_id')) {
            Schema::table('nms_kejadian', function (Blueprint $t) {
                $t->dropIndex(['mitra_id']);
                $t->dropColumn('mitra_id');
            });
        }
        foreach (['nms_mitra_rollup', 'nms_mitra_sampel', 'nms_mitra'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

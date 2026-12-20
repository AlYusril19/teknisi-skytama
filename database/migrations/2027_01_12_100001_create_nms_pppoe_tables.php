<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NMS Tahap 2 & 3 (docs/RANCANGAN-NMS.md): bandwidth & ping kualitas per pelanggan PPPoE. Aditif: tabel baru saja.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nms_pppoe')) {
            Schema::create('nms_pppoe', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('perangkat_id');                  // router tempat sesi PPPoE
                $t->string('username', 64);
                $t->unsignedInteger('if_index')->nullable();
                $t->boolean('online')->default(false);
                $t->decimal('counter_in', 20, 0)->nullable();            // arah router → interface <pppoe-user> (unduh pelanggan = keluar)
                $t->decimal('counter_out', 20, 0)->nullable();
                $t->timestamp('counter_at')->nullable();
                $t->double('unduh_bps')->nullable();                     // ke pelanggan
                $t->double('unggah_bps')->nullable();                    // dari pelanggan
                $t->timestamp('terlihat_at')->nullable();                // terakhir terlihat online
                // dari Billing (Klien API read-only)
                $t->string('pelanggan_kode', 40)->nullable()->index();
                $t->string('pelanggan_nama', 120)->nullable();
                $t->string('paket', 80)->nullable();
                $t->string('ip', 45)->nullable();
                // Tahap 3: ping kualitas
                $t->float('ping_ms')->nullable();
                $t->float('ping_loss')->nullable();
                $t->timestamp('ping_at')->nullable();
                $t->string('kualitas', 10)->nullable();                  // baik | buruk | tak_balas
                $t->timestamps();
                $t->unique(['perangkat_id', 'username']);
                $t->index('username');
            });
        }

        if (! Schema::hasTable('nms_pppoe_sampel')) {
            Schema::create('nms_pppoe_sampel', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('pppoe_id');
                $t->dateTime('waktu');
                $t->double('unduh_bps')->nullable();
                $t->double('unggah_bps')->nullable();
                $t->unsignedBigInteger('byte_unduh')->nullable();
                $t->unsignedBigInteger('byte_unggah')->nullable();
                $t->float('ping_ms')->nullable();
                $t->float('ping_loss')->nullable();
                $t->unique(['pppoe_id', 'waktu']);
                $t->index('waktu');
            });
        }

        if (! Schema::hasTable('nms_pppoe_rollup')) {
            Schema::create('nms_pppoe_rollup', function (Blueprint $t) {
                $t->id();
                $t->string('tingkat', 5);                                // jam | hari
                $t->unsignedBigInteger('pppoe_id');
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
                $t->unique(['tingkat', 'pppoe_id', 'waktu'], 'nms_pppoe_rollup_unik');
                $t->index(['tingkat', 'waktu']);
            });
        }
    }

    public function down(): void
    {
        foreach (['nms_pppoe_rollup', 'nms_pppoe_sampel', 'nms_pppoe'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

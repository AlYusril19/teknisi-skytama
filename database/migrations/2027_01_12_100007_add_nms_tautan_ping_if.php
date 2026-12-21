<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NMS: interface keluar khusus untuk ping antar-link (mis. "bridge" atau VLAN di CRS/switch, karena port anggota bridge
 * tidak bisa dipakai /ping interface=). Kosong = pakai interface link (perilaku lama). Aditif, nullable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nms_tautan') && ! Schema::hasColumn('nms_tautan', 'ping_if')) {
            Schema::table('nms_tautan', function (Blueprint $t) {
                $t->string('ping_if', 64)->nullable()->after('ping_ip');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nms_tautan') && Schema::hasColumn('nms_tautan', 'ping_if')) {
            Schema::table('nms_tautan', function (Blueprint $t) {
                $t->dropColumn('ping_if');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NMS: link yang trafiknya diukur di interface perangkat lain, mis. VLAN master di router core
 * (CRS → switch Ruijie → CRS: port CRS ikut membawa VLAN lain, angka aslinya ada di VLAN router core).
 * Kosong = trafik dari interface ujung link (perilaku lama). Aditif, nullable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nms_tautan') && ! Schema::hasColumn('nms_tautan', 'trafik_perangkat_id')) {
            Schema::table('nms_tautan', function (Blueprint $t) {
                $t->unsignedBigInteger('trafik_perangkat_id')->nullable()->after('b_if')->index();
                $t->string('trafik_if', 64)->nullable()->after('trafik_perangkat_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nms_tautan') && Schema::hasColumn('nms_tautan', 'trafik_perangkat_id')) {
            Schema::table('nms_tautan', function (Blueprint $t) {
                $t->dropIndex(['trafik_perangkat_id']);
                $t->dropColumn(['trafik_perangkat_id', 'trafik_if']);
            });
        }
    }
};

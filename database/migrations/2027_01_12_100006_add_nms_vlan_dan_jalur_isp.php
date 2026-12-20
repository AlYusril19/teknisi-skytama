<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NMS: jalur fisik ISP & VLAN di link peta. Aditif, nullable.
 * - nms_perangkat.lewat_id: perangkat tempat kabel ISP masuk (mis. CRS) bila berbeda dari router yang me-routing-nya.
 * - nms_interface.vlan_id / induk_if: VLAN & interface induknya, dibaca lewat API MikroTik (/interface/vlan).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nms_perangkat') && ! Schema::hasColumn('nms_perangkat', 'lewat_id')) {
            Schema::table('nms_perangkat', function (Blueprint $t) {
                $t->unsignedBigInteger('lewat_id')->nullable()->after('induk_id')->index();
            });
        }
        if (Schema::hasTable('nms_interface') && ! Schema::hasColumn('nms_interface', 'vlan_id')) {
            Schema::table('nms_interface', function (Blueprint $t) {
                $t->unsignedSmallInteger('vlan_id')->nullable()->after('alias');
                $t->string('induk_if', 64)->nullable()->after('vlan_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nms_interface') && Schema::hasColumn('nms_interface', 'vlan_id')) {
            Schema::table('nms_interface', function (Blueprint $t) {
                $t->dropColumn(['vlan_id', 'induk_if']);
            });
        }
        if (Schema::hasTable('nms_perangkat') && Schema::hasColumn('nms_perangkat', 'lewat_id')) {
            Schema::table('nms_perangkat', function (Blueprint $t) {
                $t->dropIndex(['lewat_id']);
                $t->dropColumn('lewat_id');
            });
        }
    }
};

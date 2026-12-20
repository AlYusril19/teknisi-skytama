<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** NMS: grup / room perangkat untuk merapikan peta (bisa diciutkan jadi satu node). Aditif, nullable. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nms_perangkat') && ! Schema::hasColumn('nms_perangkat', 'grup')) {
            Schema::table('nms_perangkat', function (Blueprint $t) {
                $t->string('grup', 60)->nullable()->after('nama')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nms_perangkat') && Schema::hasColumn('nms_perangkat', 'grup')) {
            Schema::table('nms_perangkat', function (Blueprint $t) {
                $t->dropIndex(['grup']);
                $t->dropColumn('grup');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** NMS: ping antar router per link lewat API MikroTik (ujung A → IP ujung B, keluar lewat interface link). Aditif, nullable. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nms_tautan') && ! Schema::hasColumn('nms_tautan', 'ping_aktif')) {
            Schema::table('nms_tautan', function (Blueprint $t) {
                $t->boolean('ping_aktif')->default(true)->after('label');
                $t->string('ping_ip', 45)->nullable()->after('ping_aktif');   // null = IP perangkat ujung seberang
                $t->boolean('ping_ok')->nullable()->after('ping_ip');
                $t->float('ping_ms')->nullable()->after('ping_ok');
                $t->float('ping_loss')->nullable()->after('ping_ms');
                $t->timestamp('ping_at')->nullable()->after('ping_loss');
                $t->string('ping_error', 200)->nullable()->after('ping_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nms_tautan') && Schema::hasColumn('nms_tautan', 'ping_aktif')) {
            Schema::table('nms_tautan', function (Blueprint $t) {
                $t->dropColumn(['ping_aktif', 'ping_ip', 'ping_ok', 'ping_ms', 'ping_loss', 'ping_at', 'ping_error']);
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NMS Tahap 1b (uji internet per ISP lewat API MikroTik) & notifikasi Telegram NMS. Aditif: kolom nullable saja.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nms_perangkat') && ! Schema::hasColumn('nms_perangkat', 'uji_lewat')) {
            Schema::table('nms_perangkat', function (Blueprint $t) {
                $t->string('uji_lewat', 20)->nullable()->after('if_wan');     // routing_table | interface | src_address
                $t->string('uji_nilai', 64)->nullable()->after('uji_lewat');
                $t->boolean('internet_ok')->nullable()->after('snmp_ok');
                $t->float('internet_ms')->nullable()->after('internet_ok');
                $t->float('internet_loss')->nullable()->after('internet_ms');
                $t->timestamp('internet_at')->nullable()->after('internet_loss');
                $t->string('internet_error', 200)->nullable()->after('internet_at');
            });
        }
        if (Schema::hasTable('nms_kejadian') && ! Schema::hasColumn('nms_kejadian', 'notif_buka_at')) {
            Schema::table('nms_kejadian', function (Blueprint $t) {
                $t->timestamp('notif_buka_at')->nullable();      // pesan "gangguan" terkirim
                $t->timestamp('notif_tutup_at')->nullable();     // pesan "pulih" terkirim / dilewati
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nms_perangkat', 'uji_lewat')) {
            Schema::table('nms_perangkat', fn (Blueprint $t) => $t->dropColumn(['uji_lewat', 'uji_nilai', 'internet_ok', 'internet_ms', 'internet_loss', 'internet_at', 'internet_error']));
        }
        if (Schema::hasColumn('nms_kejadian', 'notif_buka_at')) {
            Schema::table('nms_kejadian', fn (Blueprint $t) => $t->dropColumn(['notif_buka_at', 'notif_tutup_at']));
        }
    }
};

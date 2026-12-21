<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NMS peta pelanggan PPPoE (docs/RANCANGAN-NMS-PETA-PELANGGAN.md): titik OLT/PON/ODC/ODP, pasangan pelanggan ke ODP,
 * dan kejadian per titik. Aditif: tabel baru + satu kolom nullable di nms_kejadian.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nms_titik')) {
            Schema::create('nms_titik', function (Blueprint $t) {
                $t->id();
                $t->string('jenis', 10)->index();                       // olt | pon | odc | odp
                $t->string('nama', 80);
                $t->unsignedBigInteger('induk_id')->nullable()->index();  // titik hulu (kabel dari induk); ODP boleh berinduk ODP (estafet)
                $t->string('ip', 45)->nullable();                         // IP manajemen OLT (di-ping)
                $t->unsignedSmallInteger('kapasitas')->nullable();        // jumlah port ODP
                $t->decimal('lat', 10, 7)->nullable();
                $t->decimal('lng', 10, 7)->nullable();
                $t->string('alamat', 160)->nullable();
                $t->string('keterangan', 255)->nullable();
                $t->float('x')->nullable();
                $t->float('y')->nullable();
                $t->boolean('aktif')->default(true);
                $t->string('status', 12)->default('unknown');
                $t->timestamp('status_sejak')->nullable();
                $t->unsignedSmallInteger('padam_putaran')->default(0);
                $t->unsignedInteger('jml_pantau')->default(0);
                $t->unsignedInteger('jml_offline')->default(0);
                $t->unsignedInteger('jml_tak_tahu')->default(0);
                $t->boolean('ping_ok')->nullable();
                $t->float('ping_ms')->nullable();
                $t->timestamp('ping_at')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('nms_titik_pelanggan')) {
            Schema::create('nms_titik_pelanggan', function (Blueprint $t) {
                $t->id();
                $t->string('username', 64)->unique();                   // username PPPoE (huruf kecil)
                $t->unsignedBigInteger('titik_id')->index();             // ODP
                $t->unsignedSmallInteger('port')->nullable();
                $t->string('billing_state', 20)->nullable();             // state terakhir dari Billing (not_monitored = isolir/nonaktif)
                $t->string('status', 10)->nullable();                    // online | offline | abaikan | tak_tahu
                $t->timestamp('status_sejak')->nullable();
                $t->timestamps();
            });
        }
        if (Schema::hasTable('nms_kejadian') && ! Schema::hasColumn('nms_kejadian', 'titik_id')) {
            Schema::table('nms_kejadian', function (Blueprint $t) {
                $t->unsignedBigInteger('titik_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nms_kejadian') && Schema::hasColumn('nms_kejadian', 'titik_id')) {
            Schema::table('nms_kejadian', function (Blueprint $t) {
                $t->dropIndex(['titik_id']);
                $t->dropColumn('titik_id');
            });
        }
        Schema::dropIfExists('nms_titik_pelanggan');
        Schema::dropIfExists('nms_titik');
    }
};

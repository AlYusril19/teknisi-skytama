<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul NMS (docs/RANCANGAN-NMS.md). Aditif: hanya tabel baru berawalan nms_.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nms_perangkat')) {
            Schema::create('nms_perangkat', function (Blueprint $t) {
                $t->id();
                $t->string('nama', 80);
                // server (titik pantau web ini) | router_core | router_distribusi | isp | acuan (IP publik acuan internet)
                $t->string('jenis', 20)->index();
                $t->string('ip', 45)->nullable();
                $t->unsignedBigInteger('induk_id')->nullable()->index(); // ISP: router tempat ISP menempel
                $t->string('peran_isp', 10)->nullable();                 // utama | backup
                $t->unsignedSmallInteger('urutan')->default(1);          // urutan ISP (1 = utama)
                $t->string('if_wan', 64)->nullable();                    // ISP: nama interface WAN di router induk
                $t->boolean('snmp_aktif')->default(false);
                $t->string('snmp_versi', 3)->nullable();                 // null = bawaan .env
                $t->text('snmp_community')->nullable();                  // terenkripsi, null = bawaan .env
                $t->boolean('aktif')->default(true);
                $t->integer('peta_x')->nullable();
                $t->integer('peta_y')->nullable();
                $t->string('catatan', 255)->nullable();
                // hasil putaran terakhir
                $t->string('status', 15)->default('unknown');            // up | peringatan | down | terdampak | unknown
                $t->timestamp('status_sejak')->nullable();
                $t->timestamp('terakhir_cek')->nullable();
                $t->float('latensi_ms')->nullable();
                $t->float('loss_persen')->nullable();
                $t->float('cpu_persen')->nullable();
                $t->float('mem_persen')->nullable();
                $t->unsignedBigInteger('uptime_detik')->nullable();
                $t->boolean('snmp_ok')->nullable();
                $t->json('info')->nullable();                            // sysName, sysDescr, dll.
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('nms_interface')) {
            Schema::create('nms_interface', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('perangkat_id');
                $t->unsignedInteger('if_index');
                $t->string('nama', 64);
                $t->string('alias', 128)->nullable();
                $t->unsignedBigInteger('kecepatan_mbps')->nullable();
                $t->unsignedTinyInteger('oper_status')->nullable();      // 1 up, 2 down (IF-MIB)
                $t->decimal('counter_in', 20, 0)->nullable();
                $t->decimal('counter_out', 20, 0)->nullable();
                $t->timestamp('counter_at')->nullable();
                $t->double('in_bps')->nullable();
                $t->double('out_bps')->nullable();
                $t->boolean('dipantau')->default(true);                  // simpan sampel trafik
                $t->timestamp('terlihat_at')->nullable();
                $t->timestamps();
                $t->unique(['perangkat_id', 'nama']);
            });
        }

        if (! Schema::hasTable('nms_tautan')) {
            Schema::create('nms_tautan', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('a_perangkat_id');
                $t->string('a_if', 64)->nullable();
                $t->unsignedBigInteger('b_perangkat_id');
                $t->string('b_if', 64)->nullable();
                $t->unsignedInteger('kapasitas_mbps')->nullable();
                $t->string('jenis', 10)->default('ring');                // ring | uplink
                $t->string('label', 80)->nullable();
                $t->string('status', 10)->default('unknown');            // up | down | unknown
                $t->timestamp('status_sejak')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('nms_sampel')) {
            Schema::create('nms_sampel', function (Blueprint $t) {
                $t->id();
                $t->string('sensor', 10);                                // ping | if | sistem
                $t->unsignedBigInteger('perangkat_id');
                $t->unsignedBigInteger('interface_id')->nullable();
                $t->dateTime('waktu');
                $t->double('nilai1')->nullable();                        // ping: latensi | if: in bps | sistem: cpu %
                $t->double('nilai2')->nullable();                        // ping: loss %  | if: out bps | sistem: mem %
                $t->index(['perangkat_id', 'sensor', 'waktu']);
                $t->index(['interface_id', 'waktu']);
                $t->index('waktu');
            });
        }

        if (! Schema::hasTable('nms_rollup')) {
            Schema::create('nms_rollup', function (Blueprint $t) {
                $t->id();
                $t->string('tingkat', 5);                                // jam | hari
                $t->string('sensor', 10);
                $t->unsignedBigInteger('perangkat_id');
                $t->unsignedBigInteger('interface_id')->default(0);      // 0 = bukan sensor interface
                $t->dateTime('waktu');
                $t->double('avg1')->nullable();
                $t->double('max1')->nullable();
                $t->double('avg2')->nullable();
                $t->double('max2')->nullable();
                $t->unsignedInteger('jumlah')->default(0);
                $t->unique(['tingkat', 'sensor', 'perangkat_id', 'interface_id', 'waktu'], 'nms_rollup_unik');
                $t->index(['tingkat', 'waktu']);
            });
        }

        if (! Schema::hasTable('nms_kejadian')) {
            Schema::create('nms_kejadian', function (Blueprint $t) {
                $t->id();
                // down | terdampak | peringatan | tautan_putus | failover | isp_down | internet_putus
                $t->string('jenis', 20);
                $t->unsignedBigInteger('perangkat_id')->nullable()->index();
                $t->unsignedBigInteger('tautan_id')->nullable()->index();
                $t->dateTime('mulai');
                $t->dateTime('selesai')->nullable();
                $t->string('keterangan', 255)->nullable();
                $t->timestamps();
                $t->index(['selesai', 'mulai']);
            });
        }
    }

    public function down(): void
    {
        foreach (['nms_kejadian', 'nms_rollup', 'nms_sampel', 'nms_tautan', 'nms_interface', 'nms_perangkat'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

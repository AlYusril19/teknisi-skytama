<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Divisi magang (aditif, aman untuk data produksi):
 * - magang_pengelola: penunjukan admin magang, berlaku setelah disetujui admin Skytama.
 * - kpi_periode.divisi: periode KPI Skytama dan magang terpisah (data lama = skytama).
 *   Unik periode diganti unik (periode, divisi); tidak ada data yang hilang.
 * - role magang_admin (portal admin, izin magang.divisi) bila belum ada; role admin mendapat izin magang.setujui.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('magang_pengelola')) {
            Schema::create('magang_pengelola', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->unique();
                $t->string('status', 12)->default('menunggu'); // menunggu | disetujui | ditolak | dicabut
                $t->string('catatan', 500)->nullable(); // alasan pengajuan
                $t->unsignedBigInteger('diputus_oleh')->nullable();
                $t->timestamp('diputus_at')->nullable();
                $t->string('catatan_putus', 500)->nullable();
                $t->timestamps();
                $t->index('status');
            });
        }

        if (! Schema::hasColumn('kpi_periode', 'divisi')) {
            Schema::table('kpi_periode', function (Blueprint $t) {
                $t->string('divisi', 20)->default('skytama')->after('periode');
            });
            Schema::table('kpi_periode', function (Blueprint $t) {
                $t->unique(['periode', 'divisi']);
            });
            Schema::table('kpi_periode', function (Blueprint $t) {
                $t->dropUnique('kpi_periode_periode_unique');
            });
        }

        if (Schema::hasTable('peran') && ! DB::table('peran')->where('kode', 'magang_admin')->exists()) {
            DB::table('peran')->insert([
                'kode' => 'magang_admin', 'nama' => 'Admin magang', 'portal' => 'admin',
                'izin' => json_encode(['magang.divisi']), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        // admin Skytama menyetujui admin magang & menerima evaluasi garansi divisi magang (superadmin bisa mengubahnya di Peran & Izin)
        if (Schema::hasTable('peran') && ($admin = DB::table('peran')->where('kode', 'admin')->first())) {
            $izin = json_decode((string) $admin->izin, true) ?: [];
            if (! in_array('*', $izin, true) && ! in_array('magang.setujui', $izin, true)) {
                DB::table('peran')->where('id', $admin->id)->update(['izin' => json_encode(array_values(array_merge($izin, ['magang.setujui']))), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('magang_pengelola');
        if (Schema::hasColumn('kpi_periode', 'divisi')) {
            DB::table('kpi_periode')->where('divisi', '!=', 'skytama')->delete();
            Schema::table('kpi_periode', function (Blueprint $t) {
                $t->unique('periode');
            });
            Schema::table('kpi_periode', function (Blueprint $t) {
                $t->dropUnique(['periode', 'divisi']);
                $t->dropColumn('divisi');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi tahap A3 (docs/RANCANGAN-ABSENSI.md), aditif:
 * - absen_izin: izin telat / setengah hari per tanggal shift (diajukan staf sebelum shift, atau dicatat admin lewat telepon).
 *   Tabel sendiri, bukan pengajuan_izin, karena izin di sana membuat seharian dianggap libur di jadwal.
 * - absen_catatan: catatan disiplin absen (telat / tidak hadir / lupa pulang / pulang cepat), alur alasan -> putusan
 *   seperti work_order_catatan.
 * - absensi: tanda urgensi (diminta datang lebih awal, boleh ditandai setelah kejadian) + izin yang dipakai.
 * - role admin mendapat izin absen.urgensi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('absen_izin')) {
            Schema::create('absen_izin', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->string('divisi', 20)->default('skytama');
                $t->date('tanggal'); // tanggal shift
                $t->string('jenis', 15); // telat | setengah_hari
                $t->time('jam_tiba')->nullable(); // perkiraan jam tiba (izin telat)
                $t->string('alasan', 500);
                $t->decimal('lat', 10, 7)->nullable();
                $t->decimal('lng', 10, 7)->nullable();
                $t->string('status', 10)->default('menunggu'); // menunggu | disetujui | ditolak | batal
                $t->string('potongan', 10)->nullable(); // tanpa | ringan (saat disetujui)
                $t->unsignedBigInteger('dicatat_oleh')->nullable(); // diisi = dicatat admin (izin lewat telepon)
                $t->unsignedBigInteger('putus_oleh')->nullable();
                $t->dateTime('putus_at')->nullable();
                $t->string('catatan_putus', 255)->nullable();
                $t->timestamps();
                $t->index(['user_id', 'tanggal']);
                $t->index(['status', 'divisi']);
            });
        }

        if (! Schema::hasTable('absen_catatan')) {
            Schema::create('absen_catatan', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->string('divisi', 20)->default('skytama');
                $t->unsignedBigInteger('absensi_id')->nullable();
                $t->date('tanggal');
                $t->string('jenis', 15); // telat | tidak_hadir | lupa_pulang | pulang_cepat
                $t->integer('menit')->default(0);
                $t->string('bobot', 10)->default('penuh'); // penuh | ringan (izin telat potongan ringan)
                $t->string('status', 12)->default('aktif'); // aktif | diajukan | dikecualikan
                $t->text('alasan')->nullable();
                $t->dateTime('diajukan_at')->nullable();
                $t->unsignedBigInteger('putus_oleh')->nullable();
                $t->dateTime('diputus_at')->nullable();
                $t->string('catatan_putus', 255)->nullable();
                $t->timestamps();
                $t->unique(['user_id', 'tanggal', 'jenis']);
                $t->index(['status', 'divisi']);
            });
        }

        if (Schema::hasTable('absensi') && ! Schema::hasColumn('absensi', 'urgensi')) {
            Schema::table('absensi', function (Blueprint $t) {
                $t->unsignedBigInteger('izin_id')->nullable();
                $t->boolean('urgensi')->default(false);
                $t->unsignedBigInteger('urgensi_oleh')->nullable();
                $t->dateTime('urgensi_at')->nullable();
                $t->string('urgensi_catatan', 255)->nullable();
            });
        }

        if (Schema::hasTable('peran') && ($admin = DB::table('peran')->where('kode', 'admin')->first())) {
            $izin = json_decode((string) $admin->izin, true) ?: [];
            if (! in_array('*', $izin, true) && ! in_array('absen.urgensi', $izin, true)) {
                $izin[] = 'absen.urgensi';
                DB::table('peran')->where('id', $admin->id)->update(['izin' => json_encode(array_values($izin)), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('absensi') && Schema::hasColumn('absensi', 'urgensi')) {
            Schema::table('absensi', function (Blueprint $t) {
                $t->dropColumn(['izin_id', 'urgensi', 'urgensi_oleh', 'urgensi_at', 'urgensi_catatan']);
            });
        }
        Schema::dropIfExists('absen_catatan');
        Schema::dropIfExists('absen_izin');
        if (Schema::hasTable('peran') && ($admin = DB::table('peran')->where('kode', 'admin')->first())) {
            $izin = array_values(array_diff(json_decode((string) $admin->izin, true) ?: [], ['absen.urgensi']));
            DB::table('peran')->where('id', $admin->id)->update(['izin' => json_encode($izin), 'updated_at' => now()]);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi karyawan tahap A1 (docs/RANCANGAN-ABSENSI.md), aditif:
 * - absen_area: titik + radius tempat absen sah. divisi kosong = semua, 'magang' = khusus anak magang.
 * - absensi: satu baris per orang per tanggal shift (shift malam = tanggal mulai shift). Jadwal rencana disalin
 *   saat absen masuk, jadi jadwal_kerja_tanggal TIDAK ditimpa.
 * - role admin mendapat izin absen.kelola, absen.setujui, absen.pantau_magang (superadmin bisa mengubah di Peran & Izin).
 * Fitur tetap mati sampai admin menyalakan saklar absen_aktif.
 */
return new class extends Migration
{
    private const IZIN_ADMIN = ['absen.kelola', 'absen.setujui', 'absen.pantau_magang'];

    public function up(): void
    {
        if (! Schema::hasTable('absen_area')) {
            Schema::create('absen_area', function (Blueprint $t) {
                $t->id();
                $t->string('nama', 100);
                $t->decimal('lat', 10, 7);
                $t->decimal('lng', 10, 7);
                $t->unsignedInteger('radius_m')->default(100);
                $t->string('divisi', 20)->nullable(); // null = semua, magang = khusus anak magang
                $t->boolean('aktif')->default(true);
                $t->unsignedBigInteger('diubah_oleh')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('absensi')) {
            Schema::create('absensi', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->date('tanggal');
                $t->string('divisi', 20)->default('skytama');
                $t->dateTime('jadwal_mulai')->nullable();
                $t->dateTime('jadwal_selesai')->nullable();
                $t->string('jadwal_label', 100)->nullable();
                $t->string('status', 12)->nullable(); // awal | tepat | telat | tidak_hadir (dari jam masuk)
                $t->integer('menit_telat')->default(0); // menit setelah jam mulai shift (tanpa dikurangi toleransi)
                $t->integer('menit_awal')->default(0); // menit sebelum jam mulai shift
                $t->integer('menit_pulang_cepat')->default(0);
                foreach (['masuk', 'pulang'] as $j) {
                    $t->dateTime($j . '_at')->nullable();
                    $t->decimal($j . '_lat', 10, 7)->nullable();
                    $t->decimal($j . '_lng', 10, 7)->nullable();
                    $t->unsignedInteger($j . '_akurasi')->nullable();
                    $t->unsignedBigInteger($j . '_area_id')->nullable();
                    $t->unsignedInteger($j . '_jarak_m')->nullable(); // jarak ke area terdekat
                    $t->string($j . '_foto')->nullable();
                    $t->string($j . '_cara', 10)->nullable(); // kamera | unggah
                    $t->string($j . '_sah', 10)->nullable(); // sah | menunggu | disetujui | ditolak
                    $t->string($j . '_alasan', 255)->nullable(); // kenapa menunggu persetujuan
                    $t->string($j . '_catatan', 255)->nullable(); // catatan staf
                    $t->unsignedBigInteger($j . '_putus_oleh')->nullable();
                    $t->dateTime($j . '_putus_at')->nullable();
                    $t->string($j . '_catatan_putus', 255)->nullable();
                }
                $t->timestamps();
                $t->unique(['user_id', 'tanggal']);
                $t->index(['tanggal', 'divisi']);
            });
        }

        if (Schema::hasTable('peran') && ($admin = DB::table('peran')->where('kode', 'admin')->first())) {
            $izin = json_decode((string) $admin->izin, true) ?: [];
            if (! in_array('*', $izin, true)) {
                $baru = array_values(array_unique(array_merge($izin, self::IZIN_ADMIN)));
                if ($baru !== $izin) {
                    DB::table('peran')->where('id', $admin->id)->update(['izin' => json_encode($baru), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('absensi');
        Schema::dropIfExists('absen_area');
        if (Schema::hasTable('peran') && ($admin = DB::table('peran')->where('kode', 'admin')->first())) {
            $izin = json_decode((string) $admin->izin, true) ?: [];
            DB::table('peran')->where('id', $admin->id)->update(['izin' => json_encode(array_values(array_diff($izin, self::IZIN_ADMIN))), 'updated_at' => now()]);
        }
    }
};

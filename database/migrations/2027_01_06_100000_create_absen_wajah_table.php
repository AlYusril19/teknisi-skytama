<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi tahap A2 (docs/RANCANGAN-ABSENSI.md), aditif:
 * - absen_wajah: pendaftaran wajah staf. Ciri wajah (angka 128 per sampel) disimpan terenkripsi, bukan foto.
 *   Foto pendaftaran hanya untuk dicek admin, dihapus setelah diputuskan.
 * - absensi: hasil pencocokan wajah & cek kedip per absen masuk / pulang (semua nullable).
 * Fitur tetap mati sampai admin menyalakan saklar absen_wajah_aktif.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('absen_wajah')) {
            Schema::create('absen_wajah', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->string('divisi', 20)->default('skytama');
                $t->longText('ciri')->nullable(); // JSON terenkripsi; dikosongkan saat diganti / ditolak / dihapus
                $t->unsignedTinyInteger('jumlah_sampel')->default(0);
                $t->string('foto')->nullable(); // foto cek untuk admin, sementara
                $t->string('status', 12)->default('menunggu'); // menunggu | disetujui | ditolak | diganti | dihapus
                $t->dateTime('setuju_at')->nullable(); // staf menyetujui pemakaian data wajah
                $t->date('berlaku_sampai')->nullable();
                $t->unsignedBigInteger('putus_oleh')->nullable();
                $t->dateTime('putus_at')->nullable();
                $t->string('catatan_putus', 255)->nullable();
                $t->timestamps();
                $t->index(['user_id', 'status']);
            });
        }

        if (Schema::hasTable('absensi') && ! Schema::hasColumn('absensi', 'masuk_wajah')) {
            Schema::table('absensi', function (Blueprint $t) {
                foreach (['masuk', 'pulang'] as $j) {
                    // cocok | tidak_cocok | belum_daftar | kedaluwarsa | tidak_terdeteksi; null = pencocokan wajah mati
                    $t->string($j . '_wajah', 20)->nullable();
                    $t->decimal($j . '_wajah_jarak', 5, 3)->nullable();
                    $t->boolean($j . '_kedip')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('absensi') && Schema::hasColumn('absensi', 'masuk_wajah')) {
            Schema::table('absensi', function (Blueprint $t) {
                $t->dropColumn(['masuk_wajah', 'masuk_wajah_jarak', 'masuk_kedip', 'pulang_wajah', 'pulang_wajah_jarak', 'pulang_kedip']);
            });
        }
        Schema::dropIfExists('absen_wajah');
    }
};

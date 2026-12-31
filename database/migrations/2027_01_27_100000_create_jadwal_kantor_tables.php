<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kantor tempat anak magang dijadwalkan per tanggal, dan izin mengambil anak yang sudah dijadwalkan kantor lain (App\Services\JadwalKantor). Aditif. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jadwal_kantor')) {
            Schema::create('jadwal_kantor', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->date('tanggal');
                $t->unsignedBigInteger('area_id'); // absen_area (kantor pusat / cabang)
                $t->unsignedBigInteger('oleh')->nullable();
                $t->boolean('oleh_pic')->default(false); // false = admin magang
                $t->timestamps();
                $t->unique(['user_id', 'tanggal']);
                $t->index(['tanggal', 'area_id']);
            });
        }
        if (! Schema::hasTable('jadwal_kantor_izin')) {
            Schema::create('jadwal_kantor_izin', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->index(); // anak magang yang diminta
                $t->json('tanggal'); // daftar Y-m-d
                $t->unsignedBigInteger('shift_kerja_id');
                $t->unsignedBigInteger('dari_area_id'); // kantor yang memegang jadwalnya
                $t->unsignedBigInteger('ke_area_id');
                $t->string('alasan', 255)->nullable();
                $t->string('status', 15)->default('menunggu')->index(); // menunggu | disetujui | ditolak | dibatalkan
                $t->unsignedBigInteger('diajukan_oleh');
                $t->unsignedBigInteger('diputus_oleh')->nullable();
                $t->timestamp('diputus_at')->nullable();
                $t->string('catatan_putus', 255)->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jadwal_kantor_izin');
        Schema::dropIfExists('jadwal_kantor');
    }
};

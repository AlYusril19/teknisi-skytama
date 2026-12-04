<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pondasi jadwal kerja per pengguna (docs/RANCANGAN-FSM.md, Tahap 5b).
 * - jadwal_kerja_pola: jadwal tetap mingguan (shift per hari).
 * - jadwal_kerja_tanggal: per tanggal (tukar shift / libur / cuti dari admin, atau jam hadir dari web absensi nanti).
 * - gangguan_jaringan: penanda notifikasi Telegram (sudah dikabari / sudah diingatkan).
 * Aditif saja; tanpa data jadwal, perilaku lama (jam kantor global) tetap berlaku.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jadwal_kerja_pola')) {
            Schema::create('jadwal_kerja_pola', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedTinyInteger('hari'); // ISO 1 = Senin … 7 = Minggu
                $table->unsignedBigInteger('shift_kerja_id')->nullable();
                $table->time('jam_mulai')->nullable(); // diisi bila tidak memakai shift
                $table->time('jam_selesai')->nullable();
                $table->unsignedBigInteger('diubah_oleh')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'hari']);
            });
        }

        if (! Schema::hasTable('jadwal_kerja_tanggal')) {
            Schema::create('jadwal_kerja_tanggal', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->date('tanggal');
                $table->string('status', 10)->default('kerja'); // kerja | libur | cuti | izin | sakit
                $table->unsignedBigInteger('shift_kerja_id')->nullable();
                $table->dateTime('mulai_at')->nullable(); // jam kerja sebenarnya (shift custom / jam hadir absensi)
                $table->dateTime('selesai_at')->nullable();
                $table->string('sumber', 10)->default('admin'); // admin | absensi
                $table->string('referensi', 100)->nullable(); // id data di web absensi
                $table->string('catatan', 255)->nullable();
                $table->unsignedBigInteger('diubah_oleh')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'tanggal']);
                $table->index('tanggal');
            });
        }

        Schema::table('gangguan_jaringan', function (Blueprint $table) {
            if (! Schema::hasColumn('gangguan_jaringan', 'dikabari_at')) {
                $table->timestamp('dikabari_at')->nullable()->after('pengecualian_id');
                $table->timestamp('diingatkan_at')->nullable()->after('dikabari_at');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jadwal_kerja_tanggal');
        Schema::dropIfExists('jadwal_kerja_pola');
        Schema::table('gangguan_jaringan', function (Blueprint $table) {
            if (Schema::hasColumn('gangguan_jaringan', 'dikabari_at')) {
                $table->dropColumn(['dikabari_at', 'diingatkan_at']);
            }
        });
    }
};

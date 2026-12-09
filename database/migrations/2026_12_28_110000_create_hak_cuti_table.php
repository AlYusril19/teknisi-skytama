<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hak cuti per pengguna (tabel baru, data lama tidak diubah): hanya pemegang hak yang bisa mengajukan cuti,
 * dibatasi jatah hari per tahun. Izin & sakit tidak terpengaruh. Semua pengguna mulai tanpa hak.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hak_cuti')) {
            Schema::create('hak_cuti', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->unique();
                $t->unsignedSmallInteger('jatah_hari'); // per tahun kalender
                $t->string('catatan', 255)->nullable();
                $t->unsignedBigInteger('diubah_oleh')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hak_cuti');
    }
};

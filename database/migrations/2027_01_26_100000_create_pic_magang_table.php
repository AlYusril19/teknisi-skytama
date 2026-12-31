<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PIC magang per kantor cabang (App\Services\PicMagang). Tanpa baris = absensi magang diurus admin magang seperti biasa. Aditif. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pic_magang')) {
            Schema::create('pic_magang', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->unique(); // satu orang memegang satu kantor; satu kantor boleh beberapa PIC
                $t->unsignedBigInteger('area_id')->index(); // absen_area (kantor cabang)
                $t->unsignedBigInteger('diubah_oleh')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pic_magang');
    }
};

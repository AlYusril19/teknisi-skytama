<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kantor tetap per staf, opsional (App\Services\KantorLaporan). Tanpa baris = kantornya mengikuti absen. Aditif. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kantor_tetap')) {
            Schema::create('kantor_tetap', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->unique();
                $t->unsignedBigInteger('area_id'); // absen_area (kantor pusat / cabang)
                $t->unsignedBigInteger('diubah_oleh')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kantor_tetap');
    }
};

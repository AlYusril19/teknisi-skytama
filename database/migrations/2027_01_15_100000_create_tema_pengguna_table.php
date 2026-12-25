<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tema tampilan per pengguna (App\Services\Tema). Aditif: tabel baru, tidak menyentuh tabel lain. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tema_pengguna')) {
            Schema::create('tema_pengguna', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->primary(); // id user Gudang
                $table->text('isi');
                $table->timestamp('updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tema_pengguna');
    }
};

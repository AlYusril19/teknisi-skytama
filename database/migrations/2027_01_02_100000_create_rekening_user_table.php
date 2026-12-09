<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integrasi finance tahap 3: rekening penerima pencairan reimburse, diisi sendiri oleh teknisi / admin di profil.
 * Tabel baru, tidak menyentuh data lama. nomor_rekening disimpan terenkripsi (cast TeksTerenkripsi).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rekening_user')) {
            return;
        }
        Schema::create('rekening_user', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique(); // id user Gudang
            $table->string('nama_bank', 60);                 // bank atau e-wallet, diketik bebas
            $table->text('nomor_rekening');                  // terenkripsi
            $table->string('atas_nama', 100);
            $table->dateTime('diubah_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rekening_user');
    }
};

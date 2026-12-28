<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Barang yang dicatat teknisi selama work order dikerjakan (satu baris per orang), disalin ke laporan. Aditif. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('work_order_barang')) {
            Schema::create('work_order_barang', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('work_order_id');
                $table->unsignedBigInteger('user_id');
                $table->json('barang')->nullable(); // [{id, jumlah, kondisi?, nama}]
                $table->json('barang_kembali')->nullable();
                $table->timestamps();
                $table->unique(['work_order_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_barang');
    }
};

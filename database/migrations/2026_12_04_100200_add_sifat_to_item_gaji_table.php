<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sifat komponen gaji untuk perhitungan tagihan mitra.
     * Default true/false dipilih agar item yang sudah ada dihitung sama seperti sekarang
     * (semua item tambah/potong masuk tarif per jam, lembur, dan libur; tidak ada transport).
     */
    public function up(): void
    {
        Schema::table('item_gaji', function (Blueprint $table) {
            $table->boolean('dasar_tarif_jam')->default(true);
            $table->boolean('dasar_lembur')->default(true);
            $table->boolean('dasar_libur')->default(true);
            $table->boolean('transport_harian')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('item_gaji', function (Blueprint $table) {
            $table->dropColumn(['dasar_tarif_jam', 'dasar_lembur', 'dasar_libur', 'transport_harian']);
        });
    }
};

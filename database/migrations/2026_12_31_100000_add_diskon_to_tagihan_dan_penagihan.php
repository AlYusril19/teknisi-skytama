<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integrasi finance tahap 1: catat tagihan sebelum diskon & besar potongannya.
 * - tagihan.total_biaya TETAP = nilai yang ditagihkan (sudah dipotong diskon); rumus tidak berubah.
 * - penagihan: total invoice dibekukan (sebelum diskon, diskon, yang harus dibayar).
 * Hanya kolom baru yang boleh kosong; data lama diisi lewat `php artisan finance:isi-diskon-tagihan`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tagihan', function (Blueprint $table) {
            if (! Schema::hasColumn('tagihan', 'total_sebelum_diskon')) {
                $table->decimal('total_sebelum_diskon', 15, 0)->nullable();
            }
            if (! Schema::hasColumn('tagihan', 'potongan_diskon')) {
                $table->decimal('potongan_diskon', 15, 0)->nullable();
            }
        });
        Schema::table('penagihan', function (Blueprint $table) {
            if (! Schema::hasColumn('penagihan', 'total_sebelum_diskon')) {
                $table->decimal('total_sebelum_diskon', 15, 0)->nullable();
            }
            if (! Schema::hasColumn('penagihan', 'total_diskon')) {
                $table->decimal('total_diskon', 15, 0)->nullable();
            }
            if (! Schema::hasColumn('penagihan', 'total_tagihan')) {
                $table->decimal('total_tagihan', 15, 0)->nullable();
            }
            if (! Schema::hasColumn('penagihan', 'total_dibekukan_at')) {
                $table->timestamp('total_dibekukan_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['total_sebelum_diskon', 'potongan_diskon'] as $c) {
            if (Schema::hasColumn('tagihan', $c)) {
                Schema::table('tagihan', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
        foreach (['total_sebelum_diskon', 'total_diskon', 'total_tagihan', 'total_dibekukan_at'] as $c) {
            if (Schema::hasColumn('penagihan', $c)) {
                Schema::table('penagihan', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};

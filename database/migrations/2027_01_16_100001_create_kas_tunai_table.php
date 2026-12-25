<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kebutuhan web finance T2 & T6 (docs/KEBUTUHAN-WEB-FINANCE.md), aditif:
 * - kas_tunai: tempat uang tunai masuk / keluar, sama dengan web gudang. Sengaja terpisah dari rekening_bank,
 *   karena tabel itu tampil ke mitra sebagai tujuan transfer;
 * - pembayaran.kas_id, pencairan_reimburse.kas_id, pencairan_reimburse.tanggal_bayar: data lama tetap kosong.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kas_tunai')) {
            Schema::create('kas_tunai', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 60)->unique();
                $table->boolean('aktif')->default(true);
                $table->unsignedSmallInteger('urutan')->default(0);
                $table->timestamps();
            });
        }
        foreach (['Cash Finance', 'Kas Brankas'] as $i => $nama) {
            DB::table('kas_tunai')->insertOrIgnore(['nama' => $nama, 'aktif' => true, 'urutan' => $i + 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (['pembayaran', 'pencairan_reimburse'] as $tabel) {
            if (! Schema::hasColumn($tabel, 'kas_id')) {
                Schema::table($tabel, fn (Blueprint $table) => $table->unsignedBigInteger('kas_id')->nullable()->index());
            }
        }
        if (! Schema::hasColumn('pencairan_reimburse', 'tanggal_bayar')) {
            Schema::table('pencairan_reimburse', fn (Blueprint $table) => $table->date('tanggal_bayar')->nullable()->index());
        }
    }

    public function down(): void
    {
        foreach ([['pencairan_reimburse', 'tanggal_bayar'], ['pencairan_reimburse', 'kas_id'], ['pembayaran', 'kas_id']] as [$tabel, $kolom]) {
            if (Schema::hasColumn($tabel, $kolom)) {
                Schema::table($tabel, function (Blueprint $table) use ($kolom) {
                    $table->dropIndex([$kolom]);
                    $table->dropColumn($kolom);
                });
            }
        }
        Schema::dropIfExists('kas_tunai');
    }
};

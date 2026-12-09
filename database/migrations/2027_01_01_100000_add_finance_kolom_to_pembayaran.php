<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integrasi finance tahap 2: uang masuk (pembayaran) bisa dicocokkan dengan mutasi bank dan tidak pernah hilang.
 * - data pengirim / transfer (opsional, diisi mitra atau admin);
 * - siapa & kapan mengonfirmasi (tanggal_konfirmasi lama tetap diisi);
 * - hapus diganti batal (dibatalkan_*), plus soft delete sebagai pengaman.
 * Semua kolom baru boleh kosong; data lama tidak diubah.
 */
return new class extends Migration
{
    private const KOLOM = [
        'nomor_referensi', 'bank_pengirim', 'rekening_pengirim', 'waktu_transfer',
        'dikonfirmasi_oleh', 'dikonfirmasi_at', 'dibatalkan_oleh', 'dibatalkan_at', 'alasan_batal', 'deleted_at',
    ];

    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $ada = fn (string $c) => Schema::hasColumn('pembayaran', $c);
            if (! $ada('nomor_referensi')) {
                $table->string('nomor_referensi', 64)->nullable();
            }
            if (! $ada('bank_pengirim')) {
                $table->string('bank_pengirim', 60)->nullable();
            }
            if (! $ada('rekening_pengirim')) {
                $table->string('rekening_pengirim', 40)->nullable();
            }
            if (! $ada('waktu_transfer')) {
                $table->dateTime('waktu_transfer')->nullable();
            }
            if (! $ada('dikonfirmasi_oleh')) {
                $table->unsignedBigInteger('dikonfirmasi_oleh')->nullable();
            }
            if (! $ada('dikonfirmasi_at')) {
                $table->dateTime('dikonfirmasi_at')->nullable();
            }
            if (! $ada('dibatalkan_oleh')) {
                $table->unsignedBigInteger('dibatalkan_oleh')->nullable();
            }
            if (! $ada('dibatalkan_at')) {
                $table->dateTime('dibatalkan_at')->nullable();
            }
            if (! $ada('alasan_batal')) {
                $table->string('alasan_batal', 255)->nullable();
            }
            if (! $ada('deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        foreach (self::KOLOM as $c) {
            if (Schema::hasColumn('pembayaran', $c)) {
                Schema::table('pembayaran', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};

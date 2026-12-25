<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saldo mitra (docs/RANCANGAN-SALDO-MITRA.md), aditif:
 * - pembayaran.kelebihan: bagian uang yang diterima tetapi tidak dipakai membayar tagihannya (masuk saldo);
 * - saldo_mitra: satu baris per pemilik saldo (pelanggan Gudang atau mitra tidak terdaftar), sekaligus baris yang dikunci;
 * - pencairan_saldo: pencairan & transfer kembali, tidak pernah dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pembayaran', 'kelebihan')) {
            Schema::table('pembayaran', fn (Blueprint $table) => $table->decimal('kelebihan', 15, 0)->default(0));
        }
        if (! Schema::hasTable('saldo_mitra')) {
            Schema::create('saldo_mitra', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_id')->nullable()->unique();
                $table->unsignedBigInteger('mitra_luar_id')->nullable()->unique();
                $table->string('nama', 150)->nullable();
                $table->decimal('saldo', 15, 0)->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('pencairan_saldo')) {
            Schema::create('pencairan_saldo', function (Blueprint $table) {
                $table->id();
                $table->foreignId('saldo_mitra_id')->constrained('saldo_mitra')->restrictOnDelete();
                $table->unsignedBigInteger('pembayaran_id')->nullable()->index(); // transfer kembali: pembayaran asalnya
                $table->string('jenis', 20); // pencairan | transfer_kembali
                $table->string('status', 20)->default('menunggu')->index(); // menunggu | disetujui | ditolak | dicairkan | dibatalkan
                $table->decimal('total', 15, 0);
                $table->string('metode', 20);
                $table->string('bank_tujuan', 60)->nullable();
                $table->text('rekening_tujuan')->nullable(); // terenkripsi
                $table->string('atas_nama_tujuan', 100)->nullable();
                $table->string('alasan')->nullable();
                $table->uuid('kunci_kirim')->nullable()->unique();
                $table->unsignedBigInteger('diajukan_oleh')->nullable();
                $table->string('diajukan_nama', 100)->nullable();
                $table->unsignedBigInteger('diputus_oleh')->nullable();
                $table->string('diputus_nama', 100)->nullable();
                $table->timestamp('diputus_at')->nullable();
                $table->string('catatan_putusan')->nullable();
                $table->date('tanggal_bayar')->nullable()->index();
                $table->unsignedBigInteger('rekening_sumber_id')->nullable()->index();
                $table->unsignedBigInteger('kas_id')->nullable()->index();
                $table->string('nomor_referensi', 64)->nullable();
                $table->dateTime('waktu_transfer')->nullable();
                $table->string('bukti_transfer')->nullable();
                $table->unsignedBigInteger('dicairkan_oleh')->nullable();
                $table->timestamp('dicairkan_at')->nullable();
                $table->unsignedBigInteger('dibatalkan_oleh')->nullable();
                $table->timestamp('dibatalkan_at')->nullable();
                $table->string('alasan_batal')->nullable();
                $table->timestamps();
                $table->index(['updated_at', 'id']); // urutan API finance
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pencairan_saldo');
        Schema::dropIfExists('saldo_mitra');
        if (Schema::hasColumn('pembayaran', 'kelebihan')) {
            Schema::table('pembayaran', fn (Blueprint $table) => $table->dropColumn('kelebihan'));
        }
    }
};

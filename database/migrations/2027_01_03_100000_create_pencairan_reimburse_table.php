<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integrasi finance tahap 4: pencairan reimburse akhir bulan (uang keluar).
 * Satu baris = satu transfer / pembayaran ke satu teknisi untuk satu periode. Tidak pernah dihapus: koreksi = dibatalkan.
 * reimburse.pencairan_id baru (boleh kosong); data reimburse lama tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pencairan_reimburse')) {
            Schema::create('pencairan_reimburse', function (Blueprint $table) {
                $table->id();
                $table->char('periode', 7);                              // 2026-12
                $table->unsignedBigInteger('user_id');                   // teknisi (id Gudang)
                $table->unsignedInteger('jumlah_reimburse')->default(0);
                $table->decimal('total', 15, 0)->default(0);
                $table->unsignedBigInteger('rekening_sumber_id')->nullable(); // rekening_bank perusahaan
                // salinan rekening teknisi saat dicairkan (tidak ikut berubah bila profil diubah)
                $table->string('bank_tujuan', 60)->nullable();
                $table->text('rekening_tujuan')->nullable();             // terenkripsi
                $table->string('atas_nama_tujuan', 100)->nullable();
                $table->string('metode', 20);                            // transfer / tunai / sudah_dibayar (di luar sistem, sebelum fitur ada)
                $table->string('nomor_referensi', 64)->nullable();
                $table->dateTime('waktu_transfer')->nullable();
                $table->string('bukti_transfer')->nullable();
                $table->string('catatan', 255)->nullable();
                // salinan daftar reimburse yang dicairkan [{id, nominal_disetujui, ...}]: tetap ada walau pencairan dibatalkan
                $table->json('rincian')->nullable();
                $table->string('status', 12)->default('dicairkan');      // dicairkan / dibatalkan (draf dihitung langsung, tidak disimpan)
                $table->unsignedBigInteger('dicairkan_oleh')->nullable();
                $table->dateTime('dicairkan_at')->nullable();
                $table->unsignedBigInteger('dibatalkan_oleh')->nullable();
                $table->dateTime('dibatalkan_at')->nullable();
                $table->string('alasan_batal', 255)->nullable();
                $table->timestamps();
                $table->index(['periode', 'user_id']);
                $table->index('updated_at');
            });
        }
        if (! Schema::hasColumn('reimburse', 'pencairan_id')) {
            Schema::table('reimburse', function (Blueprint $table) {
                $table->unsignedBigInteger('pencairan_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('reimburse', 'pencairan_id')) {
            Schema::table('reimburse', function (Blueprint $table) {
                $table->dropIndex(['pencairan_id']);
                $table->dropColumn('pencairan_id');
            });
        }
        Schema::dropIfExists('pencairan_reimburse');
    }
};

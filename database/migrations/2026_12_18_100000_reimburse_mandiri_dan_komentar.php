<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reimburse BBM yang diajukan teknisi sendiri (tanpa laporan kerja), untuk kendaraan kantor maupun mandiri,
 * plus komentar (chat) admin <-> teknisi per pengajuan.
 *
 * Aman untuk data lama:
 * - reimburse.laporan_id hanya DILONGGARKAN menjadi boleh NULL (baris lama tetap terisi, alur dari laporan tidak berubah).
 * - kolom & tabel baru semuanya nullable / berdefault.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reimburse')) {
            // NOT NULL -> NULL (tipe & foreign key tetap). Pakai SQL langsung agar tidak butuh doctrine/dbal.
            DB::statement('ALTER TABLE reimburse MODIFY laporan_id BIGINT UNSIGNED NULL');

            Schema::table('reimburse', function (Blueprint $table) {
                if (! Schema::hasColumn('reimburse', 'tanggal_beli')) {
                    $table->date('tanggal_beli')->nullable()->after('jenis');
                }
            });
        }

        if (! Schema::hasTable('reimburse_komentar')) {
            Schema::create('reimburse_komentar', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('reimburse_id');
                $table->unsignedBigInteger('user_id');
                $table->text('isi');
                $table->timestamps();
                $table->foreign('reimburse_id')->references('id')->on('reimburse')->onDelete('cascade');
                $table->index(['reimburse_id', 'id']);
            });
        }

        if (! Schema::hasTable('reimburse_komentar_reads')) {
            Schema::create('reimburse_komentar_reads', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('reimburse_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('last_read_id')->default(0);
                $table->timestamps();
                $table->unique(['reimburse_id', 'user_id']);
                $table->foreign('reimburse_id')->references('id')->on('reimburse')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reimburse_komentar_reads');
        Schema::dropIfExists('reimburse_komentar');
        if (Schema::hasColumn('reimburse', 'tanggal_beli')) {
            Schema::table('reimburse', fn (Blueprint $t) => $t->dropColumn('tanggal_beli'));
        }
        // laporan_id sengaja tidak dikembalikan ke NOT NULL: pengajuan mandiri (laporan_id NULL) bisa sudah ada.
    }
};

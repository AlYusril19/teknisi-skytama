<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keterangan titik (OLT/PON/ODC/ODP) diperlebar dari varchar(255) ke TEXT agar muat catatan panjang berformat
 * (daftar bernomor, butir, tebal, miring, garis bawah). Hanya memperlebar: isi lama tetap utuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('nms_titik', 'keterangan') && DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE nms_titik MODIFY keterangan TEXT NULL');
        }
    }

    public function down(): void
    {
        // dibiarkan TEXT: memperkecil bisa memotong catatan yang sudah panjang
    }
};

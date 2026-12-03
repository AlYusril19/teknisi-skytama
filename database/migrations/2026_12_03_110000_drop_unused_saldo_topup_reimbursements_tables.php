<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel saldo, topup, dan reimbursements tidak pernah dipakai (tanpa model/kode, 0 baris).
     * Migrasi pembuatnya sudah dihapus, jadi catatannya di tabel migrations juga dibersihkan
     * agar migrate:rollback tidak mencari file yang sudah tidak ada.
     */
    public function up(): void
    {
        Schema::dropIfExists('saldo');
        Schema::dropIfExists('topup');
        Schema::dropIfExists('reimbursements');

        DB::table('migrations')->whereIn('migration', [
            '2025_01_29_232326_create_saldo_table',
            '2025_01_29_234318_create_topup_table',
            '2025_09_25_093636_create_reimbursements_table',
        ])->delete();
    }

    public function down(): void
    {
        // tidak dikembalikan: tabel ini memang tidak dipakai aplikasi
    }
};

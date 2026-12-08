<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bukti menyusul untuk pengajuan sakit: staf boleh mengajukan dulu (admin bisa langsung menyetujui),
 * surat dokter diunggah paling lambat bukti_tenggat. Aditif & nullable: pengajuan lama tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_izin', function (Blueprint $table) {
            if (! Schema::hasColumn('pengajuan_izin', 'bukti_tenggat')) {
                $table->date('bukti_tenggat')->nullable()->after('bukti'); // terisi = bukti menyusul
            }
            if (! Schema::hasColumn('pengajuan_izin', 'bukti_diunggah_at')) {
                $table->timestamp('bukti_diunggah_at')->nullable()->after('bukti_tenggat');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pengajuan_izin', function (Blueprint $table) {
            foreach (['bukti_diunggah_at', 'bukti_tenggat'] as $kolom) {
                if (Schema::hasColumn('pengajuan_izin', $kolom)) {
                    $table->dropColumn($kolom);
                }
            }
        });
    }
};

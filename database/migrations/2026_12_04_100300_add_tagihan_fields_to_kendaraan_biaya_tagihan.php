<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * - kendaraan: kepemilikan kantor/pribadi, menit tempuh per km, penyusutan per km (semua opsional)
     * - biaya: markup % khusus per mitra (null = ikut pengaturan global)
     * - tagihan: rincian perhitungan (JSON) untuk transparansi ke mitra
     */
    public function up(): void
    {
        Schema::table('kendaraan', function (Blueprint $table) {
            $table->string('kepemilikan', 20)->default('kantor')->after('jenis'); // kantor | pribadi
            $table->decimal('menit_per_km', 6, 2)->nullable()->after('harga_bbm');
            $table->decimal('penyusutan_per_km', 12, 2)->nullable()->after('menit_per_km');
        });

        Schema::table('biaya', function (Blueprint $table) {
            $table->decimal('markup_persen', 6, 2)->nullable()->after('jarak_tempuh');
        });

        Schema::table('tagihan', function (Blueprint $table) {
            $table->json('rincian')->nullable()->after('total_biaya');
        });
    }

    public function down(): void
    {
        Schema::table('kendaraan', function (Blueprint $table) {
            $table->dropColumn(['kepemilikan', 'menit_per_km', 'penyusutan_per_km']);
        });
        Schema::table('biaya', function (Blueprint $table) {
            $table->dropColumn('markup_persen');
        });
        Schema::table('tagihan', function (Blueprint $table) {
            $table->dropColumn('rincian');
        });
    }
};

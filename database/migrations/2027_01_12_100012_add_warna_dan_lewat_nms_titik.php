<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peta pelanggan, aditif:
 * - warna: warna line dari induk ke titik ini. NULL = warna bawaan menurut jenis induk.
 * - lewat_id: box ODC/ODP yang hanya dilewati kabel titik ini (bukan induknya). NULL = langsung dari induk.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nms_titik')) {
            return;
        }
        if (! Schema::hasColumn('nms_titik', 'warna')) {
            Schema::table('nms_titik', fn (Blueprint $t) => $t->string('warna', 7)->nullable()->after('induk_id'));
        }
        if (! Schema::hasColumn('nms_titik', 'lewat_id')) {
            Schema::table('nms_titik', fn (Blueprint $t) => $t->unsignedBigInteger('lewat_id')->nullable()->after('induk_id'));
        }
    }

    public function down(): void
    {
        foreach (['warna', 'lewat_id'] as $kolom) {
            if (Schema::hasColumn('nms_titik', $kolom)) {
                Schema::table('nms_titik', fn (Blueprint $t) => $t->dropColumn($kolom));
            }
        }
    }
};

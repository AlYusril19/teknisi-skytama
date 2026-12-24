<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Minimum KM transport khusus per mitra (null = ikut Pengaturan Tagihan, 0 = transport selalu ditagih). */
    public function up(): void
    {
        if (! Schema::hasColumn('biaya', 'transport_min_km')) {
            Schema::table('biaya', function (Blueprint $table) {
                $table->decimal('transport_min_km', 6, 2)->nullable()->after('jarak_tempuh');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('biaya', 'transport_min_km')) {
            Schema::table('biaya', function (Blueprint $table) {
                $table->dropColumn('transport_min_km');
            });
        }
    }
};

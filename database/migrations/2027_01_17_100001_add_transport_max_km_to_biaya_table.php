<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Maksimum KM transport khusus per mitra (null = ikut Pengaturan Tagihan, 0 = tanpa maksimum). */
    public function up(): void
    {
        if (! Schema::hasColumn('biaya', 'transport_max_km')) {
            Schema::table('biaya', function (Blueprint $table) {
                $table->decimal('transport_max_km', 6, 2)->nullable()->after('transport_min_km');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('biaya', 'transport_max_km')) {
            Schema::table('biaya', function (Blueprint $table) {
                $table->dropColumn('transport_max_km');
            });
        }
    }
};

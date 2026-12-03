<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('item_gaji', function (Blueprint $table) {
            $table->enum('metode', [
                    'tetap',
                    'per_jam',
                    'per_pekerjaan'
                ])->default('tetap');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('item_gaji', function (Blueprint $table) {
            $table->dropColumn('metode');
        });
    }
};

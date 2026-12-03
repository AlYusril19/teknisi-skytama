<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel users dipakai sebagai MIRROR user dari API gudang.
     * id = id user di gudang. Password tidak disimpan (login tetap diverifikasi oleh API gudang).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 30)->nullable()->after('email');
            $table->string('status', 30)->nullable()->after('role');
            $table->string('photo')->nullable()->after('status');
            $table->string('nohp', 30)->nullable()->after('photo');
            $table->string('id_telegram', 50)->nullable()->after('nohp');
            $table->timestamp('last_login_at')->nullable()->after('id_telegram');
            $table->timestamp('synced_at')->nullable()->after('last_login_at');
        });

        // password tidak dipakai untuk user mirror (tanpa doctrine/dbal, pakai SQL langsung)
        DB::statement('ALTER TABLE users MODIFY password VARCHAR(255) NULL');
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'status', 'photo', 'nohp', 'id_telegram', 'last_login_at', 'synced_at']);
        });
    }
};

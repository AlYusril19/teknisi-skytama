<?php

use App\Services\HakAkses;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Role & hak akses yang bisa diatur superadmin.
 * - peran      : daftar role, portal (admin/teknisi/mitra) & izin menu (json)
 * - peran_user : role yang ditetapkan untuk user tertentu (menimpa role dari gudang, hanya di web ini)
 * Diisi role bawaan yang sama dengan aturan lama, jadi akses semua user tetap seperti sebelumnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('peran')) {
            Schema::create('peran', function (Blueprint $table) {
                $table->id();
                $table->string('kode', 30)->unique();
                $table->string('nama', 60);
                $table->string('portal', 20)->default('admin'); // admin | teknisi | mitra
                $table->json('izin')->nullable();
                $table->boolean('sistem')->default(false); // role bawaan: tidak bisa dihapus
                $table->string('keterangan')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('peran_user')) {
            Schema::create('peran_user', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->string('peran_kode', 30);
                $table->unsignedBigInteger('diubah_oleh')->nullable();
                $table->timestamps();
            });
        }

        foreach (HakAkses::BAWAAN as $kode => $p) {
            if (! DB::table('peran')->where('kode', $kode)->exists()) {
                DB::table('peran')->insert([
                    'kode' => $kode,
                    'nama' => $p['nama'],
                    'portal' => $p['portal'],
                    'izin' => json_encode($p['izin']),
                    'sistem' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('peran_user');
        Schema::dropIfExists('peran');
    }
};

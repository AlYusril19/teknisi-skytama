<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Izin baru magang.user (kelola user magang: Magang <-> Admin magang) untuk role admin & magang_admin.
 * Hanya menambah izin ke daftar role yang ada; role berizin penuh (*) dilewati. Superadmin bisa mengubahnya di Peran & Izin.
 */
return new class extends Migration
{
    private const IZIN = 'magang.user';

    private const ROLE = ['admin', 'magang_admin'];

    public function up(): void
    {
        if (! Schema::hasTable('peran')) {
            return;
        }
        foreach (DB::table('peran')->whereIn('kode', self::ROLE)->get() as $p) {
            $izin = json_decode((string) $p->izin, true) ?: [];
            if (! in_array('*', $izin, true) && ! in_array(self::IZIN, $izin, true)) {
                DB::table('peran')->where('id', $p->id)->update(['izin' => json_encode(array_values(array_merge($izin, [self::IZIN]))), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('peran')) {
            return;
        }
        foreach (DB::table('peran')->get() as $p) {
            $izin = json_decode((string) $p->izin, true) ?: [];
            if (in_array(self::IZIN, $izin, true)) {
                DB::table('peran')->where('id', $p->id)->update(['izin' => json_encode(array_values(array_diff($izin, [self::IZIN]))), 'updated_at' => now()]);
            }
        }
    }
};

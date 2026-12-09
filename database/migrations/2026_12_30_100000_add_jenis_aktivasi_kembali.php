<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jenis work order baru: aktivasi kembali pelanggan yang pernah terminated / suspend (isolir).
 * Hanya menambah satu baris master; jenis yang sudah ada & urutannya tidak diubah.
 * Dilewati bila kode sudah ada (mis. sudah dibuat manual lewat menu Jenis Pekerjaan).
 */
return new class extends Migration
{
    private const KODE = 'aktivasi_kembali';

    public function up(): void
    {
        if (! Schema::hasTable('jenis_pekerjaan') || DB::table('jenis_pekerjaan')->where('kode', self::KODE)->exists()) {
            return;
        }

        $baris = [
            'kode' => self::KODE,
            'nama' => 'Aktivasi kembali (eks terminated / suspend)',
            'tingkat_kesulitan' => 2,
            'durasi_standar_menit' => 90,
            'bobot_kpi' => 1.00,
            'perlu_qc' => true,
            'perlu_pelanggan' => true,
            'aktif' => true,
            'urutan' => (int) DB::table('jenis_pekerjaan')->max('urutan') + 1,
            'keterangan' => 'Menyambungkan kembali pelanggan yang layanannya pernah diputus (terminated) atau diisolir (suspend): cek kabel/ODP, perangkat, dan koneksi sampai online.',
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('jenis_pekerjaan', 'garansi')) {
            $baris['garansi'] = false;
        }
        DB::table('jenis_pekerjaan')->insert($baris);
    }

    public function down(): void
    {
        $id = DB::table('jenis_pekerjaan')->where('kode', self::KODE)->value('id');
        // hanya dihapus bila belum dipakai work order mana pun
        if ($id && ! (Schema::hasTable('work_order') && DB::table('work_order')->where('jenis_pekerjaan_id', $id)->exists())) {
            DB::table('jenis_pekerjaan')->where('id', $id)->delete();
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Izin NMS dipisah dua sisi: router (nms.lihat / nms.kelola) dan pelanggan PPPoE
 * (nms.pelanggan.lihat / nms.pelanggan.kelola). Supaya role yang ada tidak kehilangan akses
 * (sebelumnya nms.lihat juga membuka halaman PPPoE & peta pelanggan, nms.kelola juga Kelola ODP),
 * izin baru ditambahkan ke role tersebut. Hanya menambah isi array izin; owner bisa mencabutnya di menu Role.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('peran')) {
            return;
        }
        foreach (DB::table('peran')->get(['id', 'izin']) as $r) {
            $izin = json_decode((string) $r->izin, true);
            if (! is_array($izin) || in_array('*', $izin, true)) {
                continue;
            }
            $tambah = [];
            if (in_array('nms.lihat', $izin, true) || in_array('nms.kelola', $izin, true)) {
                $tambah[] = 'nms.pelanggan.lihat';
            }
            if (in_array('nms.kelola', $izin, true)) {
                $tambah[] = 'nms.pelanggan.kelola';
            }
            $baru = array_values(array_unique(array_merge($izin, $tambah)));
            if ($baru !== $izin) {
                DB::table('peran')->where('id', $r->id)->update(['izin' => json_encode($baru)]);
            }
        }
    }

    public function down(): void
    {
        // izin tambahan dibiarkan (tidak berbahaya bila kode lama dipakai lagi: kunci tak dikenal diabaikan)
    }
};

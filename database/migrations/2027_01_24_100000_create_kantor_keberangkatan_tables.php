<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kantor keberangkatan (App\Services\KantorLaporan) & klaim kendaraan pribadi (App\Services\KlaimKendaraan), aditif:
 * - absen_area.kantor / kantor_id: area ini kantor pusat, cabang, bagian dari kantor lain, atau bukan kantor.
 * - biaya.lat / lng: titik mitra; biaya_jarak_kantor: jarak jalan dari tiap cabang (kantor pusat tetap biaya.jarak_tempuh).
 * - laporan_kantor: kantor tiap orang di satu laporan, disimpan supaya laporan lama tidak berubah saat staf pindah.
 * - reimburse.klaim / klaim_kunci: penanda klaim admin; kunci unik = satu kendaraan hanya diklaim sekali per laporan.
 * Bila baru ada satu area absen Skytama, area itu langsung ditandai kantor pusat.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('absen_area')) {
            if (! Schema::hasColumn('absen_area', 'kantor')) {
                Schema::table('absen_area', fn (Blueprint $t) => $t->string('kantor', 10)->nullable()); // pusat | cabang | bagian | bukan; null = bawaan
            }
            if (! Schema::hasColumn('absen_area', 'kantor_id')) {
                Schema::table('absen_area', fn (Blueprint $t) => $t->unsignedBigInteger('kantor_id')->nullable()); // induk bila kantor = bagian
            }
            $area = DB::table('absen_area')->where(fn ($q) => $q->whereNull('divisi')->orWhere('divisi', '!=', 'magang'))->get(['id', 'kantor']);
            if ($area->count() === 1 && $area[0]->kantor === null) {
                DB::table('absen_area')->where('id', $area[0]->id)->update(['kantor' => 'pusat']);
            }
        }

        foreach (['lat', 'lng'] as $kolom) {
            if (! Schema::hasColumn('biaya', $kolom)) {
                Schema::table('biaya', fn (Blueprint $t) => $t->decimal($kolom, 10, 7)->nullable());
            }
        }

        if (! Schema::hasTable('biaya_jarak_kantor')) {
            Schema::create('biaya_jarak_kantor', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('biaya_id');
                $t->unsignedBigInteger('area_id'); // absen_area (kantor cabang)
                $t->decimal('jarak_km', 8, 2); // sekali jalan
                $t->unsignedBigInteger('diubah_oleh')->nullable();
                $t->timestamps();
                $t->foreign('biaya_id')->references('id')->on('biaya')->onDelete('cascade');
                $t->unique(['biaya_id', 'area_id']);
            });
        }

        if (! Schema::hasTable('laporan_kantor')) {
            Schema::create('laporan_kantor', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('laporan_id');
                $t->string('user_id'); // sama seperti teknisi.teknisi_id (id user gudang)
                $t->unsignedBigInteger('area_id')->nullable(); // null = kantor pusat yang belum ditandai
                $t->string('nama', 100); // salinan nama kantor
                $t->boolean('pusat')->default(false);
                $t->string('sumber', 10); // absen | terakhir | pusat | admin
                $t->date('tanggal_absen')->nullable();
                $t->decimal('jarak_km', 8, 2)->nullable(); // jarak yang dipakai tagihan saat disetujui
                $t->boolean('jarak_cadangan')->default(false); // jarak cabang kosong: memakai jarak kantor pusat
                $t->json('koreksi')->nullable(); // sebelum, oleh, pada
                $t->timestamps();
                $t->foreign('laporan_id')->references('id')->on('laporan_kerja')->onDelete('cascade');
                $t->unique(['laporan_id', 'user_id']);
                $t->index('area_id');
            });
        }

        if (Schema::hasTable('reimburse')) {
            if (! Schema::hasColumn('reimburse', 'klaim')) {
                Schema::table('reimburse', fn (Blueprint $t) => $t->json('klaim')->nullable()); // hitungan: km, bbm_per_km, penyusutan_per_km, kantor
            }
            if (! Schema::hasColumn('reimburse', 'klaim_kunci')) {
                Schema::table('reimburse', fn (Blueprint $t) => $t->string('klaim_kunci', 60)->nullable()->unique()); // laporan:kendaraan
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('reimburse')) {
            foreach (['klaim', 'klaim_kunci'] as $kolom) {
                if (Schema::hasColumn('reimburse', $kolom)) {
                    Schema::table('reimburse', fn (Blueprint $t) => $t->dropColumn($kolom));
                }
            }
        }
        Schema::dropIfExists('laporan_kantor');
        Schema::dropIfExists('biaya_jarak_kantor');
        foreach (['biaya' => ['lat', 'lng'], 'absen_area' => ['kantor', 'kantor_id']] as $tabel => $daftar) {
            foreach ($daftar as $kolom) {
                if (Schema::hasTable($tabel) && Schema::hasColumn($tabel, $kolom)) {
                    Schema::table($tabel, fn (Blueprint $t) => $t->dropColumn($kolom));
                }
            }
        }
    }
};

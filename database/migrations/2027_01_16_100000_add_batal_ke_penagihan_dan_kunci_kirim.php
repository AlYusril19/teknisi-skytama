<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Kebutuhan web finance T1, T3, T9 (docs/KEBUTUHAN-WEB-FINANCE.md), aditif:
 * - penagihan: hapus menjadi batal (deleted_at + dibatalkan_*), supaya pembayaran batal di dalamnya tidak ikut
 *   terhapus oleh foreign key cascade; salinan nama pelanggan saat invoice dibuat;
 * - pembayaran.kunci_kirim: uuid per form, kiriman ulang tidak tercatat dua kali;
 * - penjualan.penjualan_id unik, HANYA bila tidak ada data ganda (kalau ada: dilewati & dicatat di log,
 *   terlihat juga di php artisan finance:cek; hapus gandanya lalu buat index secara manual).
 */
return new class extends Migration
{
    private const PENAGIHAN = ['deleted_at', 'dibatalkan_oleh', 'dibatalkan_at', 'alasan_batal', 'pelanggan_nama', 'pelanggan_mitra_id'];

    public function up(): void
    {
        Schema::table('penagihan', function (Blueprint $table) {
            $ada = fn (string $c) => Schema::hasColumn('penagihan', $c);
            if (! $ada('deleted_at')) {
                $table->softDeletes();
            }
            if (! $ada('dibatalkan_oleh')) {
                $table->unsignedBigInteger('dibatalkan_oleh')->nullable();
            }
            if (! $ada('dibatalkan_at')) {
                $table->dateTime('dibatalkan_at')->nullable();
            }
            if (! $ada('alasan_batal')) {
                $table->string('alasan_batal', 255)->nullable();
            }
            if (! $ada('pelanggan_nama')) {
                $table->string('pelanggan_nama', 150)->nullable();
            }
            if (! $ada('pelanggan_mitra_id')) {
                $table->unsignedBigInteger('pelanggan_mitra_id')->nullable();
            }
        });

        if (! Schema::hasColumn('pembayaran', 'kunci_kirim')) {
            Schema::table('pembayaran', function (Blueprint $table) {
                $table->uuid('kunci_kirim')->nullable()->unique();
            });
        }

        $ganda = DB::table('penjualan')->select('penjualan_id')->groupBy('penjualan_id')->havingRaw('COUNT(*) > 1')->pluck('penjualan_id');
        if ($ganda->isNotEmpty()) {
            Log::warning('Index unik penjualan.penjualan_id dilewati, ada data ganda: ' . $ganda->take(50)->implode(', '));
        } elseif (! $this->adaUnik()) {
            Schema::table('penjualan', fn (Blueprint $table) => $table->unique('penjualan_id'));
        }
    }

    public function down(): void
    {
        if ($this->adaUnik()) {
            Schema::table('penjualan', fn (Blueprint $table) => $table->dropUnique(['penjualan_id']));
        }
        if (Schema::hasColumn('pembayaran', 'kunci_kirim')) {
            Schema::table('pembayaran', function (Blueprint $table) {
                $table->dropUnique(['kunci_kirim']);
                $table->dropColumn('kunci_kirim');
            });
        }
        foreach (self::PENAGIHAN as $c) {
            if (Schema::hasColumn('penagihan', $c)) {
                Schema::table('penagihan', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }

    private function adaUnik(): bool
    {
        return DB::select("SHOW INDEX FROM penjualan WHERE Key_name = 'penjualan_penjualan_id_unique'") !== [];
    }
};

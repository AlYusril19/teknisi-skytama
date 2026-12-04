<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FSM Tahap 1: Work Order sederhana + tiket pelanggan. Aditif, tabel lama tidak diubah
 * (tautan ke laporan kerja disimpan di work_order.laporan_kerja_id).
 *
 * Cakupan WO: satu/lebih pelanggan (work_order_pelanggan), satu desa (gangguan massal), atau tanpa pelanggan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('work_order')) {
            Schema::create('work_order', function (Blueprint $table) {
                $table->id();
                $table->string('nomor', 20)->unique();
                $table->unsignedBigInteger('jenis_pekerjaan_id');
                $table->string('prioritas', 10)->default('normal'); // rendah | normal | tinggi | darurat
                $table->string('cakupan', 12)->default('pelanggan'); // pelanggan | desa | tanpa
                $table->string('desa', 150)->nullable()->index();
                $table->unsignedInteger('jumlah_pelanggan_desa')->nullable(); // perkiraan dari Billing saat dibuat
                $table->string('alamat', 255)->nullable();
                $table->text('deskripsi');
                $table->dateTime('jadwal')->nullable();
                $table->string('status', 20)->default('baru')->index();
                $table->timestamp('mulai_at')->nullable();
                $table->timestamp('selesai_at')->nullable();
                $table->text('catatan_teknisi')->nullable();
                $table->string('alasan_batal', 255)->nullable();
                $table->unsignedBigInteger('dibuat_oleh')->nullable();
                $table->unsignedBigInteger('laporan_kerja_id')->nullable()->index();
                $table->timestamps();

                $table->index(['status', 'jadwal']);
            });
        }

        if (! Schema::hasTable('work_order_pelanggan')) {
            Schema::create('work_order_pelanggan', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('work_order_id')->index();
                $table->unsignedBigInteger('billing_customer_id')->nullable()->index();
                $table->json('snapshot'); // data pelanggan saat WO dibuat
                $table->boolean('manual')->default(false); // diisi manual, belum terverifikasi Billing
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('work_order_teknisi')) {
            Schema::create('work_order_teknisi', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('work_order_id');
                $table->unsignedBigInteger('user_id')->index();
                $table->boolean('utama')->default(false);
                $table->unsignedBigInteger('ditugaskan_oleh')->nullable(); // null / sama dengan user_id = diambil sendiri
                $table->timestamps();

                $table->unique(['work_order_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('work_order_log')) {
            Schema::create('work_order_log', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('work_order_id')->index();
                $table->string('aksi', 30);
                $table->string('dari_status', 20)->nullable();
                $table->string('ke_status', 20)->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('user_nama', 100)->nullable();
                $table->text('catatan')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('tiket')) {
            Schema::create('tiket', function (Blueprint $table) {
                $table->id();
                $table->string('nomor', 20)->unique();
                $table->unsignedBigInteger('billing_customer_id')->nullable()->index();
                $table->json('pelanggan')->nullable(); // snapshot saat tiket dibuat
                $table->boolean('pelanggan_manual')->default(false);
                $table->string('desa', 150)->nullable()->index();
                $table->string('kanal', 20)->default('telepon'); // telepon | whatsapp | datang | lainnya
                $table->string('kategori', 30);
                $table->text('keluhan');
                $table->string('status', 20)->default('terbuka')->index(); // terbuka | diproses | selesai | ditutup
                $table->unsignedBigInteger('work_order_id')->nullable()->index();
                $table->text('catatan_tutup')->nullable();
                $table->unsignedBigInteger('dibuat_oleh')->nullable();
                $table->string('dibuat_nama', 100)->nullable();
                $table->unsignedBigInteger('ditutup_oleh')->nullable();
                $table->timestamp('ditutup_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tiket');
        Schema::dropIfExists('work_order_log');
        Schema::dropIfExists('work_order_teknisi');
        Schema::dropIfExists('work_order_pelanggan');
        Schema::dropIfExists('work_order');
    }
};

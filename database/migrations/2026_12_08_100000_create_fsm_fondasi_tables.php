<?php

use App\Services\HakAkses;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FSM Fase 0 (fondasi), aditif: tidak mengubah tabel lama.
 * - audit_log        : catatan aktivitas penting (append-only, tanpa menu hapus)
 * - jenis_pekerjaan  : master jenis work order + tingkat kesulitan & durasi standar (untuk KPI)
 * - peran            : menambah role bawaan baru (Owner, GM, Kepala Teknisi, Petugas QC) jika belum ada
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('audit_log')) {
            Schema::create('audit_log', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('user_nama', 100)->nullable();
                $table->string('aksi', 60);
                $table->string('model', 60)->nullable();
                $table->unsignedBigInteger('model_id')->nullable();
                $table->string('ringkasan', 255)->nullable();
                $table->json('sebelum')->nullable();
                $table->json('sesudah')->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['model', 'model_id']);
                $table->index('created_at');
                $table->index('user_id');
            });
        }

        if (! Schema::hasTable('jenis_pekerjaan')) {
            Schema::create('jenis_pekerjaan', function (Blueprint $table) {
                $table->id();
                $table->string('kode', 30)->unique();
                $table->string('nama', 100);
                $table->unsignedTinyInteger('tingkat_kesulitan')->default(2); // 1 (mudah) .. 5 (sangat sulit)
                $table->unsignedInteger('durasi_standar_menit')->default(60);
                $table->decimal('bobot_kpi', 5, 2)->default(1);
                $table->boolean('perlu_qc')->default(true);
                $table->boolean('perlu_pelanggan')->default(true); // wajib pilih pelanggan Billing
                $table->boolean('aktif')->default(true);
                $table->unsignedSmallInteger('urutan')->default(0);
                $table->string('keterangan')->nullable();
                $table->timestamps();
            });

            $bawaan = [
                ['instalasi', 'Instalasi baru', 3, 180, 1.5, true, true],
                ['perbaikan', 'Perbaikan gangguan', 2, 90, 1.0, true, true],
                ['migrasi', 'Migrasi pelanggan', 3, 180, 1.5, true, true],
                ['pemutusan', 'Pemutusan layanan', 1, 45, 0.5, false, true],
                ['ganti_perangkat', 'Penggantian perangkat', 2, 60, 1.0, true, true],
                ['pemeliharaan', 'Pemeliharaan jaringan', 3, 180, 1.5, true, false],
                ['relokasi_kabel', 'Relokasi kabel', 3, 150, 1.25, true, false],
                ['cek_kualitas', 'Pemeriksaan kualitas jaringan', 2, 60, 0.75, false, false],
                ['khusus', 'Pekerjaan khusus', 3, 120, 1.0, true, false],
            ];
            foreach ($bawaan as $i => [$kode, $nama, $sulit, $durasi, $bobot, $qc, $pelanggan]) {
                DB::table('jenis_pekerjaan')->insert([
                    'kode' => $kode, 'nama' => $nama, 'tingkat_kesulitan' => $sulit,
                    'durasi_standar_menit' => $durasi, 'bobot_kpi' => $bobot, 'perlu_qc' => $qc,
                    'perlu_pelanggan' => $pelanggan, 'aktif' => true, 'urutan' => $i + 1,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        // role bawaan yang belum ada (role & izin yang sudah ada tidak diubah)
        if (Schema::hasTable('peran')) {
            foreach (HakAkses::BAWAAN as $kode => $p) {
                if (! DB::table('peran')->where('kode', $kode)->exists()) {
                    DB::table('peran')->insert([
                        'kode' => $kode, 'nama' => $p['nama'], 'portal' => $p['portal'],
                        'izin' => json_encode($p['izin']), 'sistem' => true,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jenis_pekerjaan');
        Schema::dropIfExists('audit_log');
    }
};

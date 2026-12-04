<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Skema KPI: tanggung jawab (komponen + bobot) dan aturan nilai yang dibebankan ke role / pengguna tertentu.
 * Aditif: tabel baru + kolom nullable kpi_skema_id di kpi_nilai. Dua skema awal = aturan KPI sebelumnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kpi_skema')) {
            Schema::create('kpi_skema', function (Blueprint $table) {
                $table->id();
                $table->string('kode', 40)->unique();
                $table->string('nama', 100);
                $table->string('keterangan', 500)->nullable();
                $table->boolean('aktif')->default(true);
                $table->json('komponen'); // {kode_komponen: bobot}, jumlah 100
                $table->json('nilai')->nullable(); // pengganti pengaturan KPI global (target, pengurangan, bonus, rupiah)
                $table->json('peran')->nullable(); // kode role yang dibebani skema ini
                $table->timestamps();
            });
            $now = now();
            DB::table('kpi_skema')->insert([
                ['kode' => 'teknisi', 'nama' => 'Teknisi lapangan', 'keterangan' => 'Mengambil & menyelesaikan work order',
                    'aktif' => true, 'komponen' => json_encode(['kecepatan' => 25, 'penyelesaian' => 35, 'jadwal' => 15, 'kualitas' => 25]),
                    'nilai' => json_encode([]), 'peran' => json_encode(['staff', 'magang']), 'created_at' => $now, 'updated_at' => $now],
                ['kode' => 'operator', 'nama' => 'Operator', 'keterangan' => 'Menindak gangguan jaringan & tiket di jam kantor',
                    'aktif' => true, 'komponen' => json_encode(['respon' => 50, 'volume' => 20, 'kualitas_op' => 30]),
                    'nilai' => json_encode([]), 'peran' => json_encode(['operator']), 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        if (! Schema::hasTable('kpi_skema_user')) {
            Schema::create('kpi_skema_user', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->foreignId('kpi_skema_id')->nullable()->constrained('kpi_skema')->nullOnDelete(); // null = tidak dinilai
                $table->string('alasan', 500);
                $table->unsignedBigInteger('diubah_oleh')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('kpi_nilai', function (Blueprint $table) {
            if (! Schema::hasColumn('kpi_nilai', 'kpi_skema_id')) {
                $table->unsignedBigInteger('kpi_skema_id')->nullable()->after('kelompok');
            }
        });
    }

    public function down(): void
    {
        Schema::table('kpi_nilai', function (Blueprint $table) {
            if (Schema::hasColumn('kpi_nilai', 'kpi_skema_id')) {
                $table->dropColumn('kpi_skema_id');
            }
        });
        Schema::dropIfExists('kpi_skema_user');
        Schema::dropIfExists('kpi_skema');
    }
};

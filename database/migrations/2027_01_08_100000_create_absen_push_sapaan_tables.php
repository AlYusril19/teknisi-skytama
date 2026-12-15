<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi tahap A4 (docs/RANCANGAN-ABSENSI.md), aditif:
 * - push_langganan: langganan notifikasi push web per perangkat.
 * - absen_kirim: penanda pesan runner per orang per tanggal shift (ingat / tegur / tidak hadir / lupa pulang), agar sekali saja.
 * - absen_sapaan: bank template sapaan web (diisi contoh awal, bisa diubah admin).
 */
return new class extends Migration
{
    private const SAPAAN = [
        'pagi' => [
            'Selamat pagi, {nama}! Shift {shift} sebentar lagi dimulai. Semangat hari ini!',
            'Halo {nama}, sudah siap? Shift Anda mulai pukul {jam}. Hati-hati di jalan.',
            'Hai {nama}! Hari baru, semangat baru. Jangan lupa absen masuk sebelum {jam}.',
        ],
        'tepat' => [
            'Terima kasih sudah tepat waktu, {nama}. Selamat bekerja!',
            'Absen masuk tercatat pukul {jam}. Tepat waktu, mantap {nama}!',
        ],
        'awal' => [
            'Wah, datang lebih awal! Terima kasih atas kesigapannya, {nama}.',
            '{nama} sudah hadir pukul {jam}, lebih awal dari jadwal. Luar biasa!',
        ],
        'sakit' => [
            'Semoga lekas sembuh, {nama}. Istirahat yang cukup sampai {sampai}.',
            'Get well soon, {nama}! Jaga kesehatan, kami tunggu kembali.',
        ],
        'izin' => [
            'Izin Anda sudah disetujui sampai {sampai}, {nama}. Semoga urusannya lancar.',
            'Selamat beristirahat, {nama}. Sampai jumpa setelah {sampai}.',
        ],
        'kembali' => [
            'Selamat datang kembali, {nama}! Senang Anda sudah bisa bekerja lagi.',
            'Welcome back, {nama}! Semoga sehat selalu dan semangat bekerja.',
        ],
        'izin_telat' => [
            'Izin telat Anda untuk {tanggal} sudah disetujui. Hati-hati di jalan, {nama}.',
            'Tidak apa-apa, {nama}. Izin telat sudah disetujui, tetap utamakan keselamatan.',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('push_langganan')) {
            Schema::create('push_langganan', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->index();
                $t->text('endpoint');
                $t->char('endpoint_hash', 64)->unique();
                $t->string('p256dh', 255);
                $t->string('auth', 255);
                $t->string('perangkat', 255)->nullable();
                $t->dateTime('terakhir_dipakai')->nullable();
                $t->unsignedInteger('gagal')->default(0);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('absen_kirim')) {
            Schema::create('absen_kirim', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->date('tanggal');
                $t->string('jenis', 15); // ingat | tegur | tidak_hadir | lupa_pulang
                $t->timestamp('created_at')->nullable();
                $t->unique(['user_id', 'tanggal', 'jenis']);
            });
        }

        if (! Schema::hasTable('absen_sapaan')) {
            Schema::create('absen_sapaan', function (Blueprint $t) {
                $t->id();
                $t->string('jenis', 15)->index();
                $t->string('teks', 300);
                $t->boolean('aktif')->default(true);
                $t->unsignedBigInteger('diubah_oleh')->nullable();
                $t->timestamps();
            });
            $baris = [];
            foreach (self::SAPAAN as $jenis => $daftar) {
                foreach ($daftar as $teks) {
                    $baris[] = ['jenis' => $jenis, 'teks' => $teks, 'aktif' => true, 'created_at' => now(), 'updated_at' => now()];
                }
            }
            DB::table('absen_sapaan')->insert($baris);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('absen_sapaan');
        Schema::dropIfExists('absen_kirim');
        Schema::dropIfExists('push_langganan');
    }
};

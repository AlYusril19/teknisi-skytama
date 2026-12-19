<?php

namespace Tests\Feature;

use App\Services\KondisiServer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Status Server: keterangan apa yang kurang di server (paket, ekstensi PHP, disk, cron, migrasi, API). */
class StatusServerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
    }

    private function cari(array $hasil, string $nama): array
    {
        foreach ($hasil as $baris) {
            foreach ($baris as $b) {
                if ($b['nama'] === $nama) {
                    return $b;
                }
            }
        }
        $this->fail("Pemeriksaan {$nama} tidak ada");
    }

    public function test_halaman_hanya_untuk_pemegang_izin(): void
    {
        $this->masuk(1, 'superadmin', 'Super')->get(route('status-server.index'))->assertOk()
            ->assertSee('Status Server')->assertSee('Ekstensi PHP wajib')->assertSee('Sisa disk')->assertSee('Paket composer')
            ->assertSee('Cron (schedule:run)')->assertSee('API Gudang');
        $this->masuk(2, 'admin', 'Admin')->get(route('status-server.index'))->assertRedirect();
        $this->masuk(3, 'staff')->get(route('status-server.index'))->assertRedirect();
    }

    public function test_panduan_scheduler_dan_skrip_pemasang(): void
    {
        config(['cache.default' => 'file']);
        Cache::forget(KondisiServer::KUNCI_DETAK);
        $this->masuk(1, 'superadmin', 'Super')->get(route('status-server.index'))->assertOk()
            ->assertSee('data-panduan-cron', false)->assertSee('Scheduler belum berjalan')
            ->assertSee('modalPanduanServer', false)->assertSee('Letak direktori')->assertSee(public_path())
            ->assertSee('artisan schedule:run');

        // sudah berjalan normal: arahan di halaman hilang, panduan tetap ada di popup
        Cache::forever(KondisiServer::KUNCI_DETAK, time() - 60);
        $this->masuk(1, 'superadmin', 'Super')->get(route('status-server.index'))->assertOk()
            ->assertDontSee('data-panduan-cron', false)->assertSee('Scheduler berjalan normal')
            ->assertSee('modalPanduanServer', false);
        Cache::forget(KondisiServer::KUNCI_DETAK);

        $skrip = $this->masuk(1, 'superadmin', 'Super')->get(route('status-server.skrip-cron'))->assertOk();
        $this->assertStringContainsString('attachment; filename="pasang-scheduler.sh"', $skrip->headers->get('Content-Disposition'));
        $isi = $skrip->getContent();
        $this->assertStringStartsWith('#!/usr/bin/env bash', $isi);
        $this->assertStringContainsString("FOLDER='" . base_path() . "'", $isi);
        $this->assertStringContainsString('crontab -u "$USER_WEB"', $isi);
        $this->assertStringContainsString("awk -v f=\"\$PENANDA\"", $isi, 'hanya baris web ini yang diganti, baris web lain tidak dihapus');
        $this->assertStringNotContainsString("grep -v 'schedule:run'", $isi, 'dulu menghapus scheduler web lain di user yang sama');
        $this->assertStringContainsString('schedule:clear-cache', $isi, 'kunci tugas dibersihkan saat reboot');
        $this->assertStringContainsString('systemctl enable --now cron', $isi);

        $this->masuk(2, 'admin', 'Admin')->get(route('status-server.skrip-cron'))->assertRedirect();
    }

    public function test_migrasi_yang_belum_dijalankan_terdeteksi(): void
    {
        $this->assertSame(KondisiServer::OK, $this->cari(KondisiServer::periksa(), 'Migrasi database')['status']);

        DB::table('migrations')->where('migration', '2026_12_22_100000_add_pengingat_to_work_order_table')->delete();
        $m = $this->cari(KondisiServer::periksa(), 'Migrasi database');
        $this->assertSame(KondisiServer::MASALAH, $m['status']);
        $this->assertStringContainsString('2026_12_22_100000_add_pengingat_to_work_order_table', $m['nilai']);
        $this->assertStringContainsString('php artisan migrate --force', $m['saran']);
    }

    public function test_cron_terdeteksi_dari_detak_scheduler(): void
    {
        config(['cache.default' => 'file']);
        Cache::forget(KondisiServer::KUNCI_DETAK);
        $this->assertSame(KondisiServer::PERINGATAN, $this->cari(KondisiServer::periksa(), 'Cron (schedule:run)')['status']);

        Cache::forever(KondisiServer::KUNCI_DETAK, time() - 60);
        $this->assertSame(KondisiServer::OK, $this->cari(KondisiServer::periksa(), 'Cron (schedule:run)')['status']);

        Cache::forever(KondisiServer::KUNCI_DETAK, time() - 3600);
        $this->assertSame(KondisiServer::MASALAH, $this->cari(KondisiServer::periksa(), 'Cron (schedule:run)')['status']);
        Cache::forget(KondisiServer::KUNCI_DETAK);

        // scheduler memang menulis detak tiap menit
        $nama = collect(app(Schedule::class)->events())->map(fn ($e) => $e->description)->all();
        $this->assertContains('detak-scheduler', $nama);
    }

    public function test_gudang_token_ditolak_bukan_masalah_server(): void
    {
        $this->assertSame(KondisiServer::OK, $this->cari(KondisiServer::periksa(), 'API Gudang')['status']);
        $this->palsukanApi(['/api/user' => \Illuminate\Support\Facades\Http::response(['message' => 'Unauthenticated.'], 401)]);
        $g = $this->cari(KondisiServer::periksa(), 'API Gudang');
        $this->assertSame(KondisiServer::INFO, $g['status']);
        $this->assertStringContainsString('login ulang', $g['saran']);
    }

    /** Status paket composer untuk vendor tiruan (composer.lock + vendor/composer/installed.json). */
    private function paketDengan(array $installed): array
    {
        $dir = sys_get_temp_dir() . '/uji_paket_' . uniqid();
        mkdir($dir . '/vendor/composer', 0777, true);
        file_put_contents($dir . '/composer.lock', json_encode([
            'packages' => [['name' => 'laravel/framework', 'version' => 'v10.0.0']],
            'packages-dev' => [['name' => 'fakerphp/faker', 'version' => 'v1.0.0']],
        ]));
        file_put_contents($dir . '/vendor/composer/installed.json', json_encode($installed));
        $asli = $this->app->basePath();
        $this->app->setBasePath($dir);
        try {
            $m = new \ReflectionMethod(KondisiServer::class, 'paketComposer');
            $m->setAccessible(true);

            return $m->invoke(null);
        } finally {
            $this->app->setBasePath($asli);
            @unlink($dir . '/vendor/composer/installed.json');
            @unlink($dir . '/composer.lock');
        }
    }

    public function test_paket_dev_tidak_wajib_bila_dipasang_no_dev(): void
    {
        $framework = ['name' => 'laravel/framework', 'version' => 'v10.0.0'];
        // composer install --no-dev: "dev": false → paket dev tidak dianggap kurang, apa pun APP_ENV-nya
        $this->assertSame('ok', $this->paketDengan(['packages' => [$framework], 'dev' => false])['status']);
        // vendor dipasang dengan paket dev tapi ada yang hilang → tetap dilaporkan
        $kurang = $this->paketDengan(['packages' => [$framework], 'dev' => true]);
        $this->assertNotSame('ok', $kurang['status']);
        $this->assertStringContainsString('fakerphp/faker', $kurang['nilai']);
    }

    public function test_batas_upload_dibaca_dengan_benar(): void
    {
        $this->assertSame(40 * 1024 * 1024, KondisiServer::byte('40M'));
        $this->assertSame(2 * 1024 ** 3, KondisiServer::byte('2G'));
        $this->assertSame(PHP_INT_MAX, KondisiServer::byte('-1'));
        $this->assertSame('1,5 GB', KondisiServer::ukuran(1.5 * 1024 ** 3));
    }
}

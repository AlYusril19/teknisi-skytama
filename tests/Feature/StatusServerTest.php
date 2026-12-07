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

    public function test_batas_upload_dibaca_dengan_benar(): void
    {
        $this->assertSame(40 * 1024 * 1024, KondisiServer::byte('40M'));
        $this->assertSame(2 * 1024 ** 3, KondisiServer::byte('2G'));
        $this->assertSame(PHP_INT_MAX, KondisiServer::byte('-1'));
        $this->assertSame('1,5 GB', KondisiServer::ukuran(1.5 * 1024 ** 3));
    }
}

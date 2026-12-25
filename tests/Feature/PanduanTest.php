<?php

namespace Tests\Feature;

use App\Services\Panduan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Halaman Panduan (/panduan): tampil per role, topik & tautan disaring sesuai izin, tombol bantuan "?". */
class PanduanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi(['/api/get-customer' => Http::response([])]);
    }

    /** Bagian isi panduan saja (tanpa sidebar/navbar). */
    private function isi(string $html): string
    {
        $a = strpos($html, 'class="pd-topik"');
        $b = strpos($html, 'Masih bingung?', $a);
        $this->assertNotFalse($a, 'daftar topik harus tampil');

        return substr($html, $a, $b - $a);
    }

    /** Id topik yang tampil. */
    private function topik(string $html): array
    {
        preg_match_all('/data-topik="([a-z0-9-]+)"/', $html, $m);

        return $m[1];
    }

    private function buka(int $id, string $role): string
    {
        return $this->masuk($id, $role)->get('/panduan')->assertOk()->assertSee('id="panduan-cari"', false)->getContent();
    }

    public function test_belum_login_diarahkan_ke_login(): void
    {
        $this->get('/panduan')->assertRedirect('/login');
    }

    public function test_teknisi_hanya_melihat_topik_teknisi(): void
    {
        $topik = $this->topik($this->buka(20, 'staff'));
        foreach (['mulai', 'laporan-kerja', 'gabung-laporan', 'tugas', 'reimburse', 'absensi', 'jadwal-kpi', 'pesan-komentar', 'profil-rekening'] as $ada) {
            $this->assertContains($ada, $topik, "teknisi harus melihat {$ada}");
        }
        foreach (['approval-laporan', 'penagihan', 'pencairan-reimburse', 'booking-mitra', 'tagihan-mitra', 'status-server', 'integrasi-finance'] as $tidak) {
            $this->assertNotContains($tidak, $topik, "teknisi tidak boleh melihat {$tidak}");
        }
    }

    public function test_magang_melihat_catatan_khusus_magang(): void
    {
        $html = $this->buka(21, 'magang');
        $this->assertContains('laporan-kerja', $this->topik($html));
        $this->assertStringContainsString('admin magang', $this->isi($html));
        $this->assertStringNotContainsString('admin magang', $this->isi($this->buka(20, 'staff')));
    }

    public function test_mitra_hanya_melihat_topik_mitra(): void
    {
        $html = $this->buka(30, 'mitra');
        $topik = $this->topik($html);
        foreach (['mulai', 'monitoring-mitra', 'booking-mitra', 'tagihan-mitra', 'aduan-mitra', 'profil-rekening'] as $ada) {
            $this->assertContains($ada, $topik);
        }
        foreach (['laporan-kerja', 'tugas', 'reimburse', 'absensi', 'pesan-komentar', 'approval-laporan', 'penagihan'] as $tidak) {
            $this->assertNotContains($tidak, $topik);
        }
        $isi = $this->isi($html);
        $this->assertStringContainsString(route('booking-mitra.index'), $isi);
        $this->assertStringNotContainsString(route('laporan-admin.index'), $isi);
    }

    public function test_admin_melihat_topik_sesuai_izin_bawaan(): void
    {
        // admin bawaan: laporan.*, tagihan.ubah, dashboard, penagihan, pembayaran, biaya, reimburse, kendaraan, hari_libur, shift
        $html = $this->buka(2, 'admin');
        $topik = $this->topik($html);
        foreach (['beranda-kerja', 'approval-laporan', 'penagihan', 'pembayaran-admin', 'pencairan-reimburse', 'jadwal-admin', 'absensi'] as $ada) {
            $this->assertContains($ada, $topik);
        }
        foreach (['work-order-admin', 'tiket-gangguan', 'kpi-admin', 'status-server', 'integrasi-finance', 'role-akses', 'laporan-kerja', 'booking-mitra'] as $tidak) {
            $this->assertNotContains($tidak, $topik);
        }
        $isi = $this->isi($html);
        $this->assertStringContainsString(route('laporan-admin.create'), $isi);
        $this->assertStringContainsString(route('penagihan-admin.index'), $isi);
        $this->assertStringNotContainsString(route('work-order.index'), $isi);
    }

    public function test_kepala_teknisi_tanpa_tautan_keuangan(): void
    {
        // kepala_teknisi bawaan: laporan.lihat, laporan.approve, work_order, tiket, pelanggan.lihat, jenis_pekerjaan, kendaraan, shift
        $html = $this->buka(4, 'kepala_teknisi');
        $topik = $this->topik($html);
        foreach (['approval-laporan', 'work-order-admin', 'tiket-gangguan', 'jadwal-admin'] as $ada) {
            $this->assertContains($ada, $topik);
        }
        foreach (['penagihan', 'pembayaran-admin', 'pencairan-reimburse', 'integrasi-finance'] as $tidak) {
            $this->assertNotContains($tidak, $topik);
        }
        $isi = $this->isi($html);
        $this->assertStringContainsString(route('work-order.index'), $isi);
        // izin shift ada, hari_libur tidak: tautan Hari Libur disembunyikan
        $this->assertStringContainsString(route('jadwal-kerja.index'), $isi);
        $this->assertStringNotContainsString(route('hari-libur.index'), $isi);
        $this->assertStringNotContainsString(route('penagihan-admin.index'), $isi);
    }

    public function test_superadmin_melihat_semua_topik_admin(): void
    {
        $topik = $this->topik($this->buka(1, 'superadmin'));
        foreach (['approval-laporan', 'work-order-admin', 'penagihan', 'pencairan-reimburse', 'kpi-admin', 'status-server', 'integrasi-finance', 'role-akses'] as $ada) {
            $this->assertContains($ada, $topik);
        }
        foreach (['laporan-kerja', 'booking-mitra'] as $tidak) {
            $this->assertNotContains($tidak, $topik);
        }
    }

    public function test_faq_disaring_per_role(): void
    {
        $this->assertStringContainsString('Laporan saya ditolak', $this->buka(20, 'staff'));
        $mitra = $this->buka(30, 'mitra');
        $this->assertStringNotContainsString('Laporan saya ditolak', $mitra);
        $this->assertStringContainsString('membayar tagihan sebagian', $mitra);
    }

    public function test_kata_cari_dari_alamat_terisi(): void
    {
        $this->masuk(20, 'staff')->get('/panduan?q=' . urlencode('nota "bensin"'))->assertOk()
            ->assertSee('value="nota &quot;bensin&quot;"', false);
    }

    public function test_semua_route_di_config_ada_dan_isian_lengkap(): void
    {
        foreach (Panduan::semuaRute() as $rute) {
            $this->assertTrue(Route::has($rute), "route {$rute} di config/panduan.php tidak ada");
        }
        $nama = array_keys(Route::getRoutes()->getRoutesByName());
        $kelompok = array_keys(config('panduan.kelompok'));
        foreach (config('panduan.topik') as $id => $t) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $id);
            foreach (['judul', 'ikon', 'kelompok', 'ringkas', 'untuk', 'langkah'] as $kunci) {
                $this->assertNotEmpty($t[$kunci] ?? null, "topik {$id} tanpa {$kunci}");
            }
            $this->assertContains($t['kelompok'], $kelompok, "kelompok topik {$id}");
            $this->assertNotEmpty($t['untuk']['portal'] ?? null, "topik {$id} tanpa portal");
            foreach ($t['bantuan'] ?? [] as $pola) {
                $this->assertNotEmpty(array_filter($nama, fn ($n) => Str::is($pola, $n)), "pola bantuan {$pola} ({$id}) tidak cocok dengan route mana pun");
            }
        }
    }

    public function test_menu_panduan_ada_di_sidebar_ketiga_portal(): void
    {
        foreach ([[1, 'superadmin', '/beranda-kerja'], [20, 'staff', '/teknisi'], [30, 'mitra', '/mitra']] as [$id, $role, $url]) {
            $html = $this->masuk($id, $role)->get($url)->assertOk()->getContent();
            $a = strpos($html, '<aside id="layout-menu"');
            $menu = substr($html, $a, strpos($html, '</aside>', $a) - $a);
            $this->assertStringContainsString('href="' . route('panduan.index') . '"', $menu, "menu Panduan di sidebar {$role}");
            $this->assertStringContainsString('id="panduan-bantuan"', $html, "tombol bantuan di navbar {$role}");
        }
    }

    public function test_tombol_bantuan_membuka_topik_halaman(): void
    {
        $this->masuk(20, 'staff')->get('/reimburse-saya')->assertOk()
            ->assertSee('href="' . route('panduan.index') . '#reimburse"', false);
        $this->masuk(30, 'mitra')->get('/aduan-mitra')->assertOk()
            ->assertSee('href="' . route('panduan.index') . '#aduan-mitra"', false);
        // halaman tanpa topik khusus: ke halaman Panduan biasa
        $html = $this->masuk(1, 'superadmin')->get('/panduan')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#id="panduan-bantuan"\s+href="' . preg_quote(route('panduan.index'), '#') . '"#', $html);
    }

    public function test_topik_bantuan_tidak_bocor_ke_role_lain(): void
    {
        // route penagihan untuk role tanpa izin penagihan tidak boleh memberi topik
        $this->masuk(4, 'kepala_teknisi');
        session(['user_role' => 'kepala_teknisi']);
        $this->assertNull(collect(Panduan::topik())->get('penagihan'));
        $this->assertTrue(Panduan::boleh(['portal' => ['admin'], 'izin' => ['work_order']], 'kepala_teknisi'));
        $this->assertFalse(Panduan::boleh(['portal' => ['admin'], 'superadmin' => true], 'owner'));
        $this->assertFalse(Panduan::boleh(['portal' => ['teknisi']], 'mitra'));
        $this->assertFalse(Panduan::boleh(['portal' => ['teknisi'], 'peran' => ['magang']], 'staff'));
    }
}

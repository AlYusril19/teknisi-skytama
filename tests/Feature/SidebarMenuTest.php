<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sidebar (Des 2026): grup per fungsi, menu & judul grup hanya tampil sesuai izin, badge tetap. */
class SidebarMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi(['/api/get-customer' => Http::response([])]);
    }

    /** Judul grup sidebar yang tampil, berurutan. */
    private function grup(string $html): array
    {
        preg_match_all('#<li class="menu-header[^"]*"><span class="menu-header-text">(?:<i[^>]*></i>)?([^<]+)</span>#', $html, $m);

        return array_map(fn ($t) => html_entity_decode(trim($t)), $m[1]);
    }

    private function sidebar(string $html): string
    {
        $a = strpos($html, '<aside id="layout-menu"');
        $b = strpos($html, '</aside>', $a);

        return substr($html, $a, $b - $a);
    }

    public function test_superadmin_melihat_semua_grup_berurutan(): void
    {
        $html = $this->masuk(1, 'superadmin')->get('/beranda-kerja')->assertOk()->getContent();
        $grup = $this->grup($html);
        $this->assertSame(['Operasional', 'Keuangan', 'SDM & Kinerja', 'Master Data', 'Sistem', 'Akun Saya'],
            array_values(array_filter($grup, fn ($g) => $g !== 'Divisi Magang')));
        $menu = $this->sidebar($html);
        foreach (['Dashboard', 'Laporan Kerja', 'Menunggu Approval', 'Work Order', 'Penagihan', 'Pengajuan Reimburse', 'Pencairan Reimburse',
            'Jadwal Kerja', 'Nilai KPI Bulanan', 'Gaji Staff', 'Jenis Pekerjaan', 'Role &amp; Akses', 'Audit Log', 'Profil Akun'] as $label) {
            $this->assertStringContainsString($label, $menu, "menu {$label} harus tampil untuk superadmin");
        }
        $this->assertStringContainsString('id="menuCari"', $menu);
    }

    public function test_operator_hanya_melihat_menu_sesuai_izin(): void
    {
        // operator bawaan: laporan.lihat, laporan.approve, tiket, pelanggan.lihat
        $html = $this->masuk(3, 'operator')->get('/beranda-kerja')->assertOk()->getContent();
        $this->assertSame(['Operasional', 'Akun Saya'], $this->grup($html));
        $menu = $this->sidebar($html);
        foreach (['Laporan Kerja', 'Tiket Pelanggan', 'Pelanggan Billing'] as $ada) {
            $this->assertStringContainsString($ada, $menu);
        }
        foreach (['>Dashboard<', 'Penagihan', 'Pembayaran', 'Reimburse', 'Work Order', 'Gaji', 'Jenis Pekerjaan', 'Audit Log', 'Role &amp; Akses'] as $tidak) {
            $this->assertStringNotContainsString($tidak, $menu, "menu {$tidak} tidak boleh tampil untuk operator");
        }
    }

    public function test_kepala_teknisi_tanpa_grup_keuangan_dan_sistem(): void
    {
        $grup = $this->grup($this->masuk(6, 'kepala_teknisi')->get('/beranda-kerja')->assertOk()->getContent());
        $this->assertContains('Operasional', $grup);
        $this->assertContains('Master Data', $grup); // jenis_pekerjaan, kendaraan
        $this->assertNotContains('Keuangan', $grup);
        $this->assertNotContains('Sistem', $grup);
    }

    public function test_badge_laporan_menunggu_approval(): void
    {
        foreach ([1, 2] as $i) {
            LaporanKerja::create(['user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
                'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji', 'alamat_kegiatan' => 'Jl', 'status' => 'pending']);
        }
        $menu = $this->sidebar($this->masuk(3, 'operator')->get('/beranda-kerja')->getContent());
        $this->assertMatchesRegularExpression('#Menunggu Approval</div>\s*<span class="badge[^"]*">2</span>#', $menu);

        // petugas QC (tanpa laporan.approve) tidak melihat antrean maupun badge
        $qc = $this->sidebar($this->masuk(2, 'petugas_qc')->get('/beranda-kerja')->getContent());
        $this->assertStringNotContainsString('Menunggu Approval', $qc);
        $this->assertStringContainsString('Riwayat Laporan', $qc);
    }

    public function test_sidebar_teknisi_dan_magang(): void
    {
        foreach (['staff', 'magang'] as $role) {
            $html = $this->masuk(501, $role)->get('/teknisi')->assertOk()->getContent();
            $this->assertSame(['Pekerjaan', 'Kinerja & Jadwal', 'Akun Saya'], $this->grup($html));
            $menu = $this->sidebar($html);
            foreach (['Beranda', 'Tugas', 'Laporan Kegiatan', 'Gabung Laporan Tim', 'Riwayat Laporan', 'Reimburse BBM', 'KPI Saya', 'Profil Akun'] as $label) {
                $this->assertStringContainsString($label, $menu);
            }
            $this->assertStringNotContainsString('Penagihan', $menu);
            $this->assertStringNotContainsString('id="menuCari"', $menu);
        }
    }

    public function test_sidebar_mitra(): void
    {
        $html = $this->masuk(70, 'mitra')->get('/mitra')->assertOk()->getContent();
        $this->assertSame(['Kegiatan', 'Keuangan', 'Akun Saya'], $this->grup($html));
        $menu = $this->sidebar($html);
        foreach (['Monitoring Kegiatan', 'Booking Order Jasa', 'Tagihan &amp; Pembayaran', 'Aduan Kejanggalan', 'Profil Akun'] as $label) {
            $this->assertStringContainsString($label, $menu);
        }
        $this->assertStringNotContainsString('Tugas', $menu);
    }
}

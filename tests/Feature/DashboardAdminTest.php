<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Services\DashboardAnalitik;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Dashboard admin (Des 2026): periode, kartu ringkasan, chart per izin, endpoint JSON, tanpa panggilan Gudang. */
class DashboardAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        Cache::flush();
        Carbon::setTestNow('2026-12-16 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function laporan(string $tanggal, string $jenis = 'perbaikan', string $status = 'selesai', int $user = 501): LaporanKerja
    {
        return LaporanKerja::create([
            'user_id' => $user, 'tanggal_kegiatan' => $tanggal, 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => $jenis, 'keterangan_kegiatan' => 'uji dashboard', 'alamat_kegiatan' => 'Jl. Uji', 'status' => $status,
        ]);
    }

    public function test_periode_bawaan_sama_dengan_siklus_lama_27_26(): void
    {
        $p = DashboardAnalitik::periode([]);
        $this->assertSame('2026-11-27', $p['dari']->toDateString());
        $this->assertSame('2026-12-26', $p['sampai']->toDateString());

        $lama = DashboardAnalitik::periode(['bulan' => 3, 'tahun' => 2026]);
        $this->assertSame('2026-02-27', $lama['dari']->toDateString());
        $this->assertSame('2026-03-26', $lama['sampai']->toDateString());

        $minggu = DashboardAnalitik::periode(['periode' => 'minggu']);
        $this->assertSame('2026-12-14', $minggu['dari']->toDateString());
        $this->assertSame('hari', $minggu['satuan']);

        $tahun = DashboardAnalitik::periode(['periode' => 'tahun']);
        $this->assertSame('bulan', $tahun['satuan']);
        $this->assertSame('2025-01-01', $tahun['lalu_dari']->toDateString());
        $this->assertSame('2025-12-16', $tahun['lalu_sampai']->toDateString()); // dibanding s/d tanggal yang sama

        $rentangSalah = DashboardAnalitik::periode(['periode' => 'rentang', 'dari' => '2026-12-10', 'sampai' => '2026-12-01']);
        $this->assertSame('bulan', $rentangSalah['kode']);
    }

    public function test_superadmin_melihat_semua_chart_dan_kartu(): void
    {
        $this->laporan('2026-12-10');
        $this->laporan('2026-12-11', 'pemasangan');
        $this->laporan('2026-11-10'); // periode lalu
        $this->laporan('2026-12-12', 'perbaikan', 'pending');

        $res = $this->masuk(1, 'superadmin', 'Super')->get('/admin')->assertOk();
        $html = $res->getContent();
        foreach (['laporan', 'kinerja', 'work_order', 'gangguan', 'tagihan', 'pembayaran', 'reimburse'] as $b) {
            $this->assertStringContainsString('data-bagian="' . $b . '"', $html, "chart {$b} harus tampil");
        }
        $this->assertStringContainsString('data-kartu-dash="laporan_selesai"', $html);
        $this->assertStringContainsString('data-kartu-dash="piutang"', $html);
        $this->assertStringContainsString('apexcharts.js', $html);
        $this->assertStringContainsString('<title>Dashboard |', $html);

        // data teknisi tidak diambil dari API Gudang (nama dari mirror lokal); get-user/1 = navbar user yang login
        $this->assertSame([], array_filter($this->kirimanGudang, fn ($k) => str_contains($k[1], '/api/get-user/501')));
    }

    public function test_chart_disaring_sesuai_izin_role(): void
    {
        // gm bawaan: dashboard, penagihan, pembayaran, reimburse (tanpa tiket & work_order)
        $html = $this->masuk(5, 'gm')->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('data-bagian="tagihan"', $html);
        $this->assertStringNotContainsString('data-bagian="gangguan"', $html);
        $this->assertStringNotContainsString('data-bagian="work_order"', $html);

        $json = $this->masuk(5, 'gm')->getJson('/dashboard-data')->assertOk()->json();
        $this->assertArrayHasKey('tagihan', $json['chart']);
        $this->assertArrayNotHasKey('work_order', $json['chart']);
        $this->assertArrayNotHasKey('gangguan', $json['chart']);
    }

    public function test_role_tanpa_izin_dashboard_ditolak(): void
    {
        $this->masuk(3, 'operator')->get('/admin')->assertRedirect();
        $this->masuk(3, 'operator')->get('/dashboard-data')->assertRedirect();
        $this->masuk(9, 'staff')->get('/dashboard-data')->assertRedirect();
    }

    public function test_endpoint_data_menghitung_laporan_per_jenis_dan_perbandingan(): void
    {
        $this->laporan('2026-12-02');
        $this->laporan('2026-12-02', 'pemasangan');
        $this->laporan('2026-12-15');
        $this->laporan('2026-11-05'); // bulan lalu (sebelum 16 Nov) = pembanding

        $json = $this->masuk(1, 'superadmin')->getJson('/dashboard-data?periode=bulan&kartu=1')->assertOk()->json();

        $this->assertSame('2026-12-01', $json['periode']['dari']);
        $this->assertSame('hari', $json['periode']['satuan']);
        $kartu = collect($json['ringkasan'])->keyBy('kode');
        $this->assertSame(3, $kartu['laporan_selesai']['nilai']);
        $this->assertSame(1, $kartu['laporan_selesai']['lalu']);
        $this->assertEqualsWithDelta(200.0, $kartu['laporan_selesai']['persen'], 0.01);
        $this->assertStringContainsString('data-kartu-dash="laporan_selesai"', $json['kartu_html']);

        $laporan = $json['chart']['laporan'];
        $this->assertCount(31, $laporan['label']);
        $seri = collect($laporan['seri'])->keyBy('jenis');
        $this->assertSame(2, array_sum($seri['perbaikan']['data']));
        $this->assertSame(1, $seri['perbaikan']['data'][1]); // 2 Des
        $this->assertSame(1, array_sum($seri['pemasangan']['data']));
        $this->assertStringContainsString('dari=2026-12-02', $laporan['tautan'][1]);

        // filter jenis laporan lama tetap berlaku
        $hanyaPasang = $this->masuk(1, 'superadmin')->getJson('/dashboard-data?periode=bulan&report=pemasangan')->json();
        $this->assertSame(1, collect($hanyaPasang['ringkasan'])->firstWhere('kode', 'laporan_selesai')['nilai']);
    }

    public function test_kinerja_teknisi_dan_keuangan(): void
    {
        DB::table('users')->insert(['id' => 501, 'name' => 'Teknisi Satu', 'email' => 't1@uji.test', 'password' => 'x', 'role' => 'staff', 'created_at' => now(), 'updated_at' => now()]);
        $this->laporan('2026-12-03');
        $this->laporan('2026-12-04');

        $tagihan = Penagihan::create(['customer_id' => 77, 'user_id' => 1, 'tanggal_tagihan' => '2026-12-05', 'status' => 'angsur']);
        $l = $this->laporan('2026-12-05', 'mitra');
        $l->update(['penagihan_id' => $tagihan->id]);
        DB::table('tagihan')->insert(['laporan_id' => $l->id, 'nama_biaya' => 'Jasa', 'total_biaya' => 300000, 'created_at' => now(), 'updated_at' => now()]);
        Pembayaran::create(['penagihan_id' => $tagihan->id, 'customer_id' => 77, 'tanggal_bayar' => '2026-12-06', 'jumlah_dibayar' => 100000, 'status' => 'transfer', 'metode' => 'transfer']);

        $json = $this->masuk(1, 'superadmin')->getJson('/dashboard-data?periode=bulan')->assertOk()->json();

        $baris = $json['chart']['kinerja']['baris'];
        $this->assertSame('Teknisi Satu', $baris[0]['nama']);
        $this->assertEquals(6.0, $baris[0]['jam']); // 3 laporan x 2 jam
        $this->assertSame(3, $baris[0]['laporan']);

        $seri = collect($json['chart']['tagihan']['seri'])->keyBy('nama');
        $this->assertEquals(100000, array_sum($seri['Sudah dibayar']['data']));
        $this->assertEquals(200000, array_sum($seri['Belum dibayar']['data']));
        $kartu = collect($json['ringkasan'])->keyBy('kode');
        $this->assertEquals(200000, $kartu['piutang']['nilai']);
        $this->assertEquals(100000, $kartu['pembayaran_masuk']['nilai']);
    }

    public function test_klik_chart_laporan_menyaring_riwayat_laporan(): void
    {
        $this->palsukanApi(['/api/get-customer' => \Illuminate\Support\Facades\Http::response([])]);
        $this->laporan('2026-12-02', 'perbaikan')->update(['keterangan_kegiatan' => 'KEGIATAN-DUA']);
        $this->laporan('2026-12-09', 'perbaikan')->update(['keterangan_kegiatan' => 'KEGIATAN-SEMBILAN']);
        $this->laporan('2026-12-02', 'pemasangan')->update(['keterangan_kegiatan' => 'KEGIATAN-PASANG']);

        $res = $this->masuk(1, 'superadmin')->get('/laporan-admin?dari=2026-12-02&sampai=2026-12-02&jenis=perbaikan')->assertOk();
        $res->assertSee('data-filter-dashboard', false);
        $ids = $res->viewData('laporan')->pluck('keterangan_kegiatan')->all();
        $this->assertSame(['KEGIATAN-DUA'], $ids);

        // tanpa parameter = perilaku lama (semua laporan selesai)
        $semua = $this->masuk(1, 'superadmin')->get('/laporan-admin')->assertOk();
        $semua->assertDontSee('data-filter-dashboard', false);
        $this->assertCount(3, $semua->viewData('laporan'));
    }
}

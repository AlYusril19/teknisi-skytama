<?php

namespace Tests\Feature;

use App\Models\AduanMitra;
use App\Models\BookingMitra;
use App\Models\LaporanKerja;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Beranda mitra: tagihan, order berjalan, pekerjaan, dan rekap per bulan di Tagihan Saya; hanya data pelanggan milik mitra yang login. */
class BerandaMitraTest extends TestCase
{
    use RefreshDatabase;

    private const MITRA = 70;

    private const MILIK = 11; // pelanggan milik mitra 70

    private const LAIN = 12; // pelanggan mitra lain

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->palsukanApi(['/api/get-customer' => Http::response([
            ['id' => self::MILIK, 'nama' => 'Toko Maju', 'mitra_id' => self::MITRA],
            ['id' => self::LAIN, 'nama' => 'Toko Lain', 'mitra_id' => 71],
        ])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function laporan(int $customer, string $tanggal, int $biaya, ?int $penagihan = null, string $ket = 'uji'): LaporanKerja
    {
        $l = LaporanKerja::create(['user_id' => 501, 'customer_id' => $customer, 'penagihan_id' => $penagihan, 'tanggal_kegiatan' => $tanggal,
            'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00', 'jenis_kegiatan' => 'mitra', 'jenis_pekerjaan_mitra' => 'perbaikan',
            'keterangan_kegiatan' => $ket, 'alamat_kegiatan' => 'Jl. Uji', 'status' => 'selesai']);
        DB::table('tagihan')->insert(['laporan_id' => $l->id, 'nama_biaya' => 'Jasa', 'total_biaya' => $biaya, 'created_at' => now(), 'updated_at' => now()]);

        return $l;
    }

    private function tagihan(int $customer, int $biaya, array $bayar = [], string $status = 'baru', string $tanggal = '2026-12-01'): Penagihan
    {
        $p = Penagihan::create(['customer_id' => $customer, 'user_id' => 1, 'tanggal_tagihan' => $tanggal, 'status' => $status]);
        $this->laporan($customer, $tanggal, $biaya, $p->id);
        foreach ($bayar as [$jumlah, $statusBayar]) {
            Pembayaran::create(['penagihan_id' => $p->id, 'customer_id' => $customer, 'tanggal_bayar' => '2026-12-05', 'jumlah_dibayar' => $jumlah, 'status' => $statusBayar, 'metode' => 'transfer']);
        }

        return $p;
    }

    private function booking(int $customer, string $status, string $alamat, array $isi = []): BookingMitra
    {
        return BookingMitra::create($isi + ['nomor' => 'BK-' . random_int(100000, 999999), 'customer_id' => $customer, 'mitra_id' => self::MITRA, 'mitra_nama' => 'Mitra Uji',
            'jenis_pekerjaan' => 'pemasangan', 'jadwal_minta' => '2026-12-20 09:00:00', 'alamat' => $alamat, 'deskripsi' => 'uji', 'status' => $status]);
    }

    private function buka()
    {
        return $this->masuk(self::MITRA, 'mitra', 'Mitra Uji')->get('/mitra')->assertOk();
    }

    public function test_sisa_tagihan_dan_yang_menunggu_konfirmasi(): void
    {
        $a = $this->tagihan(self::MILIK, 500000, [[200000, 'transfer'], [50000, 'pending']], 'angsur');
        $b = $this->tagihan(self::MILIK, 100000, [[100000, 'pending']], 'baru', '2026-11-01');
        $this->tagihan(self::MILIK, 900000, [[900000, 'transfer']], 'lunas');
        $lain = $this->tagihan(self::LAIN, 7000000);

        $res = $this->buka();
        $t = $res->viewData('tagihan');
        $this->assertEquals(250000, $t['sisa']); // 500rb - 200rb - 50rb yang masih dicek
        $this->assertEquals(150000, $t['menunggu']);
        $this->assertSame([1, 2], [$t['harusBayar'], $t['jumlah']]);
        $this->assertSame([$a->id, $b->id], $t['daftar']->map(fn ($x) => $x['model']->id)->all()); // yang harus dibayar di atas
        $res->assertSee('Harus dibayar')->assertSee(formatRupiah(250000))
            ->assertSee('href="' . route('pembayaran-mitra.show', $a->id) . '" class="btn', false) // satu tagihan: langsung ke halaman bayar
            ->assertDontSee('data-tagihan="' . $lain->id . '"', false)->assertDontSee(formatRupiah(7000000));
    }

    public function test_pekerjaan_hanya_milik_sendiri_dan_tanpa_nominal_pengeluaran(): void
    {
        $this->laporan(self::MILIK, '2026-12-03', 150000, null, 'PEKERJAAN-SAYA');
        $this->laporan(self::MILIK, '2026-10-03', 50000);
        $this->laporan(self::MILIK, '2025-12-31', 999000);
        $this->laporan(self::LAIN, '2026-12-03', 8000000, null, 'PEKERJAAN-ORANG');

        $res = $this->buka()->assertSee('PEKERJAAN-SAYA')->assertDontSee('PEKERJAAN-ORANG')->assertSee('Tidak ada tagihan')
            ->assertSee('1 pekerjaan bulan ini')->assertSee('2 pekerjaan selesai')->assertSee('2 jam');
        $this->assertSame([['tahun' => 2026, 'jumlah' => 2]], $res->viewData('berjalan'));
        $res->assertSee(route('laporan-mitra.index', ['bulan' => '2026-12']));
        $this->assertDoesNotMatchRegularExpression('/Rp \d/', $res->getContent()); // beranda bukan tempat rekap pengeluaran
    }

    public function test_rekap_per_bulan_di_tagihan_saya(): void
    {
        $this->tagihan(self::MILIK, 300000, [[300000, 'transfer']], 'lunas', '2026-10-05');
        $this->tagihan(self::MILIK, 200000, [[50000, 'transfer']], 'angsur', '2026-10-20');
        $this->tagihan(self::MILIK, 100000, [[100000, 'transfer']], 'lunas', '2026-12-01');
        $this->tagihan(self::LAIN, 7000000);

        $html = $this->masuk(self::MITRA, 'mitra')->get('/penagihan-mitra?tahun=2026')->assertOk()
            ->assertSee('Rekap per bulan 2026')->assertDontSee(formatRupiah(7000000))->getContent();
        $this->assertStringContainsString('<details class="card mb-4" id="rekapBulanan">', $html); // tertutup sampai dibuka
        preg_match_all('/data-rekap="(\d+)"/', $html, $m);
        $this->assertSame(['10', '12'], $m[1]);
        $this->assertStringContainsString(formatRupiah(500000), $html);
        $this->assertStringContainsString('sisa ' . formatRupiah(150000), $html);
        $this->masuk(self::MITRA, 'mitra')->get('/penagihan-mitra?tahun=2024')->assertOk()->assertDontSee('id="rekapBulanan"', false);
    }

    public function test_awal_tahun_menyertakan_pekerjaan_tahun_lalu_yang_belum_ditagih(): void
    {
        $this->laporan(self::MILIK, '2026-12-28', 150000);
        Carbon::setTestNow('2027-01-03 10:00:00');

        $this->assertSame([2026], array_column($this->buka()->viewData('berjalan'), 'tahun'));
    }

    public function test_order_berjalan_dan_kabar(): void
    {
        $this->booking(self::MILIK, 'menunggu', 'ALAMAT-MENUNGGU');
        $this->booking(self::MILIK, 'selesai', 'ALAMAT-SELESAI');
        $this->booking(self::MILIK, 'ditolak', 'x', ['diproses_at' => now()->subDay()]);
        $this->booking(self::MILIK, 'ditolak', 'x', ['diproses_at' => now()->subDays(30)]);
        $this->booking(self::LAIN, 'menunggu', 'ALAMAT-ORANG');
        $p = $this->tagihan(self::MILIK, 100000, [[100000, 'cancel']]);
        Pembayaran::where('penagihan_id', $p->id)->update(['dibatalkan_at' => now()->subDay(), 'alasan_batal' => 'Bukti buram']);
        foreach ([self::MITRA, 71] as $m) {
            AduanMitra::create(['nomor' => 'AD-' . $m, 'mitra_id' => $m, 'mitra_nama' => 'Uji', 'kategori' => 'hitungan', 'dugaan' => 'admin', 'isi' => 'uji', 'status' => 'baru']);
        }

        $res = $this->buka()->assertSee('ALAMAT-MENUNGGU')->assertDontSee('ALAMAT-SELESAI')->assertDontSee('ALAMAT-ORANG')->assertSee('Bukti buram');
        $this->assertSame(1, $res->viewData('booking')['jumlah']);
        $this->assertSame(['bx-x-circle', 'bx-calendar-x', 'bx-message-dots'], array_column($res->viewData('kabar'), 'ikon'));
        $res->assertSee('1 aduan sedang ditangani');
    }

    public function test_mitra_baru_dan_akun_belum_terhubung(): void
    {
        $this->buka()->assertSee('Booking order pertama')->assertDontSee('Kabar terbaru');

        // akun tanpa pelanggan: tidak ada klaim "lunas" dan tidak ada data pihak lain
        $this->laporan(self::LAIN, '2026-12-03', 8000000, null, 'PEKERJAAN-ORANG');
        $this->masuk(99, 'mitra')->get('/mitra')->assertOk()->assertSee('belum dihubungkan')
            ->assertDontSee('Tidak ada tagihan')->assertDontSee('PEKERJAAN-ORANG');
    }
}

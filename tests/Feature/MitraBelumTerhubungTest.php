<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use App\Models\Tagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Error production 25-12-2026: akun mitra baru tanpa customer -> Tagihan Mendatang 500, dan data pihak lain ikut terbaca. */
class MitraBelumTerhubungTest extends TestCase
{
    use RefreshDatabase;

    private function laporan(string $ket, ?int $customer): void
    {
        $l = LaporanKerja::create(['user_id' => 501, 'tanggal_kegiatan' => now()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
            'jenis_kegiatan' => $customer ? 'mitra' : 'perbaikan', 'customer_id' => $customer, 'keterangan_kegiatan' => $ket, 'alamat_kegiatan' => 'x', 'status' => 'selesai']);
        Tagihan::create(['laporan_id' => $l->id, 'nama_biaya' => 'Biaya Kerja', 'total_biaya' => 50000]);
    }

    public function test_akun_belum_terhubung_melihat_keterangan_tanpa_data_pihak_lain(): void
    {
        // Gudang menjawab [] walau tanpa nomor pelanggan: data pihak lain tetap tidak boleh tampil
        $this->palsukanApi(['/api/get-customer' => Http::response([['id' => 9, 'mitra_id' => 701, 'nama' => 'Lain']]), '/api/get-penjualan-mitra/' => Http::response([])]);
        $this->laporan('INTERNAL', null);
        $luar = DB::table('mitra_luar')->insertGetId(['nama' => 'Orang Lain', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('penagihan')->insert(['customer_id' => null, 'mitra_luar_id' => $luar, 'user_id' => 1, 'tanggal_tagihan' => now()->toDateString(),
            'status' => 'baru', 'keterangan' => 'x', 'created_at' => now(), 'updated_at' => now()]);

        $this->masuk(41, 'mitra', 'Mitra Baru');
        $this->get(route('coming-soon.index'))->assertOk()->assertSee('belum dihubungkan ke data pelanggan')->assertDontSee('INTERNAL');
        $this->get(route('penagihan-mitra.index'))->assertOk()->assertSee('belum dihubungkan ke data pelanggan');
        $this->get(route('mitra.index'))->assertOk()->assertSee('belum dihubungkan ke data pelanggan')->assertDontSee('Ada tagihan baru');
        $this->assertNotContains('/api/get-penjualan-mitra/', array_column($this->kirimanGudang, 1));
    }

    public function test_akun_terhubung_melihat_semua_pelanggannya(): void
    {
        $this->palsukanApi(['/api/get-customer' => Http::response([['id' => 9, 'mitra_id' => 41], ['id' => 10, 'mitra_id' => 41], ['id' => 11, 'mitra_id' => 701]]),
            '/api/get-penjualan-mitra/' => fn ($r) => Http::response([['id' => str_contains($r->url(), 'mitra/9') ? 1 : 2, 'tanggal_penjualan' => now()->toDateString(),
                'total_harga' => 1000, 'penjualan_barang' => []]])]);
        $this->laporan('KERJA-A', 9);
        $this->laporan('KERJA-B', 10);
        $this->laporan('KERJA-C', 11);
        $this->masuk(41, 'mitra')->get(route('coming-soon.index'))->assertOk()->assertSee('KERJA-A')->assertSee('KERJA-B')->assertDontSee('KERJA-C')
            ->assertSee('2 pembelian')->assertDontSee('belum dihubungkan')->assertDontSee('belum bisa dimuat');
    }

    public function test_gudang_gagal_halaman_tetap_terbuka(): void
    {
        $this->laporan('KERJA-A', 9);
        $customer = Http::response([['id' => 9, 'mitra_id' => 41]]);
        foreach ([fn () => Http::response('<html>galat</html>', 500), fn () => Http::response(['message' => 'Unauthenticated.'], 401), fn () => throw new ConnectionException('mati')] as $galat) {
            $this->palsukanApi(['/api/get-customer' => $customer, '/api/get-penjualan-mitra/' => $galat]);
            $this->masuk(41, 'mitra')->get(route('coming-soon.index'))->assertOk()->assertSee('KERJA-A')->assertSee('Data pembelian barang belum bisa dimuat');
        }
        $this->palsukanApi(['/api/get-customer' => fn () => Http::response('x', 500)]);
        $this->get(route('coming-soon.index'))->assertOk()->assertSee('Data pelanggan sedang tidak bisa dimuat')->assertDontSee('belum dihubungkan');
    }
}

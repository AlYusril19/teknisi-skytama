<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\Tagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Tampilan Penagihan mitra di portal admin dirapikan; form, nama field dan route tetap sama,
 * jadi alur generate tagihan, catat pembayaran, setujui & batalkan tetap berjalan seperti dulu.
 */
class PenagihanAdminTampilanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi([
            '/api/get-customer' => Http::response([
                ['id' => 7, 'mitra_id' => 700, 'nama' => 'Mitra Satu', 'hp' => '0811'],
                ['id' => 8, 'mitra_id' => 800, 'nama' => 'Mitra Dua', 'hp' => '0822'],
            ]),
            '/api/get-penjualan-mitra/' => Http::response([]),
        ]);
        $this->penggunaGudang[700] = ['name' => 'Akun Mitra Satu', 'role' => 'mitra'];
    }

    private function admin(): static
    {
        return $this->masuk(1, 'superadmin', 'Super');
    }

    public function test_daftar_dan_halaman_mitra_dengan_alur_lama(): void
    {
        $lap = LaporanKerja::create([
            'user_id' => 501, 'tanggal_kegiatan' => now()->toDateString(), 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'mitra', 'keterangan_kegiatan' => 'uji', 'alamat_kegiatan' => 'Jl', 'status' => 'selesai', 'customer_id' => 7,
        ]);
        Tagihan::create(['laporan_id' => $lap->id, 'nama_biaya' => 'Biaya Kerja', 'total_biaya' => 300000]);

        $this->admin()->get(route('penagihan-admin.index'))->assertOk()
            ->assertSee('Mitra Satu')->assertSee('Mitra Dua')->assertSee('data-cari-mitra', false);

        $html = $this->admin()->get(route('penagihan-admin.show', 7))->assertOk()
            ->assertSee('Belum ditagihkan')->assertSee(formatRupiah(300000))->getContent();
        foreach (['name="tanggal_tagihan"', 'name="keterangan"', 'name="customer_id" value="7"', 'id="penagihanForm"', route('penagihan-admin.store')] as $wajib) {
            $this->assertStringContainsString($wajib, $html);
        }

        // generate tagihan (alur lama)
        $this->admin()->post(route('penagihan-admin.store'), [
            'customer_id' => 7, 'bulan' => now()->month, 'tahun' => now()->year, 'tanggal_tagihan' => now()->toDateString(), 'keterangan' => 'Tagihan uji',
        ])->assertRedirect(route('penagihan-admin.show', 7))->assertSessionHas('success');
        $p = Penagihan::firstOrFail();
        $this->assertSame($p->id, (int) $lap->fresh()->penagihan_id);

        // catat pembayaran sebagian lewat form lama, lalu pembayaran mitra pending disetujui
        $this->admin()->post(route('pembayaran-admin.store'), ['penagihan_id' => $p->id, 'tanggal_bayar' => now()->toDateString(), 'jumlah_dibayar' => 100000, 'metode' => 'tunai', 'kas_id' => 1])
            ->assertSessionHas('success');
        $pending = Pembayaran::create(['penagihan_id' => $p->id, 'customer_id' => 7, 'tanggal_bayar' => now()->toDateString(), 'jumlah_dibayar' => 200000, 'status' => 'pending']);

        $html = $this->admin()->get(route('penagihan-admin.show', 7))->assertOk()
            ->assertSee('Catat pembayaran')->assertSee('Menunggu konfirmasi')->assertSee('Diangsur')->getContent();
        $this->assertStringContainsString(route('pembayaran-admin.update', $pending->id), $html);
        $this->assertStringContainsString('name="action" value="accept"', $html);
        $this->assertStringContainsString(route('penagihan-show.index', $p->id), $html);

        $this->admin()->put(route('pembayaran-admin.update', $pending->id), ['action' => 'accept', 'metode' => 'tunai', 'kas_id' => 1])->assertSessionHas('success');
        $this->assertSame(['transfer', 'lunas'], [$pending->fresh()->status, $p->fresh()->status]);

        $this->admin()->get(route('penagihan-admin.index'))->assertOk();
    }

    public function test_mitra_tidak_ada_di_billing_404(): void
    {
        $this->admin()->get(route('penagihan-admin.show', 99))->assertNotFound();
    }
}

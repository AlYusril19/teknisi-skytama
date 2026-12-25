<?php

namespace Tests\Feature;

use App\Models\JenisPekerjaan;
use App\Models\LaporanKerja;
use App\Models\MitraLuar;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\Peran;
use App\Models\Tiket;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Pencarian navbar admin: hasil per kelompok, sesuai izin, dan tahan data aneh. */
class PencarianAdminTest extends TestCase
{
    use RefreshDatabase;

    private WorkOrder $wo;

    private Tiket $tiket;

    private Penagihan $tagihan;

    private Penagihan $tagihanLuar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        DB::table('users')->insert(['id' => 501, 'name' => 'Budi Santoso', 'email' => 'budi@uji.test', 'password' => 'x', 'role' => 'staff', 'status' => 'aktif']);
        Cache::put('finance_api_pelanggan', [70 => ['nama' => 'Mitra Cahaya Net', 'mitra_id' => 1]]);
        $this->laporan('Ganti kabel dropcore putus', ['customer_id' => 70]);
        $jenis = JenisPekerjaan::firstOrCreate(['nama' => 'Perbaikan uji'], ['kode' => 'uji_cari']);
        $this->wo = WorkOrder::create(['nomor' => 'WO-2612-0042', 'jenis_pekerjaan_id' => $jenis->id, 'prioritas' => 'normal', 'cakupan' => 'pelanggan',
            'desa' => 'Sumberejo', 'status' => 'baru', 'deskripsi' => 'cek redaman', 'dibuat_oleh' => 1]);
        DB::table('work_order_pelanggan')->insert(['work_order_id' => $this->wo->id, 'snapshot' => json_encode(['nama' => 'Siti Aminah', 'kode' => 'CUS000012'])]);
        $this->tiket = Tiket::create(['nomor' => 'TK-2612-0007', 'pelanggan' => ['nama' => 'Siti Aminah', 'kode' => 'CUS000012'], 'desa' => 'Sumberejo',
            'kanal' => 'telepon', 'kategori' => 'mati', 'keluhan' => 'lampu merah', 'status' => 'terbuka', 'dibuat_oleh' => 1]);
        $this->tagihan = Penagihan::create(['customer_id' => 70, 'user_id' => 1, 'tanggal_tagihan' => '2026-12-05', 'status' => 'lunas']);
        $luar = MitraLuar::create(['nama' => 'Toko Makmur', 'telepon' => '0812']);
        $this->tagihanLuar = Penagihan::create(['mitra_luar_id' => $luar->id, 'user_id' => 1, 'tanggal_tagihan' => '2026-12-06', 'status' => 'baru']);
        Pembayaran::create(['penagihan_id' => $this->tagihan->id, 'customer_id' => 70, 'nama_pengirim' => 'Rudi Hartono', 'nomor_referensi' => 'REF889', 'tanggal_bayar' => '2026-12-07', 'jumlah_dibayar' => 1500000, 'status' => 'pending']);
    }

    private function laporan(string $ket, array $lain = []): LaporanKerja
    {
        return LaporanKerja::create($lain + ['user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => $ket, 'alamat_kegiatan' => 'Jl Mawar', 'status' => 'pending']);
    }

    /** @return array<string, array> judul kelompok => daftar url */
    private function cari(string $q): array
    {
        return collect($this->getJson('/cari?q=' . urlencode($q))->assertOk()->json('kelompok'))
            ->mapWithKeys(fn ($k) => [$k['judul'] => array_column($k['isi'], 'url')])->all();
    }

    public function test_menemukan_setiap_jenis_data(): void
    {
        $this->masuk(1, 'superadmin');
        $this->assertSame([route('work-order.show', $this->wo->id)], $this->cari('wo-2612-0042')['Work order']);
        // nama pelanggan huruf kecil semua, ada di WO dan tiket
        $siti = $this->cari('siti aminah');
        $this->assertSame([route('work-order.show', $this->wo->id)], $siti['Work order']);
        $this->assertSame([route('tiket.show', $this->tiket->id)], $siti['Tiket pelanggan']);
        // kata boleh cocok di kolom berbeda: teknisi + isi laporan, mitra + isi laporan
        $this->assertCount(1, $this->cari('budi dropcore')['Laporan kerja']);
        $this->assertCount(1, $this->cari('cahaya kabel')['Laporan kerja']);
        $this->assertArrayNotHasKey('Laporan kerja', $this->cari('budi tidakada'));
        // tagihan: nama mitra, nomor invoice, mitra tidak terdaftar
        $this->assertSame([route('penagihan-show.index', $this->tagihan->id)], $this->cari('cahaya')['Tagihan']);
        $this->assertContains(route('penagihan-show.index', $this->tagihan->id), $this->cari($this->tagihan->nomorInvoice())['Tagihan']);
        $this->assertSame([route('mitra-luar.show', $this->tagihanLuar->id)], $this->cari('makmur')['Tagihan']);
        $this->assertContains(route('mitra-luar.show', $this->tagihanLuar->id), $this->cari($this->tagihanLuar->nomorInvoice())['Tagihan']);
        $this->assertArrayNotHasKey('Tagihan', $this->cari('wo-2612-000' . $this->tagihan->id)); // nomor WO bukan nomor tagihan
        $this->assertCount(1, $this->cari('ref889')['Pembayaran']);
        $this->assertCount(1, $this->cari('1500000')['Pembayaran']);
        $this->assertSame([route('laporan-admin.index', ['teknisi' => 501])], $this->cari('santoso')['Laporan per teknisi']);
    }

    public function test_semua_tautan_hasil_bisa_dibuka(): void
    {
        $this->masuk(1, 'superadmin');
        foreach (['siti', 'cahaya', 'budi', 'rudi', 'makmur'] as $q) {
            foreach (array_merge(...array_values($this->cari($q))) as $url) {
                $this->assertSame(200, $this->masuk(1, 'superadmin')->get($url)->status(), $url);
            }
        }
    }

    public function test_hanya_kelompok_yang_diizinkan(): void
    {
        Peran::create(['kode' => 'uji_tiket', 'nama' => 'Uji', 'portal' => 'admin', 'izin' => ['tiket']]);
        Peran::create(['kode' => 'uji_bayar', 'nama' => 'Uji', 'portal' => 'admin', 'izin' => ['pembayaran']]);
        Peran::create(['kode' => 'uji_lain', 'nama' => 'Uji', 'portal' => 'admin', 'izin' => ['kendaraan']]);
        $this->masuk(2, 'uji_tiket');
        $this->assertSame(['Tiket pelanggan'], array_keys($this->cari('siti')));
        $this->assertSame([], $this->cari('cahaya'));
        // halaman mitra tidak terdaftar butuh izin penagihan
        $this->masuk(3, 'uji_bayar');
        $this->assertSame([], $this->cari('makmur'));
        $this->assertArrayHasKey('Tagihan', $this->cari('cahaya'));

        $this->masuk(4, 'uji_lain')->getJson('/cari?q=siti')->assertForbidden();
        $this->masuk(501, 'staff')->getJson('/cari?q=siti')->assertForbidden();
        $this->masuk(70, 'mitra')->getJson('/cari?q=siti')->assertForbidden();
    }

    public function test_kata_pendek_dan_karakter_khusus(): void
    {
        $this->laporan('diskon 50% pelanggan_baru');
        $this->masuk(1, 'superadmin');
        $this->assertSame([], $this->cari('s'));
        $this->assertSame([], $this->cari('   '));
        $this->assertCount(1, $this->cari('50%')['Laporan kerja']);
        $this->assertSame([], $this->cari('%%')); // bukan wildcard
        $this->assertSame([], $this->cari('__'));
        $this->assertSame([], $this->cari("' or 1=1 --"));
        $this->getJson('/cari?q=' . str_repeat('a', 101))->assertStatus(422);
    }

    public function test_hasil_dibatasi_dan_ada_tautan_semua(): void
    {
        foreach (range(1, 7) as $i) {
            $this->laporan("pasang tiang $i");
        }
        $k = $this->masuk(1, 'superadmin')->getJson('/cari?q=tiang')->json('kelompok.0');
        $this->assertCount(5, $k['isi']);
        $this->assertSame(route('laporan-admin.index', ['search' => 'tiang']), $k['semua']);
    }

    public function test_navbar_admin_memakai_pencarian_baru_portal_lain_tetap(): void
    {
        $html = $this->masuk(1, 'superadmin')->get('/beranda-kerja')->assertOk()->getContent();
        $this->assertStringContainsString('id="cariDialog"', $html);
        $this->assertStringContainsString('data-url="' . route('cari.index') . '"', $html);
        $this->assertStringNotContainsString('Cari laporan...', $html);
        $this->masuk(501, 'staff')->get('/teknisi')->assertOk()->assertDontSee('cariDialog', false)->assertSee('Cari laporan...');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Pembayaran;
use App\Models\RekeningBank;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pembayaran tagihan mitra mencatat cara bayar & rekening perusahaan tujuan transfer (untuk pencocokan mutasi bank).
 * Rekening dikelola admin. Data pembayaran lama (metode/bank kosong) tetap tampil normal.
 */
class PembayaranRekeningBankTest extends TestCase
{
    use RefreshDatabase;

    private const MITRA = 701;
    private const CUSTOMER = 91;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->palsukanApi(['/api/get-customer' => Http::response([
            ['id' => self::CUSTOMER, 'mitra_id' => self::MITRA, 'nama' => 'Pelanggan Mitra'],
            ['id' => 92, 'mitra_id' => 799, 'nama' => 'Pelanggan Lain'],
        ])]);
    }

    private function tagihan(int $customer = self::CUSTOMER, int $nominal = 500000): int
    {
        $id = DB::table('penagihan')->insertGetId([
            'customer_id' => $customer, 'user_id' => 1, 'tanggal_tagihan' => now()->toDateString(),
            'status' => 'baru', 'keterangan' => 'Tagihan uji', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('penjualan')->insert(['penjualan_id' => 'PJ-' . $id, 'penagihan_id' => $id, 'total_biaya' => $nominal,
            'tanggal_penjualan' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function rekening(array $isi = []): RekeningBank
    {
        return RekeningBank::create($isi + ['nama_bank' => 'BCA', 'kode_bank' => 'bca', 'nomor_rekening' => '1234567890', 'atas_nama' => 'PT Uji', 'aktif' => true]);
    }

    private function mitra(): static
    {
        return $this->masuk(self::MITRA, 'mitra', 'Mitra Uji');
    }

    private function bayar(int $penagihan, array $isi = [])
    {
        return $this->mitra()->from(route('pembayaran-mitra.show', $penagihan))->post(route('pembayaran-mitra.store'), $isi + [
            'penagihan_id' => $penagihan, 'jumlah_dibayar' => 200000, 'tanggal_bayar' => now()->toDateString(),
            'foto' => UploadedFile::fake()->image('bukti.jpg'),
        ]);
    }

    public function test_admin_mengelola_rekening_bank(): void
    {
        $su = fn () => $this->masuk(1, 'superadmin', 'Super');
        $su()->post(route('rekening-bank.store'), ['nama_bank' => 'BRI', 'nomor_rekening' => 'abc', 'atas_nama' => 'PT Uji'])
            ->assertSessionHasErrors('nomor_rekening');
        $su()->post(route('rekening-bank.store'), ['nama_bank' => 'BRI', 'kode_bank' => 'BRI', 'nomor_rekening' => '0012-01-000123-30-5', 'atas_nama' => 'PT Uji', 'aktif' => 1])
            ->assertSessionHas('success');
        $rek = RekeningBank::firstOrFail();
        $this->assertSame('bri', $rek->kode_bank);
        $this->assertTrue($rek->aktif);

        $su()->put(route('rekening-bank.update', $rek), ['nama_bank' => 'BRI', 'nomor_rekening' => '001201000123305', 'atas_nama' => 'PT Uji', 'aktif' => 0])
            ->assertSessionHas('success');
        $this->assertFalse($rek->fresh()->aktif);
        $su()->get(route('rekening-bank.index'))->assertOk()->assertSee('001201000123305')->assertSee('Nonaktif');
        $this->assertSame(2, DB::table('audit_log')->where('aksi', 'like', 'rekening_bank.%')->count());

        // admin biasa tidak punya izin rekening_bank; mitra tidak bisa masuk panel admin
        $this->masuk(2, 'admin')->get(route('rekening-bank.index'))->assertRedirect();
        $this->mitra()->post(route('rekening-bank.store'), ['nama_bank' => 'X', 'nomor_rekening' => '1', 'atas_nama' => 'X'])->assertForbidden();
        $this->assertSame(1, RekeningBank::count());
    }

    public function test_rekening_yang_sudah_dipakai_hanya_dinonaktifkan(): void
    {
        $dipakai = $this->rekening();
        $kosong = $this->rekening(['nama_bank' => 'BNI', 'nomor_rekening' => '999']);
        $this->bayar($this->tagihan(), ['metode' => 'transfer', 'bank_id' => $dipakai->id])->assertSessionHas('success');

        $this->masuk(1, 'superadmin')->delete(route('rekening-bank.destroy', $dipakai))->assertSessionHas('success');
        $this->masuk(1, 'superadmin')->delete(route('rekening-bank.destroy', $kosong))->assertSessionHas('success');
        $this->assertFalse($dipakai->fresh()->aktif);
        $this->assertNull($kosong->fresh());
        $this->assertSame($dipakai->id, (int) Pembayaran::first()->bank_id);
    }

    public function test_mitra_transfer_wajib_memilih_rekening_tujuan(): void
    {
        $rek = $this->rekening();
        $nonaktif = $this->rekening(['nama_bank' => 'Lama', 'aktif' => false]);
        $id = $this->tagihan();

        $this->mitra()->get(route('pembayaran-mitra.show', $id))->assertOk()
            ->assertSee('Rekening tujuan transfer')->assertSee('1234567890')->assertSee('PT Uji')->assertDontSee('Lama');

        $this->bayar($id)->assertSessionHasErrors('metode');
        $this->bayar($id, ['metode' => 'transfer'])->assertSessionHasErrors('bank_id');
        $this->bayar($id, ['metode' => 'transfer', 'bank_id' => $nonaktif->id])->assertSessionHasErrors('bank_id');
        $this->assertSame(0, Pembayaran::count());

        $this->bayar($id, ['metode' => 'transfer', 'bank_id' => $rek->id, 'nama_pengirim' => 'Budi'])->assertSessionHas('success');
        $p = Pembayaran::firstOrFail();
        $this->assertSame(['transfer', $rek->id, 'Budi', 'pending', 200000.0],
            [$p->metode, (int) $p->bank_id, $p->nama_pengirim, $p->status, (float) $p->jumlah_dibayar]);
        Storage::disk('local')->assertExists($p->bukti_bayar);

        // tunai tidak perlu rekening
        $this->bayar($id, ['metode' => 'tunai', 'bank_id' => $rek->id, 'nama_pengirim' => 'X', 'jumlah_dibayar' => 100000])->assertSessionHas('success');
        $t = Pembayaran::latest('id')->first();
        $this->assertSame(['tunai', null, null], [$t->metode, $t->bank_id, $t->nama_pengirim]);

        // riwayat menampilkan cara bayar
        $this->mitra()->get(route('pembayaran-mitra.show', $id))->assertOk()
            ->assertSee('Transfer · BCA 1234567890')->assertSee('dari Budi')->assertSee('Menunggu konfirmasi');
    }

    public function test_tanpa_rekening_alur_lama_tetap_jalan(): void
    {
        $id = $this->tagihan();
        $this->mitra()->get(route('pembayaran-mitra.show', $id))->assertOk()->assertSee('Rekening tujuan belum diatur admin');
        $this->bayar($id, ['metode' => 'transfer'])->assertSessionHas('success'); // rekening dilengkapi admin saat konfirmasi
        $this->assertNull(Pembayaran::first()->bank_id);

        // bukti wajib & nominal tidak boleh melebihi sisa (dulu: error 500 tanpa foto)
        $this->bayar($id, ['foto' => null])->assertSessionHasErrors('foto');
        $this->bayar($id, ['metode' => 'transfer', 'jumlah_dibayar' => 400000])->assertSessionHas('error', 'pembayaran melebihi tagihan');
    }

    public function test_mitra_tidak_bisa_membuka_atau_membayar_tagihan_pelanggan_lain(): void
    {
        $lain = $this->tagihan(92);
        $this->mitra()->get(route('pembayaran-mitra.show', $lain))->assertNotFound();
        $this->bayar($lain, ['metode' => 'transfer'])->assertNotFound();
        $this->assertSame(0, Pembayaran::count());
    }

    public function test_halaman_transaksi_mitra_dan_data_lama(): void
    {
        $rek = $this->rekening();
        $id = $this->tagihan();
        // pembayaran lama: tanpa metode & bank, sudah dikonfirmasi
        Pembayaran::create(['penagihan_id' => $id, 'customer_id' => self::CUSTOMER, 'tanggal_bayar' => now()->toDateString(),
            'tanggal_konfirmasi' => now()->toDateString(), 'jumlah_dibayar' => 100000, 'status' => 'transfer', 'bukti_bayar' => null]);
        DB::table('penagihan')->where('id', $id)->update(['status' => 'angsur']);

        $this->mitra()->get(route('penagihan-mitra.index'))->assertOk()
            ->assertSee('Tagihan Saya')->assertSee('Diangsur')->assertSee('Sisa Rp');
        $this->mitra()->get(route('penagihan-mitra.show', $id))->assertOk()->assertSee('Rincian Tagihan')->assertSee('Pembelian barang');
        $this->mitra()->get(route('pembayaran-mitra.show', $id))->assertOk()->assertSee('Dikonfirmasi')->assertSee('Riwayat pembayaran');
        $this->mitra()->get(route('coming-soon.index'))->assertOk()->assertSee('belum ditagihkan');

        // admin: rincian penagihan pelanggan + daftar pembayaran tetap terbuka dengan data lama & baru
        $this->bayar($id, ['metode' => 'transfer', 'bank_id' => $rek->id]);
        $this->masuk(1, 'superadmin')->get(route('pembayaran-admin.index'))->assertOk()->assertSee('Transfer · BCA 1234567890');
        $this->masuk(1, 'superadmin')->get(route('penagihan-show.index', $id))->assertOk()->assertSee('Rincian Tagihan');
    }
}

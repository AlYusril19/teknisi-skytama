<?php

namespace Tests\Feature;

use App\Models\Pembayaran;
use App\Models\PengajuanPembayaran;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Edit pembayaran & batal pada tagihan lunas lewat persetujuan superadmin (saklar pembayaran_perlu_persetujuan). */
class PersetujuanPembayaranTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER = 91;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi(['/api/get-customer' => Http::response([['id' => self::CUSTOMER, 'mitra_id' => 701, 'nama' => 'Pelanggan Mitra']])]);
        foreach ([[1, 'superadmin', 'Super'], [2, 'admin', 'Admin Andi'], [3, 'admin', 'Admin Budi']] as [$id, $role, $nama]) {
            DB::table('users')->insert(['id' => $id, 'name' => $nama, 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role,
                'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        }
        PengaturanTagihan::simpan(['pembayaran_perlu_persetujuan' => '1']);
    }

    protected function tearDown(): void
    {
        PengaturanTagihan::resetCache();
        parent::tearDown();
    }

    private function su(): static
    {
        return $this->masuk(1, 'superadmin', 'Super');
    }

    private function admin(int $id = 2): static
    {
        return $this->masuk($id, 'admin', $id === 2 ? 'Admin Andi' : 'Admin Budi');
    }

    private function bayar(int $nominal, int $tagihan = 500000, array $isi = [], bool $luar = false): Pembayaran
    {
        $luarId = $luar ? DB::table('mitra_luar')->insertGetId(['nama' => 'Toko Luar', 'created_at' => now(), 'updated_at' => now()]) : null;
        $id = DB::table('penagihan')->insertGetId(['customer_id' => $luar ? null : self::CUSTOMER, 'mitra_luar_id' => $luarId, 'user_id' => 1,
            'tanggal_tagihan' => now()->toDateString(), 'status' => $nominal >= $tagihan ? 'lunas' : 'angsur', 'tanggal_lunas' => $nominal >= $tagihan ? now() : null,
            'keterangan' => 'Uji', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('penjualan')->insert(['penjualan_id' => 'PJ-' . $id, 'penagihan_id' => $id, 'total_biaya' => $tagihan,
            'tanggal_penjualan' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

        return Pembayaran::create($isi + ['penagihan_id' => $id, 'customer_id' => $luar ? null : self::CUSTOMER, 'tanggal_bayar' => now()->toDateString(),
            'tanggal_konfirmasi' => now()->toDateString(), 'jumlah_dibayar' => $nominal, 'status' => 'manual', 'metode' => 'tunai']);
    }

    private function edit(Pembayaran $b, array $isi = [])
    {
        return $this->post(route('pengajuan-pembayaran.edit', $b->id), $isi + ['jumlah_dibayar' => (int) $b->jumlah_dibayar,
            'tanggal_bayar' => $b->tanggal_bayar, 'metode' => $b->metode, 'alasan' => 'salah ketik']);
    }

    private function statusTagihan(Pembayaran $b): string
    {
        return DB::table('penagihan')->where('id', $b->penagihan_id)->value('status');
    }

    public function test_edit_admin_menunggu_lalu_data_diperbarui_setelah_disetujui(): void
    {
        $rek = \App\Models\RekeningBank::create(['nama_bank' => 'Mandiri', 'nomor_rekening' => '1400', 'atas_nama' => 'PT Uji', 'aktif' => true]);
        $b = $this->bayar(200000);
        $this->admin();
        $this->edit($b, ['jumlah_dibayar' => 500000, 'metode' => 'transfer', 'bank_id' => $rek->id])->assertSessionHas('success');

        // data lama tetap berlaku
        $this->assertSame([200000, 'tunai', 'angsur'], [(int) $b->fresh()->jumlah_dibayar, $b->fresh()->metode, $this->statusTagihan($b)]);
        $p = PengajuanPembayaran::firstOrFail();
        $this->assertSame(['jumlah_dibayar', 'metode', 'bank_id'], array_keys($p->sesudah));
        $notif = DB::table('notifikasi')->where('user_id', 1)->first();
        $this->assertStringContainsString('Rp 200.000 → Rp 500.000', $notif->isi);
        $this->assertStringContainsString('salah ketik', $notif->isi);
        $this->assertStringContainsString('#pengajuan-' . $p->id, $notif->url);

        // admin: melihat status, tidak bisa memutuskan / mengajukan lagi / membatalkan
        $this->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('Menunggu persetujuan')->assertSee('Tarik pengajuan')
            ->assertDontSee(route('pengajuan-pembayaran.setujui', $p->id));
        $this->post(route('pengajuan-pembayaran.setujui', $p->id))->assertForbidden();
        $this->post(route('pengajuan-pembayaran.tolak', $p->id), ['catatan' => 'x'])->assertForbidden();
        $this->edit($b, ['jumlah_dibayar' => 300000])->assertSessionHas('error');
        $this->delete(route('pembayaran-admin.destroy', $b->id), ['alasan_batal' => 'x'])->assertSessionHas('error');

        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('Admin Andi')->assertSee('Rp 500.000')
            ->assertSee(route('pengajuan-pembayaran.setujui', $p->id));
        $this->get(route('pembayaran-admin.index'))->assertOk()->assertSee('Buka tagihan');
        $this->assertContains('Persetujuan pembayaran', array_column(\App\Services\NotifikasiService::ringkasan()['items'], 'title'));
        $this->get(route('beranda-kerja'))->assertOk()->assertSee('Ubah / batal pembayaran perlu persetujuan');

        $this->post(route('pengajuan-pembayaran.setujui', $p->id))->assertSessionHas('success');
        $b = $b->fresh();
        $this->assertSame([500000, 'transfer', $rek->id, 'lunas'], [(int) $b->jumlah_dibayar, $b->metode, (int) $b->bank_id, $this->statusTagihan($b)]);
        $this->assertSame(['disetujui', 1], [$p->fresh()->status, (int) $p->fresh()->diputus_oleh]);
        $this->assertSame(1, DB::table('audit_log')->where('aksi', 'pembayaran.edit')->count());
        $this->assertSame(1, DB::table('notifikasi')->where('user_id', 2)->count());
        $this->post(route('pengajuan-pembayaran.setujui', $p->id))->assertSessionHas('error');
        $this->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('Riwayat perubahan pembayaran');
    }

    public function test_tolak_wajib_alasan_dan_data_tidak_berubah(): void
    {
        $b = $this->bayar(200000);
        $this->admin();
        $this->edit($b, ['jumlah_dibayar' => 250000]);
        $p = PengajuanPembayaran::firstOrFail();
        $this->su()->post(route('pengajuan-pembayaran.tolak', $p->id))->assertSessionHas('error');
        $this->assertSame('menunggu', $p->fresh()->status);
        $this->post(route('pengajuan-pembayaran.tolak', $p->id), ['catatan' => 'nominal sudah benar'])->assertSessionHas('success');
        $this->assertSame(['ditolak', 200000], [$p->fresh()->status, (int) $b->fresh()->jumlah_dibayar]);
        $this->assertStringContainsString('nominal sudah benar', DB::table('notifikasi')->where('user_id', 2)->value('isi'));
    }

    public function test_batal_langsung_bila_belum_lunas_dan_diajukan_bila_lunas(): void
    {
        $angsur = $this->bayar(200000);
        $this->admin()->delete(route('pembayaran-admin.destroy', $angsur->id))->assertSessionHas('error', 'Alasan pembatalan wajib diisi.');
        $this->delete(route('pembayaran-admin.destroy', $angsur->id), ['alasan_batal' => 'dobel'])->assertSessionHas('success');
        $this->assertSame('cancel', $angsur->fresh()->status);

        // manual, kiriman mitra, dan mitra tidak terdaftar: aturannya sama
        $manual = $this->bayar(300000, 300000);
        $mitra = $this->bayar(300000, 300000, ['status' => 'transfer']);
        $luar = $this->bayar(300000, 300000, [], true);
        $this->delete(route('pembayaran-admin.destroy', $manual->id), ['alasan_batal' => 'salah'])->assertSessionHas('success');
        $this->put(route('pembayaran-admin.update', $mitra->id), ['action' => 'cancel', 'alasan_batal' => 'salah'])->assertSessionHas('success');
        $this->post(route('mitra-luar.batal-bayar', $luar->id), ['alasan_batal' => 'salah'])->assertSessionHas('success');
        $this->assertSame(3, PengajuanPembayaran::where('jenis', 'batal')->where('status', 'menunggu')->count());
        foreach ([$manual, $mitra, $luar] as $b) {
            $this->assertNotSame('cancel', $b->fresh()->status);
            $this->assertSame('lunas', $this->statusTagihan($b));
        }
        $p = PengajuanPembayaran::where('pembayaran_id', $luar->id)->first();
        $this->su()->get(route('mitra-luar.show', $luar->penagihan_id))->assertOk()->assertSee('data-pengajuan="' . $p->id . '"', false);
        $this->post(route('pengajuan-pembayaran.setujui', $p->id))->assertSessionHas('success');
        $this->assertSame(['cancel', 'salah', 'baru'], [$luar->fresh()->status, $luar->fresh()->alasan_batal, $this->statusTagihan($luar)]);
    }

    public function test_pending_mitra_tetap_diterima_atau_ditolak_langsung(): void
    {
        $b = $this->bayar(200000, 500000, ['status' => 'pending', 'tanggal_konfirmasi' => null]);
        $this->admin();
        $this->edit($b, ['jumlah_dibayar' => 100000])->assertSessionHas('error');
        $this->put(route('pembayaran-admin.update', $b->id), ['action' => 'cancel'])->assertSessionHas('success');
        $this->assertSame('cancel', $b->fresh()->status);
    }

    public function test_superadmin_langsung_dan_nominal_dibatasi(): void
    {
        $b = $this->bayar(200000);
        $this->su();
        $this->edit($b, ['jumlah_dibayar' => 500001])->assertSessionHas('error');
        $this->edit($b)->assertSessionHas('error', 'Tidak ada data yang diubah.');
        $this->edit($b, ['jumlah_dibayar' => 300000, 'alasan' => ''])->assertSessionHas('error');
        $this->edit($b, ['tanggal_bayar' => now()->addDays(2)->toDateString()])->assertSessionHas('error');
        $this->assertSame(0, PengajuanPembayaran::count());
        $this->edit($b, ['jumlah_dibayar' => 300000])->assertSessionHas('success', 'Pembayaran diperbarui.');
        $this->assertSame([300000, 'disetujui'], [(int) $b->fresh()->jumlah_dibayar, PengajuanPembayaran::first()->status]);

        $lunas = $this->bayar(300000, 300000);
        $this->delete(route('pembayaran-admin.destroy', $lunas->id), ['alasan_batal' => 'salah'])->assertSessionHas('success');
        $this->assertSame('cancel', $lunas->fresh()->status);
    }

    public function test_nominal_dicek_ulang_saat_disetujui(): void
    {
        $b = $this->bayar(200000);
        $this->admin();
        $this->edit($b, ['jumlah_dibayar' => 400000]);
        Pembayaran::create(['penagihan_id' => $b->penagihan_id, 'customer_id' => self::CUSTOMER, 'tanggal_bayar' => now(), 'jumlah_dibayar' => 200000, 'status' => 'manual']);
        $this->su()->post(route('pengajuan-pembayaran.setujui', PengajuanPembayaran::first()->id))->assertSessionHas('error');
        $this->assertSame([200000, 'menunggu'], [(int) $b->fresh()->jumlah_dibayar, PengajuanPembayaran::first()->status]);
    }

    public function test_hanya_pengaju_yang_bisa_menarik(): void
    {
        $b = $this->bayar(200000);
        $this->admin();
        $this->edit($b, ['jumlah_dibayar' => 250000]);
        $p = PengajuanPembayaran::first();
        $this->admin(3)->post(route('pengajuan-pembayaran.tarik', $p->id))->assertSessionHas('error');
        $this->admin()->post(route('pengajuan-pembayaran.tarik', $p->id))->assertSessionHas('success');
        $this->assertSame('ditarik', $p->fresh()->status);
        $this->edit($b, ['jumlah_dibayar' => 260000])->assertSessionHas('success');
    }

    public function test_saklar_mati_perilaku_lama(): void
    {
        PengaturanTagihan::simpan(['pembayaran_perlu_persetujuan' => '0']);
        $b = $this->bayar(300000, 300000);
        $this->admin()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertDontSee('data-edit-bayar=', false);
        $this->edit($b, ['jumlah_dibayar' => 100000])->assertNotFound();
        $this->delete(route('pembayaran-admin.destroy', $b->id))->assertSessionHas('error', 'Tagihan lunas dan Anda tidak diizinkan');
        $this->su()->delete(route('pembayaran-admin.destroy', $b->id), ['alasan_batal' => 'salah'])->assertSessionHas('success');
        $this->assertSame(0, PengajuanPembayaran::count());
        $this->get(route('pengaturan-umum.index'))->assertOk()->assertSee('Persetujuan pembayaran');
    }
}

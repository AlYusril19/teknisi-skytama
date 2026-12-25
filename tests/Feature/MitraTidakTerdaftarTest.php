<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use App\Models\MitraLuar;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\RekeningBank;
use App\Models\Tagihan;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Mitra tidak terdaftar: pekerjaan mitra untuk pelanggan tanpa akun Billing. Rumus sama dengan mitra
 * terdaftar, markup khusus (default di pengaturan + bisa diubah saat Accept), tagihan terbit per laporan,
 * histori di halaman sendiri, pembayaran dicatat admin di tabel pembayaran yang sama.
 */
class MitraTidakTerdaftarTest extends TestCase
{
    use RefreshDatabase;

    private const TEKNISI = 501;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->palsukanApi(['/api/get-customer' => Http::response([['id' => 7, 'mitra_id' => 700, 'nama' => 'Mitra Terdaftar', 'hp' => '0811']])]);
        $this->penggunaGudang[self::TEKNISI] = ['name' => 'Teknisi A', 'role' => 'staff'];
        $item = DB::table('item_gaji')->insertGetId(['nama' => 'Gaji pokok', 'jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1]);
        // 2.080.000 / 208 jam = Rp10.000 per jam
        DB::table('gaji_detail_default')->insert(['teknisi_id' => self::TEKNISI, 'item_gaji_id' => $item, 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => 1]);
        PengaturanTagihan::simpan(['mitra_luar_markup_persen' => '25', 'mitra_luar_transport' => '15000']);
    }

    private function laporanLuar(array $isi = []): LaporanKerja
    {
        $mitra = MitraLuar::cariAtauBuat('Pak Budi', '0812-3456');

        return LaporanKerja::create($isi + [
            'user_id' => self::TEKNISI, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '12:00:00',
            'jenis_kegiatan' => 'mitra', 'jenis_pekerjaan_mitra' => 'perbaikan', 'keterangan_kegiatan' => 'ganti konektor',
            'alamat_kegiatan' => 'Jl. Luar', 'status' => 'pending', 'mitra_luar_id' => $mitra->id,
        ]);
    }

    private function admin(): static
    {
        return $this->masuk(1, 'superadmin', 'Super');
    }

    public function test_teknisi_memilih_mitra_tidak_terdaftar_di_form_laporan(): void
    {
        $this->masuk(self::TEKNISI, 'staff')->get('/laporan/create')->assertOk()
            ->assertSee('Mitra tidak terdaftar')->assertSee('id="mitra_luar_nama"', false);

        $kirim = fn (array $isi) => $this->masuk(self::TEKNISI, 'staff')->post('/laporan', $isi + [
            'tanggal_kegiatan' => '2026-12-02', 'jam_mulai' => '08:00', 'jam_selesai' => '10:00', 'jenis_kegiatan' => 'mitra',
            'keterangan_kegiatan' => 'pasang', 'alamat_kegiatan' => 'Jl. Anggrek', 'status' => 'draft', 'customer_id' => 'luar',
        ]);

        $kirim(['mitra_luar_nama' => 'Toko  Sinar', 'mitra_luar_telepon' => '0813 111'])->assertSessionHasNoErrors();
        $kirim(['mitra_luar_nama' => 'toko sinar'])->assertSessionHasNoErrors(); // nama sama = mitra yang sama
        $this->assertSame(1, MitraLuar::count());
        $mitra = MitraLuar::first();
        $this->assertSame(['Toko Sinar', '0813111', 'Jl. Anggrek'], [$mitra->nama, $mitra->telepon, $mitra->alamat]);
        $this->assertSame(2, LaporanKerja::where('mitra_luar_id', $mitra->id)->whereNull('customer_id')->count());

        // dikirim (pending) tanpa nama: ditolak
        $kirim(['status' => 'pending', 'jenis_pekerjaan_mitra' => 'pemasangan'])->assertSessionHasErrors('mitra_luar_nama');

        // edit: pilihan "luar" & nama tetap terisi
        $id = LaporanKerja::first()->id;
        $this->masuk(self::TEKNISI, 'staff')->get('/laporan/' . $id . '/edit')->assertOk()
            ->assertSee('value="luar" selected', false)->assertSee('value="Toko Sinar"', false);
    }

    public function test_accept_rumus_lama_markup_khusus_dan_tagihan_langsung_terbit(): void
    {
        $l = $this->laporanLuar();

        // kartu approval: isian khusus mitra tidak terdaftar, markup default terisi
        $this->admin()->get('/laporan-admin/create')->assertOk()
            ->assertSee('Tidak terdaftar')->assertSee('name="markup_luar"', false)->assertSee('value="25"', false)
            ->assertSee('data-pratinjau-tagihan="' . route('laporan-admin.pratinjau', $l->id) . '"', false);

        // pratinjau memakai markup dari form
        $this->admin()->getJson(route('laporan-admin.pratinjau', [$l->id, 'markup_luar' => 50]))->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('baris.0.nama', 'Biaya Kerja')->assertJsonPath('baris.0.total', 60000);

        // Accept: 4 jam x Rp10.000 = 40.000, markup default 25% = 50.000; transport cadangan 15.000
        $this->admin()->put('/laporan-admin/' . $l->id, ['status' => 'selesai'])->assertSessionHas('success');
        $l->refresh();
        $this->assertSame('selesai', $l->status);
        $this->assertSame(50000.0, (float) Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'Biaya Kerja')->value('total_biaya'));
        $this->assertSame(15000.0, (float) Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'Biaya Transport')->value('total_biaya'));

        $p = Penagihan::findOrFail($l->penagihan_id);
        $this->assertNull($p->customer_id);
        $this->assertSame([(int) $l->mitra_luar_id, 'baru'], [(int) $p->mitra_luar_id, $p->status]);
        $this->assertStringStartsWith('ML', $p->nomorInvoice());
        $this->assertSame($p->nomorInvoice(), getInv($p->id));

        // tidak tercampur di daftar Penagihan mitra terdaftar
        $this->admin()->get(route('penagihan-admin.index'))->assertOk()->assertSee('Mitra Terdaftar')->assertDontSee('data-nama="pak budi"', false);
    }

    public function test_accept_mesin_baru_markup_per_laporan(): void
    {
        PengaturanTagihan::simpan(['tagihan_baru_aktif' => '1']);
        $l = $this->laporanLuar();

        $this->admin()->put('/laporan-admin/' . $l->id, ['status' => 'selesai', 'markup_luar' => '10', 'mitra_luar_nama' => 'Pak Budi'])
            ->assertSessionHas('success');
        $kerja = Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'Biaya Kerja')->firstOrFail();
        $this->assertSame(44000.0, (float) $kerja->total_biaya);
        $this->assertSame(10.0, (float) $kerja->rincian['markup_persen']);
        $this->assertNotNull($l->fresh()->penagihan_id);
    }

    public function test_admin_mengoreksi_nama_mitra_saat_accept(): void
    {
        $l = $this->laporanLuar();
        $this->admin()->put('/laporan-admin/' . $l->id, ['status' => 'selesai', 'mitra_luar_nama' => 'CV Budi Jaya', 'mitra_luar_telepon' => '0899'])
            ->assertSessionHas('success');
        $this->assertSame('CV Budi Jaya', $l->fresh()->mitraLuar->nama);
        $this->assertSame((int) $l->fresh()->mitra_luar_id, (int) Penagihan::first()->mitra_luar_id);
    }

    public function test_histori_dan_pembayaran_dicatat_admin(): void
    {
        $l = $this->laporanLuar();
        $this->admin()->put('/laporan-admin/' . $l->id, ['status' => 'selesai'])->assertSessionHas('success');
        $p = Penagihan::firstOrFail(); // total 65.000
        $rek = RekeningBank::create(['nama_bank' => 'BCA', 'nomor_rekening' => '123', 'atas_nama' => 'PT Uji', 'aktif' => true]);

        $this->admin()->get(route('mitra-luar.index'))->assertOk()->assertSee('Pak Budi')->assertSee(formatRupiah(65000), false)->assertSee('Belum dibayar');
        $this->admin()->get(route('mitra-luar.show', $p->id))->assertOk()->assertSee('Catat pembayaran')->assertSee('Biaya Kerja')->assertSee('Markup 25%');

        $bayar = fn (array $isi) => $this->admin()->from(route('mitra-luar.show', $p->id))->post(route('mitra-luar.bayar', $p->id), $isi + [
            'jumlah_dibayar' => 40000, 'tanggal_bayar' => now()->toDateString(), 'metode' => 'transfer',
            'bukti' => UploadedFile::fake()->image('tf.jpg'),
        ]);
        $bayar([])->assertSessionHasErrors('bank_id');
        $bayar(['bank_id' => $rek->id, 'bukti' => null])->assertSessionHasErrors(['bukti' => 'Unggah bukti transfer.']);
        $bayar(['jumlah_dibayar' => 70000, 'bank_id' => $rek->id])->assertSessionHas('error');
        $bayar(['bank_id' => $rek->id, 'nama_pengirim' => 'Budi'])->assertSessionHas('success');
        $this->assertSame('angsur', $p->fresh()->status);

        $b = Pembayaran::firstOrFail();
        $this->assertSame([null, 'manual', 'transfer', $rek->id], [$b->customer_id, $b->status, $b->metode, (int) $b->bank_id]);

        // tagihan yang sudah dibayar tidak bisa dihapus / diubah
        $this->admin()->delete(route('mitra-luar.hapus', $p->id))->assertSessionHas('error');
        $this->admin()->get(route('tagihan-laporan.edit', $l->id))->assertRedirect();

        $bayar(['jumlah_dibayar' => 25000, 'metode' => 'tunai', 'bank_id' => $rek->id, 'kas_id' => 1, 'bukti' => null])->assertSessionHas('success');
        $p->refresh();
        $this->assertSame('lunas', $p->status);
        $this->assertNotNull($p->tanggal_lunas);
        $this->assertNull(Pembayaran::latest('id')->first()->bank_id);

        // batalkan pembayaran: status kembali diangsur
        $this->admin()->post(route('mitra-luar.batal-bayar', Pembayaran::latest('id')->first()->id), ['alasan_batal' => 'salah'])->assertSessionHas('success');
        $this->assertSame('angsur', $p->fresh()->status);

        // daftar Pembayaran admin tetap terbuka dan menunjuk ke halaman mitra tidak terdaftar
        $this->admin()->get(route('pembayaran-admin.index'))->assertOk()->assertSee('tidak terdaftar')->assertSee(route('mitra-luar.show', $p->id));
        $this->assertSame(3, DB::table('audit_log')->where('aksi', 'like', 'mitra_luar.%')->count());
    }

    public function test_invoice_terbit_dikirim_lewat_whatsapp_dan_dibuka_tanpa_login(): void
    {
        PengaturanTagihan::simpan(['invoice_nama_usaha' => 'Skytama Net', 'invoice_kontak' => 'WA 0811-000']);
        RekeningBank::create(['nama_bank' => 'BRI', 'nomor_rekening' => '9988', 'atas_nama' => 'PT Uji', 'aktif' => true]);
        $l = $this->laporanLuar();
        $l->mitraLuar->update(['telepon' => '0812-3456-7890']);

        // Accept: pemberitahuan invoice terbit + tombol kirim ke No. WhatsApp mitra (0812-3456-7890 -> 6281234567890)
        $this->admin()->put('/laporan-admin/' . $l->id, ['status' => 'selesai'])->assertSessionHas('invoiceTerbit');
        $p = Penagihan::firstOrFail();
        $inv = session('invoiceTerbit');
        $this->assertSame($p->nomorInvoice(), $inv['nomor']);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $inv['whatsapp']);
        $pesan = rawurldecode(substr($inv['whatsapp'], strpos($inv['whatsapp'], '=') + 1));
        $this->assertStringContainsString('Halo Pak Budi', $pesan);
        $this->assertStringContainsString($p->nomorInvoice(), $pesan);
        $this->assertStringContainsString(formatRupiah(65000), $pesan);
        preg_match('~https?://\S+/invoice/\d+\?signature=\S+~', $pesan, $m);
        $tautan = $m[0] ?? $this->fail('Tautan invoice tidak ada di pesan');

        // halaman tagihan admin: tombol kirim & tautan
        $this->admin()->get(route('mitra-luar.show', $p->id))->assertOk()->assertSee('Kirim invoice lewat WhatsApp')->assertSee('https://wa.me/6281234567890', false);

        // mitra membuka tanpa login: rincian, total, rekening, kop dari pengaturan
        auth()->logout();
        session()->flush();
        $this->get($tautan)->assertOk()->assertSee('INVOICE')->assertSee($p->nomorInvoice())->assertSee('Skytama Net')->assertSee('WA 0811-000')
            ->assertSee('Pak Budi')->assertSee('Biaya Kerja')->assertSee(formatRupiah(65000))->assertSee('9988');

        // tanpa tanda tangan / nomor diganti = ditolak; penagihan mitra terdaftar tidak bisa dibuka
        $this->get('/invoice/' . $p->id)->assertForbidden();
        $this->get(str_replace('/invoice/' . $p->id . '?', '/invoice/' . ($p->id + 1) . '?', $tautan))->assertForbidden();
        $terdaftar = Penagihan::create(['customer_id' => 7, 'user_id' => 1, 'tanggal_tagihan' => now()->toDateString(), 'status' => 'baru']);
        $this->get(\App\Services\MitraLuarTagihan::tautanInvoice($terdaftar))->assertNotFound();

        // mitra tanpa nomor: wa.me tanpa tujuan + form isi nomor di halaman tagihan
        $p->mitraLuar->update(['telepon' => null]);
        $this->assertStringStartsWith('https://wa.me/?text=', \App\Services\MitraLuarTagihan::tautanWhatsApp($p->fresh()));
        $this->admin()->get(route('mitra-luar.show', $p->id))->assertOk()->assertSee('No. WhatsApp mitra belum diisi');
        $this->assertSame(['6281234567890', '6281234567890', '6281234567890', null], array_map(
            [\App\Services\MitraLuarTagihan::class, 'nomorWa'], ['0812-3456-7890', '+62 812 3456 7890', '81234567890', '12']
        ));
    }

    public function test_hapus_tagihan_belum_dibayar_lalu_terbitkan_ulang(): void
    {
        $l = $this->laporanLuar();
        $this->admin()->put('/laporan-admin/' . $l->id, ['status' => 'selesai'])->assertSessionHas('success');
        $p = Penagihan::firstOrFail();

        // belum dibayar: tagihan per laporan masih bisa dirapikan
        $this->admin()->get(route('tagihan-laporan.edit', $l->id))->assertOk();

        $this->admin()->delete(route('mitra-luar.hapus', $p->id))->assertRedirect(route('mitra-luar.index'));
        $this->assertNull($l->fresh()->penagihan_id);
        $this->admin()->get(route('mitra-luar.index'))->assertOk()->assertSee('tagihan belum terbit')->assertSee('Terbitkan tagihan');

        $this->admin()->post(route('mitra-luar.terbitkan', $l->id))->assertSessionHas('success');
        $this->assertNotNull($l->fresh()->penagihan_id);
        $this->assertSame(1, Penagihan::count());
    }

    public function test_halaman_hanya_untuk_tagihan_mitra_tidak_terdaftar_dan_berizin(): void
    {
        $terdaftar = Penagihan::create(['customer_id' => 7, 'user_id' => 1, 'tanggal_tagihan' => now()->toDateString(), 'status' => 'baru']);
        $this->admin()->get(route('mitra-luar.show', $terdaftar->id))->assertNotFound();
        $this->masuk(700, 'mitra', 'Mitra')->get(route('mitra-luar.index'))->assertRedirect();
        $this->masuk(700, 'mitra', 'Mitra')->post(route('mitra-luar.terbitkan', 1))->assertForbidden();

        // pengaturan markup default tersimpan & bisa dikosongkan (ikut markup global)
        $this->admin()->get(route('pengaturan-tagihan.index'))->assertOk()->assertSee('Mitra tidak terdaftar');
    }

    public function test_laporan_mitra_terdaftar_tidak_berubah(): void
    {
        DB::table('biaya')->insert(['customer_id' => 7, 'transport' => 20000, 'jarak_tempuh' => 0, 'markup_persen' => null, 'created_at' => now(), 'updated_at' => now()]);
        $l = LaporanKerja::create([
            'user_id' => self::TEKNISI, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '12:00:00',
            'jenis_kegiatan' => 'mitra', 'keterangan_kegiatan' => 'uji', 'alamat_kegiatan' => 'Jl', 'status' => 'pending', 'customer_id' => 7,
        ]);
        $this->admin()->get('/laporan-admin/create')->assertOk()->assertDontSee('name="markup_luar"', false);
        $this->admin()->put('/laporan-admin/' . $l->id, ['status' => 'selesai', 'markup_luar' => '90'])->assertSessionHas('success');

        // rumus lama mitra terdaftar: tanpa markup, transport dari Biaya, tidak ada penagihan otomatis
        $this->assertSame(40000.0, (float) Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'Biaya Kerja')->value('total_biaya'));
        $this->assertSame(20000.0, (float) Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'Biaya Transport')->value('total_biaya'));
        $this->assertNull($l->fresh()->penagihan_id);
        $this->assertSame(0, Penagihan::count());
    }

    public function test_logo_perusahaan_untuk_invoice_bawaan_unggah_dan_kembali(): void
    {
        $form = [
            'pembagi_jam' => 208, 'durasi_shift_jam' => 9, 'markup_persen' => 0, 'toleransi_jarak_persen' => 5,
            'menit_per_km_motor' => 1.56, 'menit_per_km_mobil' => 1.76, 'bbm_per_km_motor' => 232, 'bbm_per_km_mobil' => 667,
            'jam_normal_mulai' => '06:00', 'jam_normal_selesai' => '17:00',
            'lembur_tingkat' => [['mulai_jam' => 1, 'pengali' => 1.5]], 'libur_tingkat' => [['mulai_jam' => 1, 'pengali' => 2]],
        ];
        $l = $this->laporanLuar();
        $this->admin()->put('/laporan-admin/' . $l->id, ['status' => 'selesai']);
        $tautan = \App\Services\MitraLuarTagihan::tautanInvoice(Penagihan::firstOrFail());

        // bawaan: logo web (sama dengan E-Gudang)
        $this->assertFileExists(public_path('img/logo.svg'));
        $this->get($tautan)->assertOk()->assertSee(asset('img/logo.svg'), false);
        $this->admin()->get(route('pengaturan-tagihan.index'))->assertOk()->assertSee('Logo perusahaan')->assertSee('enctype="multipart/form-data"', false);

        // unggah logo sendiri: tampil di invoice
        $this->admin()->put(route('pengaturan-tagihan.update'), $form + ['invoice_logo_file' => UploadedFile::fake()->image('logo.png', 200, 80)])->assertSessionHasNoErrors();
        PengaturanTagihan::resetCache();
        $path = PengaturanTagihan::get('invoice_logo');
        Storage::disk('public')->assertExists($path);
        $this->get($tautan)->assertOk()->assertSee(asset('storage/' . $path), false);

        // svg ditolak; form tanpa isian logo tidak mengubah logo
        $this->admin()->put(route('pengaturan-tagihan.update'), $form + ['invoice_logo_file' => UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml')])->assertSessionHasErrors('invoice_logo_file');
        $this->admin()->put(route('pengaturan-tagihan.update'), $form)->assertSessionHasNoErrors();
        PengaturanTagihan::resetCache();
        $this->assertSame($path, PengaturanTagihan::get('invoice_logo'));

        // kembali ke logo bawaan: file unggahan dihapus
        $this->admin()->put(route('pengaturan-tagihan.update'), $form + ['invoice_logo_hapus' => '1'])->assertSessionHasNoErrors();
        PengaturanTagihan::resetCache();
        $this->assertNull(PengaturanTagihan::get('invoice_logo'));
        Storage::disk('public')->assertMissing($path);
        $this->get($tautan)->assertOk()->assertSee(asset('img/logo.svg'), false);
    }
}

<?php

namespace Tests\Feature;

use App\Models\KlienIntegrasi;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\PencairanReimburse;
use App\Models\PencairanSaldo;
use App\Models\RekeningBank;
use App\Models\SaldoMitra;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** docs/RANCANGAN-SALDO-MITRA.md: kelebihan bayar menjadi saldo, dipakai membayar tagihan, dicairkan atau ditransfer kembali. */
class SaldoMitraTest extends TestCase
{
    use RefreshDatabase;

    private const MITRA = 701;
    private const CUSTOMER = 91;

    private RekeningBank $rek;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->travelTo('2026-12-26 10:00:00');
        $this->palsukanApi(['/api/get-customer' => Http::response([
            ['id' => self::CUSTOMER, 'mitra_id' => self::MITRA, 'nama' => 'CV Maju Jaya', 'hp' => '0811'],
            ['id' => 95, 'mitra_id' => 799, 'nama' => 'CV Lain', 'hp' => '0812'],
        ])]);
        $this->rek = RekeningBank::create(['nama_bank' => 'BCA', 'nomor_rekening' => '1234567890', 'atas_nama' => 'PT Uji', 'aktif' => true]);
        PengaturanTagihan::simpan(['saldo_mitra' => '1']);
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

    private function admin(): static
    {
        return $this->masuk(2, 'admin', 'Andi');
    }

    private function tagihan(int $nilai = 1000000, array $isi = []): int
    {
        $id = DB::table('penagihan')->insertGetId($isi + ['customer_id' => self::CUSTOMER, 'user_id' => 1, 'tanggal_tagihan' => now()->toDateString(),
            'status' => 'baru', 'pelanggan_nama' => 'CV Maju Jaya', 'pelanggan_mitra_id' => self::MITRA, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('penjualan')->insert(['penjualan_id' => 'PJ-' . $id, 'penagihan_id' => $id, 'total_biaya' => $nilai, 'tanggal_penjualan' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function bayar(int $tagihan, int $jumlah, array $isi = [])
    {
        return $this->admin()->post(route('pembayaran-admin.store'), $isi + ['penagihan_id' => $tagihan, 'jumlah_dibayar' => $jumlah,
            'tanggal_bayar' => now()->toDateString(), 'metode' => 'transfer', 'bank_id' => $this->rek->id,
            'bukti_bayar' => \Illuminate\Http\UploadedFile::fake()->image('tf.jpg')]);
    }

    /** Tagihan 1.000.000 dibayar 1.200.000: saldo 200.000. */
    private function bersaldo(): SaldoMitra
    {
        $this->bayar($this->tagihan(), 1200000, ['kelebihan_ke' => 'saldo'])->assertSessionHas('success');

        return SaldoMitra::firstOrFail();
    }

    private function ajukan(SaldoMitra $s, int $total, array $isi = [])
    {
        return $this->admin()->post(route('saldo-mitra.ajukan', $s->id), $isi + ['jenis' => 'pencairan', 'total' => $total, 'metode' => 'transfer',
            'bank_tujuan' => 'BRI', 'rekening_tujuan' => '001-234', 'atas_nama_tujuan' => 'Budi', 'alasan' => 'diminta mitra']);
    }

    private function cairkan(PencairanSaldo $c, array $isi = [])
    {
        return $this->admin()->post(route('saldo-mitra.cairkan', $c->id), $isi + ['tanggal_bayar' => now()->toDateString(), 'rekening_sumber_id' => $this->rek->id]);
    }

    private function api(string $uri, array $query = [])
    {
        static $token = null;
        if (! KlienIntegrasi::exists()) {
            $token = KlienIntegrasi::create(['nama' => 'Web Finance', 'aktif' => true])->createToken('finance-v1', [KlienIntegrasi::KEMAMPUAN])->plainTextToken;
        }

        return $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/finance/v1/' . $uri . ($query ? '?' . http_build_query($query) : ''));
    }

    private function cocok(int $saldo): void
    {
        $this->assertEquals($saldo, SaldoMitra::firstOrFail()->saldo);
        $this->artisan('finance:cek')->assertSuccessful(); // saldo tersimpan = hasil hitung riwayat, status invoice benar
    }

    public function test_saklar_mati_perilaku_lama(): void
    {
        PengaturanTagihan::simpan(['saldo_mitra' => '0']);
        $id = $this->tagihan();
        $this->bayar($id, 1200000, ['kelebihan_ke' => 'saldo'])->assertSessionHas('error');
        $this->assertSame(0, Pembayaran::count());
        $this->bayar($id, 1000000)->assertSessionHas('success');
        $this->admin()->post(route('saldo-mitra.pindahkan', Pembayaran::first()->id), ['jumlah' => 1000, 'alasan' => 'x'])->assertNotFound();
        $this->admin()->get(route('saldo-mitra.index'))->assertNotFound();
        $this->admin()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertDontSee('saldo');
        $this->masuk(self::MITRA, 'mitra')->get(route('penagihan-mitra.index'))->assertOk()->assertDontSee('Saldo Anda');
    }

    public function test_lebih_bayar_masuk_saldo_dan_uang_masuk_dicatat_penuh(): void
    {
        $id = $this->tagihan();
        $this->bayar($id, 1200000)->assertSessionHas('error'); // tanpa pilihan: tetap ditolak
        $kunci = ['kunci_kirim' => (string) Str::uuid(), 'kelebihan_ke' => 'saldo'];
        $this->bayar($id, 1200000, $kunci)->assertSessionHas('success');
        $this->bayar($id, 1200000, $kunci)->assertSessionHas('success'); // terkirim dua kali
        $this->assertSame(1, Pembayaran::count());

        $b = Pembayaran::first();
        $this->assertEquals([1000000, 200000], [$b->jumlah_dibayar, $b->kelebihan]);
        $this->assertSame('lunas', Penagihan::find($id)->status);
        $this->cocok(200000);

        $d = $this->api('uang-masuk/' . $b->id)->json('data');
        $this->assertSame([1200000, 1000000, 200000], [$d['jumlah'], $d['jumlah_tagihan'], $d['kelebihan']]);
        $inv = $this->api('invoice/' . $id)->json('data');
        $this->assertSame([1000000, 0, 0], [$inv['terbayar'], $inv['sisa'], $inv['lebih_bayar']]);
        $this->assertSame(1200000, $this->api('ringkasan')->json('data.uang_masuk.total'));
        $this->assertSame(1200000, $this->api('ringkasan')->json('data.uang_masuk.per_rekening.0.total'));
        $this->assertSame(0, $this->api('ringkasan')->json('data.uang_keluar.total')); // masuk saldo bukan uang keluar

        // transfer kedua untuk tagihan yang sudah lunas: seluruhnya masuk saldo
        $this->bayar($id, 300000, ['kelebihan_ke' => 'saldo'])->assertSessionHas('success');
        $this->cocok(500000);
    }

    public function test_kelebihan_kiriman_mitra_saat_disetujui(): void
    {
        $id = $this->tagihan();
        $b = Pembayaran::create(['penagihan_id' => $id, 'customer_id' => self::CUSTOMER, 'tanggal_bayar' => now(), 'jumlah_dibayar' => 600000, 'status' => 'pending', 'metode' => 'transfer', 'bank_id' => $this->rek->id]);
        $terima = fn (array $isi) => $this->admin()->put(route('pembayaran-admin.update', $b->id), $isi + ['action' => 'accept']);
        $terima(['jumlah_diterima' => 500000])->assertSessionHas('error'); // kurang dari kiriman: batalkan lalu kirim ulang
        $terima(['jumlah_diterima' => 1100000])->assertSessionHas('error');
        $this->assertSame('pending', $b->fresh()->status);
        $terima(['jumlah_diterima' => 1100000, 'kelebihan_ke' => 'saldo'])->assertSessionHas('success');
        $this->assertEquals([1000000, 100000], [$b->fresh()->jumlah_dibayar, $b->fresh()->kelebihan]); // sisa tagihan dipenuhi dulu
        $this->cocok(100000);
    }

    public function test_salah_transfer_dipindah_ke_saldo(): void
    {
        $id = $this->tagihan();
        $this->bayar($id, 1000000)->assertSessionHas('success');
        $b = Pembayaran::first();
        $pindah = fn (array $isi) => $this->admin()->post(route('saldo-mitra.pindahkan', $b->id), $isi);
        $pindah(['jumlah' => 400000])->assertSessionHas('error'); // alasan wajib
        $pindah(['jumlah' => 1000001, 'alasan' => 'salah transfer'])->assertSessionHas('error');
        $pindah(['jumlah' => 400000, 'alasan' => 'salah transfer'])->assertSessionHas('success');
        $this->assertSame('angsur', Penagihan::find($id)->status);
        $this->cocok(400000);
        $this->assertSame(1000000, $this->api('uang-masuk/' . $b->id)->json('data.jumlah')); // uang yang diterima tidak berubah
        $this->masuk(3, 'operator')->post(route('saldo-mitra.pindahkan', $b->id), ['jumlah' => 1, 'alasan' => 'x'])->assertForbidden();
    }

    public function test_saldo_dipakai_membayar_tagihan(): void
    {
        $s = $this->bersaldo();
        $lain = $this->tagihan(500000);
        $orang = $this->tagihan(500000, ['customer_id' => 95]);
        $pakai = fn (int $t, int $n, array $isi = []) => $this->admin()->post(route('saldo-mitra.bayar-tagihan', $t), $isi + ['jumlah' => $n]);
        $pakai($lain, 200001)->assertSessionHas('error');
        $pakai($orang, 1000)->assertSessionHas('error'); // saldo milik mitra lain
        $kunci = ['kunci_kirim' => (string) Str::uuid()];
        $pakai($lain, 150000, $kunci)->assertSessionHas('success');
        $pakai($lain, 150000, $kunci)->assertSessionHas('success');
        $this->assertSame('angsur', Penagihan::find($lain)->status);
        $this->cocok(50000);

        // tidak dikirim lagi sebagai uang masuk
        $b = Pembayaran::where('metode', 'saldo')->firstOrFail();
        $this->assertCount(1, $this->api('uang-masuk')->json('data'));
        $this->api('uang-masuk/' . $b->id)->assertNotFound();
        $this->assertSame(1200000, $this->api('ringkasan')->json('data.uang_masuk.total'));
        $inv = $this->api('invoice/' . $lain)->json('data');
        $this->assertSame([150000, 150000, 350000], [$inv['terbayar'], $inv['dibayar_dari_saldo'], $inv['sisa']]);

        $this->admin()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('Dari saldo');
        // batal: saldo kembali
        $this->su()->delete(route('pembayaran-admin.destroy', $b->id), ['alasan_batal' => 'salah tagihan'])->assertSessionHas('success');
        $this->assertSame('baru', Penagihan::find($lain)->status);
        $this->cocok(200000);
        $this->assertSame($s->id, SaldoMitra::first()->id);
    }

    public function test_pencairan_disetujui_superadmin_dan_hanya_tanggal_25_sampai_30(): void
    {
        $s = $this->bersaldo();
        $this->ajukan($s, 200001)->assertSessionHas('error');
        $this->ajukan($s, 150000, ['rekening_tujuan' => ''])->assertSessionHas('error');
        $this->ajukan($s, 150000)->assertSessionHas('success');
        $this->cocok(50000); // langsung dicadangkan
        $c = PencairanSaldo::firstOrFail();
        $this->assertSame('menunggu', $c->status);
        $this->cairkan($c)->assertSessionHas('error'); // belum disetujui
        $this->admin()->post(route('saldo-mitra.setujui', $c->id))->assertForbidden();
        $this->su()->post(route('saldo-mitra.setujui', $c->id))->assertSessionHas('success');
        $this->assertSame([], $this->api('uang-keluar')->json('data')); // disetujui belum berarti uangnya keluar

        $this->travelTo('2027-01-02 09:00:00');
        $this->cairkan($c)->assertSessionHas('error');
        $this->cairkan($c, ['tanggal_bayar' => '2026-12-31'])->assertSessionHas('error');
        $this->cairkan($c, ['tanggal_bayar' => '2026-12-24'])->assertSessionHas('error');
        $this->cairkan($c, ['tanggal_bayar' => '2026-12-30', 'rekening_sumber_id' => ''])->assertSessionHas('error');
        $this->cairkan($c, ['tanggal_bayar' => '2026-12-30', 'bukti' => UploadedFile::fake()->image('b.jpg')])->assertSessionHas('success'); // dicatat belakangan
        $this->cairkan($c, ['tanggal_bayar' => '2026-12-30'])->assertSessionHas('error');
        $this->cocok(50000);

        $c->refresh();
        $this->assertSame(['dicairkan', '001234'], [$c->status, $c->rekening_tujuan]);
        $this->admin()->get(route('bukti.pencairan-saldo', $c->id))->assertOk();
        $this->masuk(self::MITRA, 'mitra')->get(route('bukti.pencairan-saldo', $c->id))->assertOk();
        $this->masuk(799, 'mitra')->get(route('bukti.pencairan-saldo', $c->id))->assertForbidden();
    }

    public function test_pencairan_di_uang_keluar_dan_pembatalannya(): void
    {
        $s = $this->bersaldo();
        $r = PencairanReimburse::create(['periode' => '2026-12', 'user_id' => 501, 'jumlah_reimburse' => 1, 'total' => 10000, 'metode' => 'transfer', 'rekening_sumber_id' => $this->rek->id,
            'status' => 'dicairkan', 'dicairkan_at' => now(), 'tanggal_bayar' => now(), 'rincian' => []]);
        $this->ajukan($s, 150000);
        $c = PencairanSaldo::first();
        $this->su()->post(route('saldo-mitra.setujui', $c->id));
        $this->cairkan($c)->assertSessionHas('success');

        // satu daftar untuk dua sumber, kursor tidak melewatkan atau mengulang
        $satu = $this->api('uang-keluar', ['per_halaman' => 1])->json();
        $dua = $this->api('uang-keluar', ['per_halaman' => 1, 'kursor' => $satu['kursor_berikut']])->json();
        $this->assertSame([$r->id, 'saldo-' . $c->id, null], [$satu['data'][0]['id'], $dua['data'][0]['id'], $dua['kursor_berikut']]);
        $d = $this->api('uang-keluar/saldo-' . $c->id)->assertOk()->json('data');
        $this->assertSame(['pencairan_saldo', 'dicairkan', 150000, '2026-12-26', 'CV Maju Jaya', '001234', 'BCA', []],
            [$d['jenis'], $d['status'], $d['total'], $d['tanggal_bayar'], $d['penerima']['nama'], $d['penerima']['rekening'], $d['rekening_sumber']['bank'], $d['perlu_dicek']]);
        $this->assertSame(array_keys($this->api('uang-keluar/' . $r->id)->json('data')), array_keys($d));
        $this->assertSame([], $this->api('uang-keluar', ['dari' => '2026-12-27'])->json('data'));
        $this->assertSame([2, 160000], [$this->api('ringkasan')->json('data.uang_keluar.jumlah'), $this->api('ringkasan')->json('data.uang_keluar.total')]);
        $this->api('uang-keluar/saldo-999')->assertNotFound();
        $this->api('invoice/saldo-1')->assertNotFound();

        $batal = fn (array $isi) => $this->admin()->post(route('saldo-mitra.batal', $c->id), $isi);
        $batal([])->assertSessionHas('error');
        $batal(['alasan' => 'salah rekening'])->assertSessionHas('success');
        $batal(['alasan' => 'lagi'])->assertSessionHas('error');
        $this->cocok(200000);
        $this->assertSame(['dibatalkan', 'salah rekening'], [$this->api('uang-keluar/saldo-' . $c->id)->json('data.status'), $this->api('uang-keluar/saldo-' . $c->id)->json('data.dibatalkan.alasan')]);
        $this->assertSame(10000, $this->api('ringkasan')->json('data.uang_keluar.total'));
    }

    public function test_transfer_kembali_kapan_saja_tetapi_tetap_disetujui(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $id = $this->tagihan();
        $this->bayar($id, 1200000, ['kelebihan_ke' => 'kembali'])->assertSessionHas('success')->assertRedirectContains('/saldo-mitra/');
        $s = SaldoMitra::firstOrFail();
        $b = Pembayaran::first();
        $this->admin()->get(route('saldo-mitra.show', ['saldo' => $s->id, 'kembali' => $b->id]))->assertOk()->assertSee('200000');

        $this->ajukan($s, 100000, ['jenis' => 'transfer_kembali'])->assertSessionHas('error'); // harus menyebut pembayaran asalnya
        $this->ajukan($s, 200000, ['jenis' => 'transfer_kembali', 'pembayaran_id' => $b->id, 'metode' => 'tunai'])->assertSessionHas('success');
        $c = PencairanSaldo::first();
        $this->su()->post(route('saldo-mitra.setujui', $c->id));
        $this->cairkan($c, ['kas_id' => null])->assertSessionHas('error');
        $this->cairkan($c, ['kas_id' => 1])->assertSessionHas('success');
        $this->cocok(0);
        $d = $this->api('uang-keluar')->json('data.0');
        $this->assertSame(['transfer_kembali', 'Cash Finance', null], [$d['jenis'], $d['kas_sumber']['nama'], $d['rekening_sumber']]);

        // pembayaran asalnya tidak bisa dibatalkan selama uangnya sudah dikembalikan
        $this->su()->delete(route('pembayaran-admin.destroy', $b->id), ['alasan_batal' => 'x'])->assertSessionHas('error');
        // kelebihan yang sama tidak bisa dikembalikan dua kali memakai saldo lain
        $this->bayar($id, 50000, ['kelebihan_ke' => 'saldo']);
        $this->ajukan($s, 50000, ['jenis' => 'transfer_kembali', 'pembayaran_id' => $b->id])->assertSessionHas('error');
        $this->cocok(50000);
    }

    public function test_tolak_dan_batal_mengembalikan_saldo(): void
    {
        $s = $this->bersaldo();
        $this->ajukan($s, 200000);
        $c = PencairanSaldo::first();
        $this->su()->post(route('saldo-mitra.tolak', $c->id))->assertSessionHas('error'); // alasan wajib
        $this->su()->post(route('saldo-mitra.tolak', $c->id), ['catatan' => 'belum perlu'])->assertSessionHas('success');
        $this->cocok(200000);
        $this->su()->post(route('saldo-mitra.setujui', $c->id))->assertSessionHas('error');

        // batal pembayaran asal: saldo ditarik, ditolak bila sudah terpakai
        $b = Pembayaran::first();
        $this->ajukan($s, 100000);
        $this->su()->delete(route('pembayaran-admin.destroy', $b->id), ['alasan_batal' => 'x'])->assertSessionHas('error');
        $this->assertSame('manual', $b->fresh()->status);
        $this->admin()->post(route('saldo-mitra.batal', PencairanSaldo::latest('id')->first()->id), ['alasan' => 'x'])->assertSessionHas('success');
        $this->su()->delete(route('pembayaran-admin.destroy', $b->id), ['alasan_batal' => 'x'])->assertSessionHas('success');
        $this->cocok(0);
        $this->assertSame([], $this->api('uang-keluar')->json('data')); // tidak pernah dicairkan
    }

    public function test_edit_pembayaran_berkelebihan_dan_pembayaran_dari_saldo_ditolak(): void
    {
        PengaturanTagihan::simpan(['pembayaran_perlu_persetujuan' => '1']);
        $this->bersaldo();
        $this->admin()->post(route('saldo-mitra.bayar-tagihan', $this->tagihan(500000)), ['jumlah' => 50000]);
        $isi = ['tanggal_bayar' => now()->toDateString(), 'metode' => 'transfer', 'bank_id' => $this->rek->id, 'alasan' => 'x'];
        [$b, $dariSaldo] = Pembayaran::orderBy('id')->get()->all();
        $edit = fn ($p, $n) => $this->su()->post(route('pengajuan-pembayaran.edit', $p->id), $isi + ['jumlah_dibayar' => $n]);
        $edit($b, 900000)->assertSessionHas('error');
        $edit($dariSaldo, 40000)->assertSessionHas('error');
        $this->cocok(150000);
    }

    public function test_mitra_tidak_terdaftar(): void
    {
        $luar = DB::table('mitra_luar')->insertGetId(['nama' => 'Pak Budi', 'created_at' => now(), 'updated_at' => now()]);
        $id = $this->tagihan(100000, ['customer_id' => null, 'mitra_luar_id' => $luar, 'pelanggan_nama' => null, 'pelanggan_mitra_id' => null]);
        $this->admin()->post(route('mitra-luar.bayar', $id), ['jumlah_dibayar' => 130000, 'tanggal_bayar' => now()->toDateString(), 'metode' => 'tunai', 'kas_id' => 1, 'kelebihan_ke' => 'saldo'])
            ->assertSessionHas('success');
        $s = SaldoMitra::firstOrFail();
        $this->assertSame([$luar, null, 'Pak Budi'], [$s->mitra_luar_id, $s->customer_id, $s->nama]);
        $this->cocok(30000);
        $this->admin()->get(route('mitra-luar.show', $id))->assertOk()->assertSee('masuk saldo');
        $this->admin()->get(route('saldo-mitra.show', $s->id))->assertOk()->assertSee('Pak Budi');
    }

    public function test_tampilan_dan_portal_mitra(): void
    {
        $s = $this->bersaldo();
        $this->tagihan(500000);
        $this->ajukan($s, 50000);
        $this->admin()->get(route('saldo-mitra.index'))->assertOk()->assertSee('CV Maju Jaya')->assertSee(formatRupiah(150000));
        $this->su()->get(route('saldo-mitra.show', $s->id))->assertOk()->assertSee('Setujui')->assertSee('menunggu persetujuan', false);
        $this->admin()->get(route('saldo-mitra.show', $s->id))->assertOk()->assertDontSee(route('saldo-mitra.setujui', PencairanSaldo::first()->id));
        $this->admin()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('Bayar dari saldo')->assertSee('masuk saldo');
        $this->admin()->get(route('pembayaran-admin.index'))->assertOk();
        $this->masuk(self::MITRA, 'mitra')->get(route('penagihan-mitra.index'))->assertOk()->assertSee('Saldo Anda')->assertSee(formatRupiah(150000));
        $this->masuk(799, 'mitra')->get(route('penagihan-mitra.index'))->assertOk()->assertDontSee(formatRupiah(150000));
        $this->masuk(self::MITRA, 'mitra')->get(route('saldo-mitra.index'))->assertRedirect();
        $this->masuk(3, 'operator')->get(route('saldo-mitra.show', $s->id))->assertRedirect();
    }

    public function test_izin_penagihan_saja_hanya_melihat_mitra_tidak_terdaftar(): void
    {
        $s = $this->bersaldo();
        \App\Models\Peran::create(['kode' => 'uji_tagih', 'nama' => 'Uji', 'portal' => 'admin', 'izin' => ['penagihan']]);
        $luar = SaldoMitra::create(['mitra_luar_id' => 77, 'nama' => 'Pak Budi']);
        $this->masuk(8, 'uji_tagih')->get(route('saldo-mitra.index'))->assertOk()->assertSee('Pak Budi')->assertDontSee('CV Maju Jaya');
        $this->get(route('saldo-mitra.show', $luar->id))->assertOk();
        $this->get(route('saldo-mitra.show', $s->id))->assertForbidden();
        $this->post(route('saldo-mitra.ajukan', $s->id))->assertForbidden();
        $this->post(route('saldo-mitra.pindahkan', Pembayaran::first()->id))->assertForbidden();
        $this->post(route('saldo-mitra.bayar-tagihan', Penagihan::first()->id))->assertForbidden();
    }

    public function test_pencarian_menemukan_nominal_penuh_yang_diterima(): void
    {
        $this->bersaldo();
        $this->admin()->getJson('/cari?q=1200000')->assertOk()->assertSee(formatRupiah(1200000));
        $this->admin()->getJson('/cari?q=1000000')->assertOk()->assertSee(formatRupiah(1200000));
    }

    public function test_saklar_hanya_diubah_superadmin(): void
    {
        $kirim = fn () => $this->put(route('pengaturan-umum.update'), ['saldo_mitra' => '0']);
        $this->masuk(9, 'owner');
        $kirim();
        $this->assertSame('1', (string) PengaturanTagihan::get('saldo_mitra'));
        $this->su();
        $kirim()->assertSessionHas('success');
        $this->assertSame('0', (string) PengaturanTagihan::get('saldo_mitra'));
    }
}

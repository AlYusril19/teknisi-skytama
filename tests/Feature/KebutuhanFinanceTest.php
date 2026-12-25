<?php

namespace Tests\Feature;

use App\Models\KlienIntegrasi;
use App\Models\LaporanKerja;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\PencairanReimburse;
use App\Models\Penjualan;
use App\Models\Reimburse;
use App\Models\RekeningBank;
use App\Models\RekeningUser;
use App\Models\Tagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * docs/KEBUTUHAN-WEB-FINANCE.md T1-T10: uang yang dibaca web finance tidak hilang, tidak ganda, punya rekening / kas
 * dan tanggal yang benar, perubahannya terlihat, dan buktinya tidak terbuka untuk umum.
 */
class KebutuhanFinanceTest extends TestCase
{
    use RefreshDatabase;

    private const MITRA = 701;
    private const CUSTOMER = 91;
    private const NON_MITRA = 92;

    private RekeningBank $rek;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->palsukanApi([
            '/api/get-customer' => Http::response([
                ['id' => self::CUSTOMER, 'mitra_id' => self::MITRA, 'nama' => 'CV Maju Jaya', 'hp' => '0811'],
                ['id' => self::NON_MITRA, 'mitra_id' => null, 'nama' => 'Toko Alfa', 'hp' => '0822'],
            ]),
            '/api/get-penjualan-mitra/' => Http::response([$this->jual(13, 150000)]),
            '/api/get-penjualan-by-ids' => Http::response([$this->jual(13, 150000)]),
        ]);
        $this->rek = RekeningBank::create(['nama_bank' => 'BCA', 'nomor_rekening' => '1234567890', 'atas_nama' => 'PT Uji', 'aktif' => true]);
    }

    private function jual(int $id, int $total): array
    {
        return ['id' => $id, 'total_harga' => $total, 'tanggal_penjualan' => now()->toDateString(), 'penjualan_barang' => []];
    }

    private function su(): static
    {
        return $this->masuk(1, 'superadmin', 'Super');
    }

    private function laporan(int $customer = self::CUSTOMER, int $biaya = 300000): LaporanKerja
    {
        $lap = LaporanKerja::create([
            'user_id' => 501, 'tanggal_kegiatan' => now()->toDateString(), 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'mitra', 'keterangan_kegiatan' => 'uji', 'alamat_kegiatan' => 'Jl', 'status' => 'selesai', 'customer_id' => $customer,
        ]);
        Tagihan::create(['laporan_id' => $lap->id, 'nama_biaya' => 'Biaya Kerja', 'total_biaya' => $biaya]);

        return $lap;
    }

    private function buatTagihan(int $customer = self::CUSTOMER)
    {
        return $this->su()->post(route('penagihan-admin.store'), ['customer_id' => $customer, 'bulan' => now()->month, 'tahun' => now()->year,
            'tanggal_tagihan' => now()->toDateString(), 'keterangan' => 'Tagihan uji']);
    }

    private function bayar(int $penagihan, array $isi = [])
    {
        return $this->su()->from(route('penagihan-admin.show', self::CUSTOMER))->post(route('pembayaran-admin.store'), $isi + [
            'penagihan_id' => $penagihan, 'jumlah_dibayar' => 200000, 'tanggal_bayar' => now()->toDateString(), 'metode' => 'transfer', 'bank_id' => $this->rek->id,
            'bukti_bayar' => UploadedFile::fake()->image('tf.jpg'),
        ]);
    }

    private function api(string $uri, array $query = [])
    {
        static $token = null;
        if (! KlienIntegrasi::exists()) {
            $token = KlienIntegrasi::create(['nama' => 'Web Finance', 'aktif' => true])->createToken('finance-v1', [KlienIntegrasi::KEMAMPUAN])->plainTextToken;
        }

        return $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/finance/v1/' . $uri . ($query ? '?' . http_build_query($query) : ''));
    }

    // ---------------------------------------------------------------- T1

    public function test_t1_hapus_tagihan_menjadi_batal_dan_isinya_bisa_ditagih_ulang(): void
    {
        $lap = $this->laporan();
        $this->buatTagihan()->assertSessionHas('success');
        $p = Penagihan::firstOrFail();
        $this->bayar($p->id)->assertSessionHas('success');
        $b = Pembayaran::firstOrFail();

        $this->su()->delete(route('penagihan-admin.destroy', $p->id))->assertSessionHas('error'); // masih ada pembayaran
        $this->su()->delete(route('pembayaran-admin.destroy', $b->id), ['alasan_batal' => 'salah catat'])->assertSessionHas('success');
        $this->travel(1)->hours();
        $sejak = now()->subMinute()->toIso8601String();
        $this->su()->delete(route('penagihan-admin.destroy', $p->id), ['alasan_batal' => 'salah periode'])->assertSessionHas('success');

        // uang yang dibatalkan & invoicenya tetap ada di API
        $masuk = $this->api('uang-masuk/' . $b->id)->assertOk()->json('data');
        $this->assertSame(['dibatalkan', $p->nomorInvoice(), 'CV Maju Jaya'], [$masuk['status'], $masuk['invoice']['nomor'], $masuk['pelanggan']['nama']]);
        $inv = $this->api('invoice/' . $p->id)->assertOk()->json('data');
        $this->assertSame(['dibatalkan', 450000, 0, 'salah periode', 1], [$inv['status'], $inv['total_tagihan'], $inv['sisa'], $inv['dibatalkan']['alasan'], $inv['dibatalkan']['oleh_id']]);
        $this->assertSame([$p->id], array_column($this->api('invoice', ['diubah_sejak' => $sejak])->json('data'), 'id'));
        $this->assertSame([0, 0], [$this->api('ringkasan')->json('data.invoice.jumlah'), $this->api('ringkasan')->json('data.invoice.total_tagihan')]);

        // tidak tampil lagi sebagai tagihan, tetapi halaman yang memuat pembayaran batalnya tetap terbuka
        $this->assertSame(0, Penagihan::count());
        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee(formatRupiah(450000));
        $this->su()->get(route('pembayaran-admin.index'))->assertOk();
        $this->su()->get(route('penagihan-show.index', $p->id))->assertOk()->assertSee('Dibatalkan')->assertSee('salah periode');

        // laporan & barang ditagih ulang
        $this->assertNull($lap->fresh()->penagihan_id);
        $this->assertSame(0, Penjualan::count());
        $this->buatTagihan()->assertSessionHas('success');
        $baru = Penagihan::firstOrFail();
        $this->assertNotSame($p->id, $baru->id);
        $this->assertSame(450000.0, $baru->load('laporan_kerja.tagihan', 'penjualan')->totalNominal());
    }

    public function test_t1_hapus_tagihan_mitra_tidak_terdaftar_juga_menjadi_batal(): void
    {
        $luar = DB::table('mitra_luar')->insertGetId(['nama' => 'Pak Budi', 'created_at' => now(), 'updated_at' => now()]);
        $lap = $this->laporan();
        $lap->forceFill(['customer_id' => null, 'mitra_luar_id' => $luar])->save();
        $this->su()->post(route('mitra-luar.terbitkan', $lap->id))->assertSessionHas('success');
        $p = Penagihan::firstOrFail();
        $this->su()->delete(route('mitra-luar.hapus', $p->id), ['alasan_batal' => 'dobel'])->assertSessionHas('success');

        $this->assertNull($lap->fresh()->penagihan_id);
        $inv = $this->api('invoice/' . $p->id)->assertOk()->json('data');
        $this->assertSame(['dibatalkan', 300000, 'Pak Budi'], [$inv['status'], $inv['total_tagihan'], $inv['pelanggan']['nama']]);
        $this->su()->get(route('mitra-luar.show', $p->id))->assertOk()->assertSee('Dibatalkan')->assertDontSee('Catat pembayaran');
        $this->su()->post(route('mitra-luar.bayar', $p->id), ['jumlah_dibayar' => 1000, 'tanggal_bayar' => now()->toDateString(), 'metode' => 'transfer', 'bank_id' => $this->rek->id])->assertNotFound();
    }

    // ---------------------------------------------------------------- T3

    public function test_t3_kiriman_yang_sama_hanya_tercatat_sekali(): void
    {
        $this->laporan();
        $this->buatTagihan();
        $id = Penagihan::firstOrFail()->id;

        $kunci = (string) Str::uuid();
        $this->bayar($id, ['kunci_kirim' => $kunci])->assertSessionHas('success');
        $this->bayar($id, ['kunci_kirim' => $kunci])->assertSessionHas('success');
        $this->assertSame(1, Pembayaran::count());
        // kunci sama dengan isi berbeda bukan kiriman ulang: ditolak, tidak dianggap berhasil
        $this->bayar($id, ['kunci_kirim' => $kunci, 'jumlah_dibayar' => 50000])->assertSessionHas('error');
        $this->bayar($id, ['kunci_kirim' => 'bukan-uuid'])->assertSessionHasErrors('kunci_kirim');
        $this->assertSame(1, Pembayaran::count());

        $foto = fn () => ['foto' => UploadedFile::fake()->image('b.jpg')];
        $kirim = fn (string $k, int $n) => $this->masuk(self::MITRA, 'mitra')->post(route('pembayaran-mitra.store'), $foto() + ['penagihan_id' => $id,
            'jumlah_dibayar' => $n, 'tanggal_bayar' => now()->toDateString(), 'metode' => 'transfer', 'bank_id' => $this->rek->id, 'kunci_kirim' => $k]);
        $k2 = (string) Str::uuid();
        $kirim($k2, 250000)->assertSessionHas('success');
        $kirim($k2, 250000)->assertSessionHas('success'); // sisa sudah 0: tetap dikenali sebagai kiriman ulang
        $this->assertSame(2, Pembayaran::count());
        $kirim((string) Str::uuid(), 1000)->assertSessionHas('error', 'pembayaran melebihi tagihan');
        $this->assertSame(2, Pembayaran::count());

        foreach ([route('penagihan-admin.show', self::CUSTOMER), route('pembayaran-admin.index')] as $url) {
            $this->su()->get($url)->assertOk();
        }
    }

    public function test_t3_sisa_dan_status_dihitung_dari_data_terkunci(): void
    {
        $this->laporan();
        $this->buatTagihan();
        $id = Penagihan::firstOrFail()->id;
        $sql = [];
        DB::listen(function ($q) use (&$sql) { $sql[] = $q->sql; });
        $adaKunci = function (string $tabel) use (&$sql) {
            $hasil = collect($sql)->contains(fn ($s) => str_contains($s, "from `$tabel`") && str_contains($s, 'for update'));
            $sql = [];

            return $hasil;
        };
        $this->bayar($id)->assertSessionHas('success');
        $this->assertTrue($adaKunci('penagihan'));

        $pending = Pembayaran::create(['penagihan_id' => $id, 'customer_id' => self::CUSTOMER, 'tanggal_bayar' => now()->toDateString(),
            'jumlah_dibayar' => 1000, 'status' => 'pending', 'metode' => 'transfer', 'bank_id' => $this->rek->id]);
        $sql = [];
        $this->su()->put(route('pembayaran-admin.update', $pending->id), ['action' => 'accept'])->assertSessionHas('success');
        $this->assertTrue($adaKunci('pembayaran'));
        // salinan lama (halaman kedua) tidak bisa mengonfirmasi / membatalkan lagi
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        \App\Services\PembayaranTagihan::konfirmasi($pending);
    }

    public function test_t3_gudang_mati_tidak_meninggalkan_tagihan(): void
    {
        $lap = $this->laporan();
        foreach ([
            'galat' => fn () => Http::response('<html>500</html>', 500),
            'token ditolak' => fn () => Http::response(['message' => 'Unauthenticated.'], 401),
            'tidak terhubung' => fn () => throw new \Illuminate\Http\Client\ConnectionException('mati'),
            'isi tidak dikenal' => fn () => Http::response([['id' => 5]]),
        ] as $nama => $respons) {
            $this->palsukanApi(['/api/get-penjualan-mitra/' => $respons]);
            $this->buatTagihan()->assertSessionHas('error');
            $this->assertSame(0, Penagihan::withTrashed()->count(), $nama);
            $this->assertNull($lap->fresh()->penagihan_id, $nama);
            $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('Data barang dari web gudang tidak bisa dibaca');
        }

        // barang yang semuanya sudah ditagih tidak menghasilkan invoice kosong
        $this->palsukanApi(['/api/get-penjualan-mitra/' => Http::response([$this->jual(13, 150000)])]);
        $this->buatTagihan()->assertSessionHas('success');
        $this->buatTagihan()->assertSessionHas('error', 'Tidak ada data tagihan');
        $this->assertSame(1, Penagihan::count());
        $this->expectException(\Illuminate\Database\QueryException::class); // pengaman terakhir di database
        Penjualan::create(['penjualan_id' => 13, 'penagihan_id' => Penagihan::first()->id, 'total_biaya' => 1, 'tanggal_penjualan' => now()]);
    }

    // ---------------------------------------------------------------- T4

    public function test_t4_barang_customer_non_mitra_ditagih_di_gudang(): void
    {
        $lap = $this->laporan(self::NON_MITRA);
        $this->su()->get(route('penagihan-admin.show', self::NON_MITRA))->assertOk()
            ->assertSee('Barang ditagih di web gudang')->assertDontSee(formatRupiah(150000));
        $this->buatTagihan(self::NON_MITRA)->assertSessionHas('success');
        $this->assertSame([0, 1], [Penjualan::count(), Penagihan::count()]);
        $this->assertNotNull($lap->fresh()->penagihan_id);
        $this->buatTagihan(self::NON_MITRA)->assertSessionHas('error', 'Tidak ada data tagihan'); // hanya barang = tidak ada yang ditagih

        // mitra tidak berubah
        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()
            ->assertDontSee('Barang ditagih di web gudang')->assertSee(formatRupiah(150000));
        $this->buatTagihan()->assertSessionHas('success');
        $this->assertSame(1, Penjualan::count());
    }

    /** Tahap B: customer yang sudah membayar di gudang lalu dijadikan mitra. Respons tanpa ditagih_gudang diuji test lain. */
    public function test_t4_penjualan_yang_sudah_dibayar_di_gudang_tidak_ditagih(): void
    {
        $this->palsukanApi(['/api/get-penjualan-mitra/' => Http::response([
            $this->jual(13, 150000) + ['ditagih_gudang' => false], $this->jual(14, 270000) + ['ditagih_gudang' => true],
        ]), '/api/get-penjualan-by-ids' => Http::response([$this->jual(13, 150000), $this->jual(14, 270000)])]);
        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()
            ->assertSee('1 pembelian tidak ditampilkan')->assertSee(formatRupiah(150000))->assertDontSee(formatRupiah(270000));
        $this->masuk(self::MITRA, 'mitra')->get(route('coming-soon.index'))->assertOk()
            ->assertSee(formatRupiah(150000))->assertDontSee(formatRupiah(270000));
        $this->su();
        $this->buatTagihan()->assertSessionHas('success');
        $this->assertSame(['13'], Penjualan::pluck('penjualan_id')->map(fn ($id) => (string) $id)->all());

        // tinggal penjualan milik gudang: tidak ada yang ditagih
        $this->buatTagihan()->assertSessionHas('error', 'Tidak ada data tagihan');
        $this->assertSame(1, Penagihan::count());
    }

    // ---------------------------------------------------------------- T2 & T6

    private function kas(string $nama = 'Cash Finance'): int
    {
        return (int) DB::table('kas_tunai')->where('nama', $nama)->value('id');
    }

    private function tagihan(int $nominal = 500000, int $customer = self::CUSTOMER): int
    {
        $id = DB::table('penagihan')->insertGetId(['customer_id' => $customer, 'user_id' => 1, 'tanggal_tagihan' => now()->toDateString(),
            'status' => 'baru', 'keterangan' => 'Tagihan uji', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('penjualan')->insert(['penjualan_id' => 'PJ-' . $id, 'penagihan_id' => $id, 'total_biaya' => $nominal,
            'tanggal_penjualan' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function pending(int $penagihan, array $isi): Pembayaran
    {
        return Pembayaran::create($isi + ['penagihan_id' => $penagihan, 'customer_id' => self::CUSTOMER, 'tanggal_bayar' => now()->toDateString(),
            'jumlah_dibayar' => 1000, 'status' => 'pending']);
    }

    private function cairkan(array $isi = [])
    {
        $r = Reimburse::create(['laporan_id' => null, 'user_id' => '501', 'jenis' => 'bbm', 'nominal' => 50000, 'tanggal_beli' => now()->toDateString(),
            'status' => 'disetujui', 'nominal_disetujui' => 50000, 'diproses_pada' => now()]);
        RekeningUser::firstOrCreate(['user_id' => 501], ['nama_bank' => 'BRI', 'nomor_rekening' => '001201', 'atas_nama' => 'Budi', 'diubah_at' => now()->subWeek()]);
        $ids = Reimburse::where('status', 'disetujui')->whereNull('pencairan_id')->pluck('id')->all();

        return $this->su()->from(route('pencairan-reimburse.index'))->post(route('pencairan-reimburse.cairkan'), $isi + ['user_id' => 501,
            'periode' => now()->format('Y-m'), 'reimburse_ids' => $ids, 'metode' => 'transfer', 'rekening_sumber_id' => $this->rek->id, 'tanggal_bayar' => now()->toDateString()]);
    }

    public function test_t2_pembayaran_baru_wajib_punya_rekening_atau_kas(): void
    {
        $this->assertSame(['Cash Finance', 'Kas Brankas'], DB::table('kas_tunai')->orderBy('urutan')->pluck('nama')->all());
        $id = $this->tagihan();
        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('Kas Brankas');

        $this->bayar($id, ['metode' => ''])->assertSessionHasErrors('metode');
        $this->bayar($id, ['bank_id' => ''])->assertSessionHasErrors('bank_id');
        $this->bayar($id, ['metode' => 'tunai'])->assertSessionHasErrors('kas_id');
        $this->bayar($id, ['metode' => 'tunai', 'kas_id' => 999])->assertSessionHasErrors('kas_id');
        $this->assertSame(0, Pembayaran::count());

        $this->bayar($id, ['metode' => 'tunai', 'kas_id' => $this->kas(), 'jumlah_dibayar' => 1000])->assertSessionHas('success');
        $this->bayar($id, ['kas_id' => $this->kas(), 'jumlah_dibayar' => 2000])->assertSessionHas('success');
        [$tunai, $transfer] = Pembayaran::orderBy('id')->get()->all();
        $this->assertSame([null, $this->kas()], [$tunai->bank_id, (int) $tunai->kas_id]);
        $this->assertSame([$this->rek->id, null], [(int) $transfer->bank_id, $transfer->kas_id]);

        $kasApi = $this->api('kas')->assertOk()->json('data');
        $this->assertSame([[$this->kas(), 'Cash Finance', true]], [array_values(array_intersect_key($kasApi[0], array_flip(['id', 'nama', 'aktif'])))]);
        $t = $this->api('uang-masuk/' . $tunai->id)->json('data');
        $this->assertSame([null, ['id' => $this->kas(), 'nama' => 'Cash Finance']], [$t['rekening_tujuan'], $t['kas_tujuan']]);
        $this->assertNull($this->api('uang-masuk/' . $transfer->id)->json('data.kas_tujuan'));
        $ring = $this->api('ringkasan')->json('data.uang_masuk');
        $this->assertSame([['kas_id' => $this->kas(), 'kas' => 'Cash Finance', 'jumlah' => 1, 'total' => 1000]], $ring['per_kas']);
        $this->assertSame(3000, array_sum(array_column($ring['per_rekening'], 'total'))); // arti field lama tetap

        // nama kas urusan dalam: tampil ke admin, tidak ke mitra
        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertSee('Tunai · Cash Finance');
        $this->masuk(self::MITRA, 'mitra')->get(route('pembayaran-mitra.show', $id))->assertOk()->assertDontSee('Cash Finance');
    }

    public function test_t2_mitra_tidak_terdaftar_wajib_punya_rekening_atau_kas(): void
    {
        $luar = DB::table('mitra_luar')->insertGetId(['nama' => 'Pak Budi', 'created_at' => now(), 'updated_at' => now()]);
        $id = $this->tagihan();
        DB::table('penagihan')->where('id', $id)->update(['customer_id' => null, 'mitra_luar_id' => $luar]);
        $bayar = fn (array $isi) => $this->su()->post(route('mitra-luar.bayar', $id), $isi + ['jumlah_dibayar' => 1000, 'tanggal_bayar' => now()->toDateString()]);
        $bayar(['metode' => 'tunai'])->assertSessionHasErrors('kas_id');
        $this->rek->update(['aktif' => false]);
        $bayar(['metode' => 'transfer'])->assertSessionHasErrors('bank_id'); // tanpa rekening aktif pun tidak boleh kosong
        $bayar(['metode' => 'tunai', 'kas_id' => $this->kas('Kas Brankas')])->assertSessionHas('success');
        $this->assertSame($this->kas('Kas Brankas'), (int) Pembayaran::first()->kas_id);
        $this->su()->get(route('mitra-luar.show', $id))->assertOk()->assertSee('Tunai · Kas Brankas');
    }

    public function test_t2_konfirmasi_kiriman_mitra_melengkapi_rekening_atau_kas(): void
    {
        $id = $this->tagihan();
        $terima = fn (Pembayaran $b, array $isi = []) => $this->su()->from(route('penagihan-admin.show', self::CUSTOMER))
            ->put(route('pembayaran-admin.update', $b->id), $isi + ['action' => 'accept']);

        $tunai = $this->pending($id, ['metode' => 'tunai']);
        $terima($tunai)->assertSessionHas('error', 'Pilih kas penerima uang tunai.');
        $terima($tunai, ['kas_id' => $this->kas()])->assertSessionHas('success');
        $this->assertSame(['transfer', 'tunai', $this->kas()], [$tunai->fresh()->status, $tunai->fresh()->metode, (int) $tunai->fresh()->kas_id]);

        $tanpaRekening = $this->pending($id, ['metode' => 'transfer']);
        $terima($tanpaRekening)->assertSessionHas('error', 'Pilih rekening tujuan transfer.');
        $terima($tanpaRekening, ['bank_id' => $this->rek->id])->assertSessionHas('success');
        $this->assertSame($this->rek->id, (int) $tanpaRekening->fresh()->bank_id);

        $lama = $this->pending($id, []); // kiriman lama tanpa cara bayar
        $terima($lama)->assertSessionHas('error', 'Pilih cara pembayaran.');
        $terima($lama, ['metode' => 'tunai', 'kas_id' => $this->kas()])->assertSessionHas('success');

        $lengkap = $this->pending($id, ['metode' => 'transfer', 'bank_id' => $this->rek->id]);
        $terima($lengkap, ['kas_id' => $this->kas()])->assertSessionHas('success');
        $this->assertNull($lengkap->fresh()->kas_id);
        foreach ($this->api('uang-masuk')->json('data') as $b) {
            $this->assertTrue($b['rekening_tujuan'] !== null || $b['kas_tujuan'] !== null);
        }
    }

    public function test_t2_edit_pembayaran_tidak_mengosongkan_rekening_atau_kas(): void
    {
        \App\Services\PengaturanTagihan::simpan(['pembayaran_perlu_persetujuan' => '1']);
        $id = $this->tagihan();
        $this->bayar($id, ['jumlah_dibayar' => 1000])->assertSessionHas('success');
        $b = Pembayaran::firstOrFail();
        $edit = fn (array $isi) => $this->su()->post(route('pengajuan-pembayaran.edit', $b->id), $isi + ['jumlah_dibayar' => 1000,
            'tanggal_bayar' => now()->toDateString(), 'metode' => 'transfer', 'bank_id' => $this->rek->id, 'alasan' => 'koreksi']);
        $edit(['metode' => ''])->assertSessionHas('error', 'Pilih cara pembayaran.');
        $edit(['bank_id' => ''])->assertSessionHas('error', 'Pilih rekening tujuan transfer.');
        $edit(['metode' => 'tunai'])->assertSessionHas('error', 'Pilih kas penerima uang tunai.');
        $edit(['metode' => 'tunai', 'kas_id' => $this->kas()])->assertSessionHas('success');
        $this->assertSame(['tunai', null, $this->kas()], [$b->fresh()->metode, $b->fresh()->bank_id, (int) $b->fresh()->kas_id]);
        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('Kas penerima');

        // data lama tanpa kas tetap bisa dikoreksi nominalnya
        $lama = $this->pending($id, ['status' => 'manual', 'metode' => 'tunai']);
        $this->su()->post(route('pengajuan-pembayaran.edit', $lama->id), ['jumlah_dibayar' => 1500, 'tanggal_bayar' => now()->toDateString(),
            'metode' => 'tunai', 'alasan' => 'koreksi'])->assertSessionHas('success');
        $this->assertSame([1500, null], [(int) $lama->fresh()->jumlah_dibayar, $lama->fresh()->kas_id]);
        \App\Services\PengaturanTagihan::resetCache();
    }

    public function test_t2_pencairan_wajib_punya_sumber(): void
    {
        $this->cairkan(['rekening_sumber_id' => ''])->assertSessionHasErrors('rekening_sumber_id');
        $this->cairkan(['metode' => 'tunai'])->assertSessionHasErrors('kas_id');
        $this->assertSame(0, PencairanReimburse::count());
        $this->su()->get(route('pencairan-reimburse.index'))->assertOk()->assertSee('Dari kas');
        $this->su()->get(route('reimburse-admin.teknisi.show', 501))->assertOk()->assertSee('Dari kas');

        $this->cairkan(['metode' => 'tunai', 'kas_id' => $this->kas('Kas Brankas')])->assertSessionHas('success');
        $this->cairkan(['kas_id' => $this->kas()])->assertSessionHas('success');
        $this->cairkan(['metode' => 'sudah_dibayar', 'catatan' => 'dibayar dulu', 'kas_id' => $this->kas()])->assertSessionHas('success');
        [$tunai, $transfer, $sudah] = $this->api('uang-keluar')->json('data');
        $this->assertSame([null, ['id' => $this->kas('Kas Brankas'), 'nama' => 'Kas Brankas']], [$tunai['rekening_sumber'], $tunai['kas_sumber']]);
        $this->assertSame([$this->rek->id, null], [$transfer['rekening_sumber']['id'], $transfer['kas_sumber']]);
        $this->assertSame([null, null], [$sudah['rekening_sumber'], $sudah['kas_sumber']]); // bukan uang keluar baru
        $ring = $this->api('ringkasan')->json('data.uang_keluar');
        $this->assertSame([['kas_id' => $this->kas('Kas Brankas'), 'kas' => 'Kas Brankas', 'jumlah' => 1, 'total' => PencairanReimburse::find($tunai['id'])->total + 0]],
            $ring['per_kas']);
        $this->su()->get(route('pencairan-reimburse.index'))->assertOk()->assertSee('dari Kas Brankas');

        // rekening yang dipakai mencairkan tidak boleh hilang dari riwayat
        $this->su()->delete(route('rekening-bank.destroy', $this->rek))->assertSessionHas('success');
        $this->assertFalse($this->rek->fresh()->aktif);
    }

    public function test_t6_uang_keluar_memakai_tanggal_bayar(): void
    {
        $this->travelTo('2027-01-02 09:00:00');
        $this->cairkan(['tanggal_bayar' => ''])->assertSessionHasErrors('tanggal_bayar');
        $this->cairkan(['tanggal_bayar' => '2027-01-03'])->assertSessionHasErrors('tanggal_bayar');
        $this->cairkan(['tanggal_bayar' => '2027-01-02', 'waktu_transfer' => '2026-12-31T20:00'])->assertSessionHasErrors('tanggal_bayar'); // bertentangan
        $this->cairkan(['tanggal_bayar' => '2026-12-31', 'waktu_transfer' => '2026-12-31T20:00'])->assertSessionHas('success');
        $baru = PencairanReimburse::firstOrFail();
        // data lama: tanggal waktu_transfer, atau dicairkan_at bila kosong
        $lama = fn (array $isi) => PencairanReimburse::create($isi + ['periode' => '2026-12', 'user_id' => 501, 'jumlah_reimburse' => 1, 'total' => 10000,
            'metode' => 'transfer', 'status' => 'dicairkan', 'dicairkan_at' => now(), 'rincian' => []])->id;
        $a = $lama(['waktu_transfer' => '2026-12-30 10:00:00']);
        $b = $lama([]);

        $data = collect($this->api('uang-keluar')->json('data'))->pluck('tanggal_bayar', 'id')->all();
        $this->assertSame([$baru->id => '2026-12-31', $a => '2026-12-30', $b => '2027-01-02'], $data);
        $des = ['dari' => '2026-12-01', 'sampai' => '2026-12-31'];
        $this->assertSame([$baru->id, $a], array_column($this->api('uang-keluar', $des)->json('data'), 'id'));
        $this->assertSame((int) $baru->total + 10000, $this->api('ringkasan', $des)->json('data.uang_keluar.total'));
        $this->assertSame(10000, $this->api('ringkasan', ['dari' => '2027-01-01', 'sampai' => '2027-01-31'])->json('data.uang_keluar.total'));
        $this->su()->get(route('pencairan-reimburse.index', ['periode' => '2027-01']))->assertOk()->assertSee('31 Des 2026');
    }

    public function test_t6_tanggal_bayar_tidak_boleh_setelah_hari_ini(): void
    {
        $id = $this->tagihan();
        $besok = now()->addDay()->toDateString();
        $this->bayar($id, ['tanggal_bayar' => $besok])->assertSessionHasErrors('tanggal_bayar');
        $this->masuk(self::MITRA, 'mitra')->post(route('pembayaran-mitra.store'), ['penagihan_id' => $id, 'jumlah_dibayar' => 1000, 'tanggal_bayar' => $besok,
            'metode' => 'transfer', 'bank_id' => $this->rek->id, 'foto' => UploadedFile::fake()->image('b.jpg')])->assertSessionHasErrors('tanggal_bayar');
        $this->assertSame(0, Pembayaran::count());
    }

    // ---------------------------------------------------------------- T5

    public function test_t5_perubahan_pembayaran_sah_terlihat_di_api(): void
    {
        \App\Services\PengaturanTagihan::simpan(['pembayaran_perlu_persetujuan' => '1']);
        DB::table('users')->insert(['id' => 1, 'name' => 'Super', 'email' => 's@uji.test', 'password' => 'x', 'role' => 'superadmin', 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        $id = $this->tagihan();
        $this->bayar($id, ['jumlah_dibayar' => 1000])->assertSessionHas('success');
        $b = Pembayaran::firstOrFail();
        $this->assertSame([], $this->api('uang-masuk/' . $b->id)->json('data.perubahan'));
        $isi = ['tanggal_bayar' => now()->toDateString(), 'metode' => 'tunai', 'kas_id' => $this->kas()];
        $this->masuk(2, 'admin', 'Andi')->post(route('pengajuan-pembayaran.edit', $b->id), $isi + ['jumlah_dibayar' => 2000, 'alasan' => 'salah ketik'])->assertSessionHas('success');
        $this->assertSame([], $this->api('uang-masuk/' . $b->id)->json('data.perubahan')); // belum disetujui = belum berubah
        $this->su()->post(route('pengajuan-pembayaran.setujui', \App\Models\PengajuanPembayaran::first()->id))->assertSessionHas('success');
        $this->masuk(2, 'admin', 'Andi')->post(route('pengajuan-pembayaran.edit', $b->id), $isi + ['jumlah_dibayar' => 9000, 'alasan' => 'ditolak'])->assertSessionHas('success');
        $this->su()->post(route('pengajuan-pembayaran.tolak', \App\Models\PengajuanPembayaran::latest('id')->first()->id), ['catatan' => 'tidak'])->assertSessionHas('success');

        foreach ([$this->api('uang-masuk/' . $b->id)->json('data'), $this->api('uang-masuk')->json('data.0')] as $d) {
            $this->assertCount(1, $d['perubahan']);
            $u = $d['perubahan'][0];
            $this->assertStringEndsWith('+07:00', $u['pada']);
            $this->assertSame(['Andi', 'Super', 'salah ketik'], [$u['oleh'], $u['disetujui_oleh'], $u['alasan']]);
            $this->assertEquals(['jumlah' => 1000, 'metode' => 'transfer', 'rekening_tujuan_id' => $this->rek->id, 'kas_tujuan_id' => null], $u['sebelum']);
            $this->assertEquals(['jumlah' => 2000, 'metode' => 'tunai', 'rekening_tujuan_id' => null, 'kas_tujuan_id' => $this->kas()], $u['sesudah']);
        }
        \App\Services\PengaturanTagihan::resetCache();
    }

    public function test_t5_alasan_batal_wajib_untuk_pembayaran_sah_walau_saklar_mati(): void
    {
        \App\Services\PengaturanTagihan::simpan(['pembayaran_perlu_persetujuan' => '0']);
        $id = $this->tagihan();
        $this->bayar($id, ['jumlah_dibayar' => 1000])->assertSessionHas('success');
        $sah = Pembayaran::firstOrFail();
        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('data-wajib-alasan="1"', false);
        $this->su()->delete(route('pembayaran-admin.destroy', $sah->id))->assertSessionHas('error', 'Alasan pembatalan wajib diisi.');
        $this->assertSame('manual', $sah->fresh()->status);
        $this->su()->delete(route('pembayaran-admin.destroy', $sah->id), ['alasan_batal' => 'salah'])->assertSessionHas('success');

        $menunggu = $this->pending($id, ['metode' => 'transfer']); // menolak kiriman mitra: alasan tetap opsional
        $this->su()->put(route('pembayaran-admin.update', $menunggu->id), ['action' => 'cancel'])->assertSessionHas('success');
        \App\Services\PengaturanTagihan::resetCache();
    }

    // ---------------------------------------------------------------- T7

    public function test_t7_perlu_dicek_dan_lebih_bayar(): void
    {
        $id = $this->tagihan(5000);
        $buat = fn (array $isi) => $this->pending($id, $isi + ['status' => 'manual', 'jumlah_dibayar' => 2000])->id;
        $harap = [
            $buat([]) => ['metode_tidak_dikenal'],
            $buat(['metode' => 'transfer']) => ['rekening_tujuan_kosong'],
            $buat(['metode' => 'tunai']) => ['kas_kosong'],
            $buat(['metode' => 'tunai', 'kas_id' => $this->kas()]) => [],
            $buat(['metode' => 'transfer', 'status' => 'pending']) => [], // belum menjadi uang
            $buat(['status' => 'cancel']) => [],
        ];
        $this->assertSame($harap, collect($this->api('uang-masuk')->json('data'))->pluck('perlu_dicek', 'id')->all());
        $inv = $this->api('invoice/' . $id)->json('data');
        $this->assertSame([0, 3000], [$inv['sisa'], $inv['lebih_bayar']]);

        $keluar = fn (array $isi) => PencairanReimburse::create($isi + ['periode' => '2026-12', 'user_id' => 501, 'jumlah_reimburse' => 1, 'total' => 10000,
            'metode' => 'transfer', 'status' => 'dicairkan', 'dicairkan_at' => now(), 'rincian' => []])->id;
        $harap = [
            $keluar([]) => ['sumber_kosong'],
            $keluar(['metode' => 'tunai']) => ['sumber_kosong'],
            $keluar(['rekening_sumber_id' => $this->rek->id]) => [],
            $keluar(['metode' => 'sudah_dibayar']) => [],
            $keluar(['status' => 'dibatalkan']) => [],
        ];
        $this->assertSame($harap, collect($this->api('uang-keluar')->json('data'))->pluck('perlu_dicek', 'id')->all());
    }

    public function test_t7_perintah_finance_cek_hanya_membaca(): void
    {
        $id = $this->tagihan(5000);
        $this->bayar($id, ['jumlah_dibayar' => 5000])->assertSessionHas('success');
        $this->artisan('finance:cek')->expectsOutputToContain('Tidak ada masalah')->assertSuccessful();

        // status tidak sesuai, lebih bayar, mirip ganda, dan kas kosong
        $this->pending($id, ['status' => 'manual', 'metode' => 'tunai', 'jumlah_dibayar' => 700]);
        $this->pending($id, ['status' => 'manual', 'metode' => 'tunai', 'jumlah_dibayar' => 700]);
        DB::table('penagihan')->where('id', $id)->update(['status' => 'baru']);
        $sebelum = [DB::table('penagihan')->get()->toJson(), DB::table('pembayaran')->get()->toJson()];
        $this->artisan('finance:cek', ['--dari' => now()->toDateString(), '--sampai' => now()->toDateString()])
            ->expectsOutputToContain('Status invoice tidak sesuai')
            ->expectsOutputToContain('Lebih bayar')
            ->expectsOutputToContain('Mirip ganda')
            ->expectsOutputToContain('kas_kosong: 2 baris')
            ->assertFailed();
        $this->assertSame($sebelum, [DB::table('penagihan')->get()->toJson(), DB::table('pembayaran')->get()->toJson()]);
        $this->artisan('finance:cek', ['--dari' => '24-12-2026'])->assertExitCode(2);
    }

    // ---------------------------------------------------------------- T8

    public function test_t8_detail_invoice_memperingatkan_barang_yang_berubah_di_gudang(): void
    {
        $id = $this->tagihan(1000); // PJ-.. bukan id gudang: dilewati
        $isi = fn (int $pj, int $total) => Penjualan::create(['penjualan_id' => $pj, 'penagihan_id' => $id, 'total_biaya' => $total, 'tanggal_penjualan' => now()]);
        $isi(13, 150000);
        $isi(14, 20000);
        $isi(15, 30000);
        $lihat = fn () => $this->su()->get(route('penagihan-show.index', $id))->assertOk();

        $this->palsukanApi(['/api/get-penjualan-by-ids' => Http::response([$this->jual(13, 150000), $this->jual(14, 20000), $this->jual(15, 30000)])]);
        $lihat()->assertDontSee('berbeda dengan web gudang')->assertDontSee('tidak bisa dibandingkan');

        $this->palsukanApi(['/api/get-penjualan-by-ids' => Http::response([$this->jual(13, 150000), $this->jual(14, 25000)])]);
        $lihat()->assertSee('berbeda dengan web gudang')->assertSee('#14')->assertSee(formatRupiah(25000))->assertSee('#15')->assertSee('sudah tidak ada')->assertDontSee('#13');
        $this->assertSame(4, Penjualan::count()); // hanya peringatan
        $this->masuk(self::MITRA, 'mitra')->get(route('penagihan-mitra.show', $id))->assertOk()->assertDontSee('berbeda dengan web gudang');

        $this->palsukanApi(['/api/get-penjualan-by-ids' => Http::response('<html>500</html>', 500)]);
        $lihat()->assertSee('tidak bisa dibandingkan')->assertDontSee('sudah tidak ada'); // gudang mati bukan berarti barang hilang
    }

    // ---------------------------------------------------------------- T9

    public function test_t9_nama_pelanggan_tersimpan_di_invoice(): void
    {
        $this->laporan();
        $this->buatTagihan()->assertSessionHas('success');
        $p = Penagihan::firstOrFail();
        $lama = $this->tagihan();
        \Illuminate\Support\Facades\Cache::flush();
        $this->assertSame(['jenis' => 'mitra', 'id' => self::CUSTOMER, 'mitra_id' => self::MITRA, 'nama' => 'CV Maju Jaya'], $this->api('invoice/' . $p->id)->json('data.pelanggan'));
        $this->assertNull($this->api('invoice/' . $lama)->json('data.pelanggan.nama'));
        \ApiResponse::get('/api/get-customer'); // data lama: dari cache
        $this->assertSame('CV Maju Jaya', $this->api('invoice/' . $lama)->json('data.pelanggan.nama'));
    }

    // ---------------------------------------------------------------- T10

    public function test_t10_bukti_bayar_hanya_dibuka_yang_berhak(): void
    {
        $id = $this->tagihan();
        $this->masuk(self::MITRA, 'mitra')->post(route('pembayaran-mitra.store'), ['penagihan_id' => $id, 'jumlah_dibayar' => 1000, 'tanggal_bayar' => now()->toDateString(),
            'metode' => 'transfer', 'bank_id' => $this->rek->id, 'foto' => UploadedFile::fake()->image('b.jpg')])->assertSessionHas('success');
        $b = Pembayaran::firstOrFail();
        Storage::disk('public')->assertMissing($b->bukti_bayar);
        Storage::disk('local')->assertExists($b->bukti_bayar);

        $url = route('bukti.pembayaran', $b->id);
        $this->masuk(self::MITRA, 'mitra')->get(route('pembayaran-mitra.show', $id))->assertOk()->assertSee($url)->assertDontSee('storage/bukti_bayar');
        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee($url)->assertDontSee('storage/bukti_bayar');
        $this->su()->get($url)->assertOk();
        $this->masuk(self::MITRA, 'mitra')->get($url)->assertOk();
        $this->masuk(799, 'mitra')->get($url)->assertForbidden();
        $this->masuk(501, 'staff')->get($url)->assertForbidden();
        $this->flushSession()->get($url)->assertRedirect();
        $this->get($this->api('uang-masuk/' . $b->id)->json('data.url_bukti'))->assertOk();

        // berkas lama di disk publik tetap terbuka
        $b->update(['bukti_bayar' => UploadedFile::fake()->image('lama.jpg')->store('bukti_bayar', 'public')]);
        $this->su()->get($url)->assertOk();
        $this->get($this->api('uang-masuk/' . $b->id)->json('data.url_bukti'))->assertOk();
        $b->update(['bukti_bayar' => 'bukti_bayar/hilang.jpg']);
        $this->su()->get($url)->assertNotFound();
    }

    public function test_bukti_transfer_dari_form_admin(): void
    {
        $id = $this->tagihan();
        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('name="bukti_bayar"', false);
        $this->bayar($id, ['jumlah_dibayar' => 1000, 'bukti_bayar' => UploadedFile::fake()->image('tf.jpg')])->assertSessionHas('success');
        $b = Pembayaran::firstOrFail();
        Storage::disk('local')->assertExists($b->bukti_bayar);
        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertSee(route('bukti.pembayaran', $b->id));

        // wajib untuk transfer; tunai tidak perlu dan tidak disimpan
        $this->bayar($id, ['jumlah_dibayar' => 1001, 'bukti_bayar' => null])->assertSessionHasErrors(['bukti_bayar' => 'Unggah bukti transfer.']);
        $this->bayar($id, ['jumlah_dibayar' => 1001, 'metode' => 'tunai', 'bank_id' => null, 'kas_id' => 1, 'bukti_bayar' => null])->assertSessionHas('success');
        $this->bayar($id, ['jumlah_dibayar' => 1002, 'metode' => 'tunai', 'bank_id' => null, 'kas_id' => 1, 'bukti_bayar' => UploadedFile::fake()->image('x.jpg')])->assertSessionHas('success');
        $this->assertSame(2, Pembayaran::whereNull('bukti_bayar')->count());

        // selain gambar / terlalu besar ditolak tanpa mencatat pembayaran
        $this->bayar($id, ['bukti_bayar' => UploadedFile::fake()->create('a.php', 5, 'text/x-php')])->assertSessionHasErrors('bukti_bayar');
        $this->bayar($id, ['bukti_bayar' => UploadedFile::fake()->image('b.jpg')->size(6000)])->assertSessionHasErrors('bukti_bayar');
        $this->assertSame(3, Pembayaran::count());
    }

    public function test_t10_bukti_pencairan_hanya_dibuka_yang_berhak(): void
    {
        $this->cairkan(['bukti' => UploadedFile::fake()->image('b.jpg')])->assertSessionHas('success');
        $c = PencairanReimburse::firstOrFail();
        Storage::disk('public')->assertMissing($c->bukti_transfer);
        Storage::disk('local')->assertExists($c->bukti_transfer);
        $url = route('bukti.pencairan', $c->id);
        $this->su()->get(route('pencairan-reimburse.index'))->assertOk()->assertSee($url);
        $this->su()->get($url)->assertOk();
        $this->masuk(502, 'staff')->get($url)->assertForbidden();
        $this->masuk(self::MITRA, 'mitra')->get($url)->assertForbidden();
        $this->get($this->api('uang-keluar/' . $c->id)->json('data.url_bukti'))->assertOk();
    }
}

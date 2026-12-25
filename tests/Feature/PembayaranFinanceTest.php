<?php

namespace Tests\Feature;

use App\Models\Pembayaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Integrasi finance tahap 2: uang masuk.
 * - hapus diganti batal (baris tetap ada + siapa / kapan / alasan), soft delete sebagai pengaman;
 * - status tagihan dari total pembayaran sah, status pembayaran lain tidak ditimpa "angsur";
 * - isian pengirim opsional (no. referensi, bank / rekening pengirim, jam transfer);
 * - konfirmasi tercatat (siapa / kapan) dan semua aksi masuk audit log.
 */
class PembayaranFinanceTest extends TestCase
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
        ])]);
    }

    private function tagihan(int $nominal = 500000): int
    {
        $id = DB::table('penagihan')->insertGetId([
            'customer_id' => self::CUSTOMER, 'user_id' => 1, 'tanggal_tagihan' => now()->toDateString(),
            'status' => 'baru', 'keterangan' => 'Tagihan uji', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('penjualan')->insert(['penjualan_id' => 'PJ-' . $id, 'penagihan_id' => $id, 'total_biaya' => $nominal,
            'tanggal_penjualan' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function su(): static
    {
        return $this->masuk(1, 'superadmin', 'Super');
    }

    private function mitra(): static
    {
        return $this->masuk(self::MITRA, 'mitra', 'Mitra Uji');
    }

    private function catatManual(int $penagihan, array $isi = [])
    {
        return $this->su()->from(route('penagihan-show.index', $penagihan))->post(route('pembayaran-admin.store'), $isi + [
            'penagihan_id' => $penagihan, 'jumlah_dibayar' => 200000, 'tanggal_bayar' => now()->toDateString(), 'metode' => 'tunai', 'kas_id' => 1, // Cash Finance
            'bukti_bayar' => UploadedFile::fake()->image('tf.jpg'), // wajib untuk transfer, diabaikan untuk tunai
        ]);
    }

    private function kirimMitra(int $penagihan, array $isi = [])
    {
        return $this->mitra()->from(route('pembayaran-mitra.show', $penagihan))->post(route('pembayaran-mitra.store'), $isi + [
            'penagihan_id' => $penagihan, 'jumlah_dibayar' => 200000, 'tanggal_bayar' => now()->toDateString(), 'metode' => 'tunai',
            'foto' => UploadedFile::fake()->image('bukti.jpg'),
        ]);
    }

    private function statusTagihan(int $penagihan): string
    {
        return DB::table('penagihan')->where('id', $penagihan)->value('status');
    }

    public function test_hapus_admin_menjadi_batal_dan_tidak_menimpa_status_pembayaran_lain(): void
    {
        $id = $this->tagihan();
        $this->catatManual($id, ['jumlah_dibayar' => 300000])->assertSessionHas('success');
        $this->catatManual($id)->assertSessionHas('success');
        $this->assertSame('lunas', $this->statusTagihan($id));
        [$a, $b] = Pembayaran::orderBy('id')->get()->all();
        $this->assertSame([1, 1], [(int) $a->dikonfirmasi_oleh, (int) $b->dikonfirmasi_oleh]);
        $this->assertNotNull($a->dikonfirmasi_at);

        $this->su()->delete(route('pembayaran-admin.destroy', $b->id), ['alasan_batal' => 'nominal salah'])
            ->assertSessionHas('success');

        // baris tetap ada (tidak dihapus / soft delete), dibatalkan dengan jejak
        $this->assertSame(2, Pembayaran::count());
        $this->assertSame(2, Pembayaran::withTrashed()->count());
        $b = $b->fresh();
        $this->assertSame(['cancel', 1, 'nominal salah'], [$b->status, (int) $b->dibatalkan_oleh, $b->alasan_batal]);
        $this->assertNotNull($b->dibatalkan_at);
        $this->assertNull($b->tanggal_konfirmasi);
        // dulu: semua pembayaran tagihan ini ditimpa menjadi "angsur"
        $this->assertSame('manual', $a->fresh()->status);
        $this->assertSame('angsur', $this->statusTagihan($id));
        $this->assertNull(DB::table('penagihan')->where('id', $id)->value('tanggal_lunas'));

        // sudah batal = tidak bisa dibatalkan lagi
        $this->su()->delete(route('pembayaran-admin.destroy', $b->id))->assertSessionHas('error');

        $this->assertSame(2, DB::table('audit_log')->where('aksi', 'pembayaran.catat_manual')->count());
        $audit = DB::table('audit_log')->where('aksi', 'pembayaran.batal')->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('nominal salah', $audit->ringkasan);
        $this->assertSame('cancel', json_decode($audit->sesudah, true)['status']);
    }

    public function test_admin_biasa_tidak_bisa_membatalkan_pembayaran_tagihan_lunas(): void
    {
        $id = $this->tagihan(200000);
        $this->catatManual($id)->assertSessionHas('success');
        $p = Pembayaran::firstOrFail();
        $this->masuk(2, 'admin')->delete(route('pembayaran-admin.destroy', $p->id))->assertSessionHas('error', 'Tagihan lunas dan Anda tidak diizinkan');
        $this->assertSame('manual', $p->fresh()->status);
        $this->assertSame('lunas', $this->statusTagihan($id));
    }

    public function test_mitra_mengisi_data_transfer_admin_konfirmasi_dan_melengkapi(): void
    {
        $id = $this->tagihan();
        $this->kirimMitra($id, ['rekening_pengirim' => 'abc'])->assertSessionHasErrors('rekening_pengirim');
        $this->kirimMitra($id, ['waktu_transfer' => now()->addDays(3)->format('Y-m-d\TH:i')])->assertSessionHasErrors('waktu_transfer');
        $this->assertSame(0, Pembayaran::count());

        $this->kirimMitra($id, ['metode' => 'transfer', 'nomor_referensi' => ' REF123 ', 'bank_pengirim' => 'BRI',
            'rekening_pengirim' => '**** 1234', 'waktu_transfer' => now()->subHour()->format('Y-m-d\TH:i')])->assertSessionHas('success');
        $p = Pembayaran::firstOrFail();
        $this->assertSame(['REF123', 'BRI', '****1234', 'pending'], [$p->nomor_referensi, $p->bank_pengirim, $p->rekening_pengirim, $p->status]);
        $this->assertNotNull($p->waktu_transfer);
        $this->assertNull($p->dikonfirmasi_at);

        // isian opsional kosong tetap jalan (alur lama)
        $this->kirimMitra($id, ['jumlah_dibayar' => 100000])->assertSessionHas('success');
        $kosong = Pembayaran::latest('id')->first();
        $this->assertSame([null, null, null, null], [$kosong->nomor_referensi, $kosong->bank_pengirim, $kosong->rekening_pengirim, $kosong->waktu_transfer]);

        // admin melihat ringkasan pengirim & tombol setujui berisi data mitra
        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()
            ->assertSee('Ref REF123 · BRI ****1234')->assertSee('data-nomor_referensi="REF123"', false);

        // konfirmasi: admin melengkapi yang kosong, yang sudah diisi mitra tetap
        $rek = \App\Models\RekeningBank::create(['nama_bank' => 'BCA', 'nomor_rekening' => '123', 'atas_nama' => 'PT Uji', 'aktif' => true]);
        $this->su()->put(route('pembayaran-admin.update', $p->id), ['action' => 'accept', 'nomor_referensi' => 'REF123', 'bank_pengirim' => '', 'bank_id' => $rek->id])
            ->assertSessionHas('success');
        $p = $p->fresh();
        $this->assertSame(['transfer', 1, 'BRI'], [$p->status, (int) $p->dikonfirmasi_oleh, $p->bank_pengirim]);
        $this->assertNotNull($p->dikonfirmasi_at);
        $this->assertNotNull($p->tanggal_konfirmasi);
        // hanya pembayaran sah yang dihitung: 200rb dari 500rb (yang 100rb masih menunggu)
        $this->assertSame('angsur', $this->statusTagihan($id));
        $this->assertSame(1, DB::table('audit_log')->where('aksi', 'pembayaran.konfirmasi')->count());

        // tidak bisa dikonfirmasi dua kali
        $this->su()->put(route('pembayaran-admin.update', $p->id), ['action' => 'accept', 'kas_id' => 1])->assertSessionHas('error');
    }

    public function test_status_tagihan_hanya_dari_pembayaran_sah(): void
    {
        $id = $this->tagihan(300000);
        $this->kirimMitra($id, ['jumlah_dibayar' => 100000])->assertSessionHas('success');
        $this->kirimMitra($id, ['jumlah_dibayar' => 200000])->assertSessionHas('success');
        [$a, $b] = Pembayaran::orderBy('id')->get()->all();

        $this->su()->put(route('pembayaran-admin.update', $a->id), ['action' => 'accept', 'kas_id' => 1])->assertSessionHas('success');
        $this->assertSame('angsur', $this->statusTagihan($id)); // dulu: langsung "lunas" karena ikut menghitung yang masih menunggu

        $this->su()->put(route('pembayaran-admin.update', $b->id), ['action' => 'accept', 'kas_id' => 1])->assertSessionHas('success');
        $this->assertSame('lunas', $this->statusTagihan($id));
        $this->assertNotNull(DB::table('penagihan')->where('id', $id)->value('tanggal_lunas'));

        // batalkan yang sudah dikonfirmasi lewat tombol Batalkan (aksi cancel)
        $this->su()->put(route('pembayaran-admin.update', $b->id), ['action' => 'cancel', 'alasan_batal' => 'transfer tidak masuk'])
            ->assertSessionHas('success');
        $this->assertSame(['cancel', 'transfer tidak masuk'], [$b->fresh()->status, $b->fresh()->alasan_batal]);
        $this->assertNotNull($b->fresh()->dikonfirmasi_at); // jejak konfirmasi lama tetap ada
        $this->assertSame('angsur', $this->statusTagihan($id));
        $this->assertSame('transfer', $a->fresh()->status);

        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('transfer tidak masuk');
    }

    public function test_mitra_membatalkan_pembayaran_pending_tanpa_menghapus(): void
    {
        $id = $this->tagihan();
        $this->kirimMitra($id)->assertSessionHas('success');
        $p = Pembayaran::firstOrFail();

        $this->mitra()->delete(route('pembayaran-mitra.destroy', $p->id))->assertSessionHas('success');
        $p = Pembayaran::firstOrFail();
        $this->assertSame(['cancel', self::MITRA], [$p->status, (int) $p->dibatalkan_oleh]);
        Storage::disk('local')->assertExists($p->bukti_bayar);
        $this->assertSame(1, DB::table('audit_log')->where('aksi', 'pembayaran.batal_mitra')->count());
        $this->assertSame('baru', $this->statusTagihan($id));

        // sudah batal: tidak bisa dibatalkan lagi; yang sudah dikonfirmasi juga tidak
        $this->mitra()->delete(route('pembayaran-mitra.destroy', $p->id))->assertSessionHas('error');
        $this->kirimMitra($id)->assertSessionHas('success');
        $q = Pembayaran::latest('id')->first();
        $this->su()->put(route('pembayaran-admin.update', $q->id), ['action' => 'accept', 'kas_id' => 1]);
        $this->mitra()->delete(route('pembayaran-mitra.destroy', $q->id))->assertSessionHas('error');
        $this->assertSame('transfer', $q->fresh()->status);

        $this->mitra()->get(route('pembayaran-mitra.show', $id))->assertOk()->assertSee('Dibatalkan')->assertSee('Dibatalkan mitra');
    }

    public function test_data_lama_tanpa_kolom_baru_tetap_tampil_dan_bisa_dibatalkan(): void
    {
        $id = $this->tagihan(300000);
        // data lama: status "angsur" hasil penimpaan dulu, kolom finance kosong
        $lama = Pembayaran::create(['penagihan_id' => $id, 'customer_id' => self::CUSTOMER, 'tanggal_bayar' => now()->toDateString(),
            'tanggal_konfirmasi' => now()->toDateString(), 'jumlah_dibayar' => 100000, 'status' => 'angsur', 'bukti_bayar' => null]);
        DB::table('penagihan')->where('id', $id)->update(['status' => 'angsur']);

        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('Dikonfirmasi');
        $this->su()->get(route('pembayaran-admin.index'))->assertOk();
        $this->mitra()->get(route('pembayaran-mitra.show', $id))->assertOk();

        $this->su()->delete(route('pembayaran-admin.destroy', $lama->id), ['alasan_batal' => 'salah'])->assertSessionHas('success');
        $this->assertSame('cancel', $lama->fresh()->status);
        $this->assertSame('baru', $this->statusTagihan($id));
    }

    public function test_popup_detail_pembayaran_menampilkan_bank_tujuan_dan_pengirim(): void
    {
        $rek = \App\Models\RekeningBank::create(['nama_bank' => 'Mandiri', 'kode_bank' => '008', 'nomor_rekening' => '1400019174383',
            'atas_nama' => 'PT Skytama', 'cabang' => 'Surabaya', 'aktif' => true]);
        $id = $this->tagihan();
        $this->kirimMitra($id, ['metode' => 'transfer', 'bank_id' => $rek->id, 'nama_pengirim' => 'BUDI', 'bank_pengirim' => 'BRI',
            'rekening_pengirim' => '****8812', 'nomor_referensi' => 'TRF77'])->assertSessionHasNoErrors();
        $b = Pembayaran::firstOrFail();
        $b->update(['status' => 'transfer', 'dikonfirmasi_oleh' => 1, 'dikonfirmasi_at' => now(), 'tanggal_konfirmasi' => now()]);
        DB::table('users')->insert(['id' => 1, 'name' => 'Admin Andi', 'email' => 'a@uji.test', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);

        $baris = collect($b->fresh()->detailTampil(true)['grup'])->flatMap(fn ($g) => collect($g['baris'])->mapWithKeys(fn ($r) => [$g['judul'] . '.' . $r[0] => $r[1]]));
        $this->assertSame('Mandiri (kode 008)', $baris['Ditransfer ke.Bank']);
        $this->assertSame('1400019174383', $baris['Ditransfer ke.No. rekening']);
        $this->assertSame('PT Skytama', $baris['Ditransfer ke.Atas nama']);
        $this->assertSame('BRI', $baris['Pengirim.Bank / e-wallet']);
        $this->assertSame('TRF77', $baris['Pengirim.No. referensi']);
        $this->assertStringContainsString('oleh Admin Andi', $baris['Status.Dikonfirmasi']);
        // versi mitra tanpa nama admin
        $this->assertStringNotContainsString('Admin Andi', json_encode($b->fresh()->detailTampil(false)));

        $this->su()->get(route('penagihan-admin.show', self::CUSTOMER))->assertOk()->assertSee('modalDetailBayar', false)->assertSee('data-detail-bayar', false)->assertSee('1400019174383');
        $this->mitra()->get(route('pembayaran-mitra.show', $id))->assertOk()->assertSee('data-detail-bayar', false)->assertSee('Mandiri (kode 008)');
    }

    /** Error production 22-12-2026: nama mitra dari Gudang kosong -> 500, pembayaran manual admin tidak bisa dicatat. */
    public function test_catat_manual_tetap_jalan_bila_data_mitra_dari_gudang_kosong(): void
    {
        $html = fn (int $status) => fn () => Http::response('<html>galat</html>', $status);
        $kasus = [
            'pelanggan tanpa mitra' => ['/api/get-customer' => Http::response([['id' => self::CUSTOMER, 'mitra_id' => null, 'nama' => 'Toko Alfa']])],
            'akun mitra sudah dihapus' => ['/api/get-customer' => Http::response([['id' => self::CUSTOMER, 'mitra_id' => 7999, 'nama' => 'Toko Alfa']]),
                '/api/get-user/' => $html(404)],
            'gudang membatasi / galat' => ['/api/get-customer' => $html(429), '/api/get-user' => $html(429)],
        ];
        foreach ($kasus as $nama => $api) {
            \Illuminate\Support\Facades\Cache::flush();
            $this->palsukanApi($api);
            $id = $this->tagihan();
            $this->catatManual($id)->assertRedirect()->assertSessionHas('success');
            $this->assertSame(1, Pembayaran::where('penagihan_id', $id)->count(), $nama);
            $this->assertSame('angsur', $this->statusTagihan($id), $nama);
        }
        $ringkasan = DB::table('audit_log')->where('aksi', 'pembayaran.catat_manual')->orderBy('id')->pluck('ringkasan');
        $this->assertStringContainsString('(Toko Alfa)', $ringkasan[0]);
        $this->assertStringContainsString('(Toko Alfa)', $ringkasan[1]);
        $this->assertStringContainsString('(Pelanggan #' . self::CUSTOMER . ')', $ringkasan[2]);
    }

    public function test_konfirmasi_tetap_berhasil_bila_gudang_tidak_bisa_dihubungi(): void
    {
        $id = $this->tagihan();
        $this->kirimMitra($id)->assertSessionHasNoErrors();
        $this->palsukanApi(['/api/get-customer' => fn () => throw new \Illuminate\Http\Client\ConnectionException('mati')]);
        $this->su()->from(route('penagihan-show.index', $id))
            ->put(route('pembayaran-admin.update', Pembayaran::firstOrFail()->id), ['action' => 'accept', 'kas_id' => 1])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('transfer', Pembayaran::firstOrFail()->status);
    }

    /** Data sudah tersimpan: notifikasi ke admin yang gagal tidak boleh tampil sebagai error ke mitra (memancing kirim ulang). */
    public function test_mitra_kirim_dan_batal_tetap_berhasil_bila_daftar_admin_gudang_gagal(): void
    {
        $kasus = [
            'jatah habis' => fn () => Http::response('<html>429</html>', 429),
            'token ditolak' => fn () => Http::response(['message' => 'Unauthenticated.'], 401),
            'tidak terhubung' => fn () => throw new \Illuminate\Http\Client\ConnectionException('mati'),
        ];
        foreach ($kasus as $nama => $respons) {
            $this->palsukanApi(['/api/get-user-admin' => $respons]);
            $id = $this->tagihan();
            $this->kirimMitra($id)->assertRedirect()->assertSessionHas('success');
            $bayar = Pembayaran::where('penagihan_id', $id)->get();
            $this->assertCount(1, $bayar, $nama);
            $this->assertSame('pending', $bayar[0]->status, $nama);

            $this->mitra()->from(route('pembayaran-mitra.show', $id))->delete(route('pembayaran-mitra.destroy', $bayar[0]->id))
                ->assertRedirect()->assertSessionHas('success');
            $this->assertSame('cancel', $bayar[0]->fresh()->status, $nama);
        }
    }
}

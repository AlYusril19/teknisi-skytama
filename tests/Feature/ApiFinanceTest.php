<?php

namespace Tests\Feature;

use App\Models\KlienIntegrasi;
use App\Models\Pembayaran;
use App\Models\PencairanReimburse;
use App\Models\Reimburse;
use App\Models\RekeningBank;
use App\Models\RekeningUser;
use App\Services\PencairanReimburseLayanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Integrasi finance tahap 5: API baca /api/finance/v1 dengan token khusus integrasi.
 */
class ApiFinanceTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER = 91;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->palsukanApi(['/api/get-customer' => Http::response([['id' => self::CUSTOMER, 'mitra_id' => 701, 'nama' => 'CV Maju Jaya']])]);
    }

    private function token(array $isi = []): string
    {
        $klien = KlienIntegrasi::create($isi + ['nama' => 'Web Finance', 'aktif' => true]);

        return $klien->createToken('finance-v1', [KlienIntegrasi::KEMAMPUAN])->plainTextToken;
    }

    private function api(string $token, string $uri, array $query = [])
    {
        return $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/finance/v1/' . $uri . ($query ? '?' . http_build_query($query) : ''));
    }

    private function tagihan(int $nominal = 500000, ?string $tanggal = null): int
    {
        $id = DB::table('penagihan')->insertGetId([
            'customer_id' => self::CUSTOMER, 'user_id' => 1, 'tanggal_tagihan' => $tanggal ?? '2026-12-05',
            'status' => 'baru', 'keterangan' => 'Tagihan uji', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('penjualan')->insert(['penjualan_id' => 'PJ-' . $id, 'penagihan_id' => $id, 'total_biaya' => $nominal,
            'tanggal_penjualan' => '2026-12-05', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_akses_token(): void
    {
        $this->getJson('/api/finance/v1/uang-masuk')->assertStatus(401);
        $this->api('salah', 'uang-masuk')->assertStatus(401);

        // token user biasa (bukan klien integrasi) ditolak
        $user = \App\Models\User::forceCreate(['id' => 9, 'name' => 'X', 'email' => 'x@uji.test', 'password' => 'x']);
        $this->api($user->createToken('x', ['*'])->plainTextToken, 'uang-masuk')->assertStatus(401);

        $t = $this->token();
        $this->api($t, 'uang-masuk')->assertOk()->assertJsonStructure(['data', 'kursor_berikut']);
        $this->assertSame(1, DB::table('log_api_finance')->where('endpoint', 'uang-masuk')->count());

        // allowlist IP
        $this->api($this->token(['nama' => 'Kunci IP', 'ip_diizinkan' => '203.0.113.10']), 'rekening')->assertStatus(403);

        // dicabut
        KlienIntegrasi::where('nama', 'Web Finance')->first()->update(['aktif' => false]);
        $this->api($t, 'uang-masuk')->assertStatus(401);

        // parameter salah = 422 JSON
        $this->api($this->token(['nama' => 'Lain']), 'uang-masuk', ['dari' => '10-12-2026'])->assertStatus(422);
    }

    public function test_uang_masuk_status_dan_kursor(): void
    {
        $t = $this->token();
        $rek = RekeningBank::create(['nama_bank' => 'BCA', 'kode_bank' => 'bca', 'nomor_rekening' => '1234567890', 'atas_nama' => 'PT Skytama', 'aktif' => true]);
        $id = $this->tagihan();
        ApiResponseCache::isi(); // nama pelanggan tersimpan dari pemanggilan Billing di halaman admin

        $buat = fn (array $isi) => Pembayaran::create($isi + ['penagihan_id' => $id, 'customer_id' => self::CUSTOMER, 'tanggal_bayar' => '2026-12-10',
            'jumlah_dibayar' => 100000, 'status' => 'transfer', 'tanggal_konfirmasi' => '2026-12-10', 'bukti_bayar' => null]);
        $a = $buat(['status' => 'pending', 'tanggal_konfirmasi' => null, 'metode' => 'transfer', 'bank_id' => $rek->id,
            'nama_pengirim' => 'BUDI', 'bank_pengirim' => 'BRI', 'rekening_pengirim' => '****8812', 'nomor_referensi' => 'TRF1']);
        $b = $buat(['status' => 'manual', 'dikonfirmasi_oleh' => 1, 'dikonfirmasi_at' => now()]);
        $c = $buat(['status' => 'cancel', 'alasan_batal' => 'salah', 'dibatalkan_at' => now()]);
        $d = $buat(['status' => 'angsur']); // data lama hasil penimpaan
        $e = $buat(['status' => 'transfer']);
        $e->delete(); // soft delete tetap dikirim sebagai dibatalkan
        DB::table('users')->insert(['id' => 1, 'name' => 'Andi', 'email' => 'andi@uji.test', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);

        $res = $this->api($t, 'uang-masuk', ['per_halaman' => 3])->assertOk();
        $this->assertCount(3, $res->json('data'));
        $kursor = $res->json('kursor_berikut');
        $this->assertNotNull($kursor);
        $sisa = $this->api($t, 'uang-masuk', ['per_halaman' => 3, 'kursor' => $kursor])->assertOk();
        $this->assertNull($sisa->json('kursor_berikut'));
        $semua = collect($res->json('data'))->merge($sisa->json('data'))->keyBy('id');
        $this->assertSame([$a->id, $b->id, $c->id, $d->id, $e->id], $semua->keys()->sort()->values()->all());

        $this->assertSame(['menunggu', 'dikonfirmasi', 'dibatalkan', 'dikonfirmasi', 'dibatalkan'],
            [$semua[$a->id]['status'], $semua[$b->id]['status'], $semua[$c->id]['status'], $semua[$d->id]['status'], $semua[$e->id]['status']]);
        $pa = $semua[$a->id];
        $this->assertSame(['nama' => 'BUDI', 'bank' => 'BRI', 'rekening' => '****8812'], $pa['pengirim']);
        $this->assertSame('1234567890', $pa['rekening_tujuan']['nomor']);
        $this->assertSame('CV Maju Jaya', $pa['pelanggan']['nama']);
        $this->assertSame(100000, $pa['jumlah']);
        $this->assertSame(500000, $pa['invoice']['total_tagihan']);
        $this->assertSame('Andi', $semua[$b->id]['dikonfirmasi']['oleh']);
        $this->assertSame('salah', $semua[$c->id]['dibatalkan']['alasan']);
        $this->assertStringEndsWith('+07:00', $pa['diubah_at']);

        // filter tanggal & diubah_sejak
        $this->assertCount(0, $this->api($t, 'uang-masuk', ['dari' => '2026-12-11'])->json('data'));
        $this->assertCount(0, $this->api($t, 'uang-masuk', ['diubah_sejak' => now()->addMinute()->toIso8601String()])->json('data'));
    }

    public function test_invoice_detail_uang_keluar_dan_ringkasan(): void
    {
        $t = $this->token();
        $id = $this->tagihan(500000);
        Pembayaran::create(['penagihan_id' => $id, 'customer_id' => self::CUSTOMER, 'tanggal_bayar' => '2026-12-10', 'jumlah_dibayar' => 200000,
            'status' => 'manual', 'tanggal_konfirmasi' => '2026-12-10', 'bukti_bayar' => UploadedFile::fake()->image('b.jpg')->store('bukti_bayar', 'public')]);

        $inv = $this->api($t, 'invoice', ['rinci' => 1])->assertOk()->json('data.0');
        // status diambil apa adanya dari penagihan (di sini belum diperbarui karena pembayaran dibuat langsung)
        $this->assertSame([$id, 500000, 200000, 300000, 'belum_dibayar', false], [$inv['id'], $inv['total_tagihan'], $inv['terbayar'], $inv['sisa'], $inv['status'], $inv['total_dibekukan']]);
        $this->assertSame('penjualan_barang', $inv['rincian'][0]['jenis']);

        // detail + URL bukti bertanda tangan
        $bayarId = Pembayaran::first()->id;
        $detail = $this->api($t, 'uang-masuk/' . $bayarId)->assertOk()->json('data');
        $this->assertStringContainsString('signature=', $detail['url_bukti']);
        $this->get($detail['url_bukti'])->assertOk();
        $this->get(route('finance.berkas', ['path' => 'bukti_bayar/x.jpg']))->assertStatus(403); // tanpa tanda tangan
        $this->api($t, 'invoice/999999')->assertNotFound();

        // uang keluar
        $this->masuk(1, 'superadmin');
        RekeningUser::create(['user_id' => 501, 'nama_bank' => 'BRI', 'nomor_rekening' => '002201008812501', 'atas_nama' => 'BUDI SANTOSO', 'diubah_at' => now()->subWeek()]);
        $r = Reimburse::create(['laporan_id' => null, 'user_id' => '501', 'jenis' => 'bbm', 'nominal' => 300000, 'tanggal_beli' => '2026-12-15',
            'status' => 'disetujui', 'nominal_disetujui' => 275000, 'diproses_pada' => now()]);
        $p = PencairanReimburseLayanan::cairkan(501, '2026-12', [$r->id], ['metode' => 'transfer', 'nomor_referensi' => 'TRF9']);

        $k = $this->api($t, 'uang-keluar')->assertOk()->json('data.0');
        $this->assertSame([$p->id, 'dicairkan', '002201008812501', 275000, 'TRF9'], [$k['id'], $k['status'], $k['penerima']['rekening'], $k['total'], $k['nomor_referensi']]);
        $this->assertSame(300000, $k['rincian'][0]['nominal_diajukan']);

        $ring = $this->api($t, 'ringkasan', ['dari' => '2026-12-01', 'sampai' => '2026-12-31'])->assertOk()->json('data');
        $this->assertSame([1, 500000, 200000], [$ring['invoice']['jumlah'], $ring['invoice']['total_tagihan'], $ring['uang_masuk']['total']]);
        $this->assertSame(275000, $ring['uang_keluar']['total']);

        $this->api($t, 'rekening')->assertOk()->assertJsonStructure(['data']);
    }

    public function test_halaman_integrasi_superadmin(): void
    {
        $this->masuk(1, 'superadmin')->get(route('integrasi-finance.index'))->assertOk()->assertSee('Belum ada token');
        $res = $this->masuk(1, 'superadmin')->post(route('integrasi-finance.store'), ['nama' => 'Web Finance', 'ip_diizinkan' => 'bukan-ip'])->assertSessionHasErrors('ip_diizinkan');
        $res = $this->masuk(1, 'superadmin')->post(route('integrasi-finance.store'), ['nama' => 'Web Finance'])->assertSessionHas('token_baru');
        $token = session('token_baru');
        $this->assertSame(1, DB::table('personal_access_tokens')->count());
        $this->assertStringNotContainsString(explode('|', $token)[1], (string) DB::table('personal_access_tokens')->value('token')); // ter-hash

        $this->api($token, 'rekening')->assertOk();
        $klien = KlienIntegrasi::firstOrFail();
        $this->masuk(1, 'superadmin')->post(route('integrasi-finance.cabut', $klien->id))->assertSessionHas('success');
        $this->api($token, 'rekening')->assertStatus(401);
        $this->assertSame(2, DB::table('audit_log')->where('aksi', 'like', 'integrasi_finance.%')->count());

        $this->masuk(2, 'admin')->get(route('integrasi-finance.index'))->assertForbidden();
    }
}

/** Isi salinan nama pelanggan seperti saat halaman admin memanggil Billing. */
class ApiResponseCache
{
    public static function isi(): void
    {
        \ApiResponse::get('/api/get-customer');
    }
}

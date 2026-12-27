<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Kondisi barang Gudang v1.8 (saklar GUDANG_KONDISI_BARANG): barang kembali biasa → second (bawaan), barang rusak
 * dicatat terpisah, barang keluar bisa diambil dari stok second Gudang (GET /api/get-barang-second).
 * Saklar mati = form & kiriman ke Gudang persis seperti dulu.
 */
class KondisiBarangGudangTest extends TestCase
{
    use RefreshDatabase;

    private const TEKNISI = 501;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->penggunaGudang[self::TEKNISI] = ['name' => 'Teknisi A', 'role' => 'staff'];
        // Accept butuh gaji teknisi (rumus tagihan lama)
        $item = DB::table('item_gaji')->insertGetId(['nama' => 'Gaji pokok', 'jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1]);
        DB::table('gaji_detail_default')->insert(['teknisi_id' => self::TEKNISI, 'item_gaji_id' => $item, 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => 1]);
        $barang = [
            ['id' => 3, 'nama_barang' => 'Konektor SC', 'stok' => 100, 'kategori' => ['satuan' => 'pcs']],
            ['id' => 4, 'nama_barang' => 'ONT ZTE', 'stok' => 10, 'kategori' => ['satuan' => 'unit']],
        ];
        $this->palsukanApi([
            '/api/get-barang-second' => Http::response([['id' => 4, 'nama_barang' => 'ONT ZTE', 'stok_second' => 2, 'harga_second' => 150000]]),
            '/api/get-barang-global' => Http::response($barang),
            '/api/get-barang-kembali' => Http::response($barang),
            '/api/get-barang' => Http::response($barang),
        ]);
    }

    private function teknisi(): static
    {
        return $this->masuk(self::TEKNISI, 'staff', 'Teknisi A');
    }

    private function kirimLaporan(array $isi): void
    {
        $this->teknisi()->post('/laporan', $isi + [
            'tanggal_kegiatan' => '2026-12-13', 'jam_mulai' => '08:00', 'jam_selesai' => '10:00', 'jenis_kegiatan' => 'perbaikan',
            'keterangan_kegiatan' => 'ganti ONT', 'alamat_kegiatan' => 'Jl. Uji', 'status' => 'pending',
        ])->assertSessionHasNoErrors();
    }

    private function panggilan(string $akhiran): array
    {
        return array_values(array_filter($this->kirimanGudang, fn ($k) => str_ends_with($k[1], $akhiran)));
    }

    public function test_saklar_mati_form_dan_json_seperti_dulu(): void
    {
        config(['api.kondisi_barang' => false]);

        $html = $this->teknisi()->get('/laporan/create')->assertOk()->getContent();
        $this->assertStringNotContainsString('value="second:', $html);
        $this->assertStringNotContainsString('barang_kembali_id_kondisi', $html);
        $this->assertSame([], $this->panggilan('/api/get-barang-second'), 'saklar mati: Gudang tidak dipanggil');

        // kiriman kondisi dari form usang diabaikan
        $this->kirimLaporan([
            'barang_ids' => ['3'], 'jumlah' => ['2'], 'barang_kondisi' => ['second'],
            'barang_kembali_ids' => ['4'], 'jumlah_kembali' => ['1'], 'barang_kembali_kondisi' => ['rusak'],
        ]);
        $l = LaporanKerja::firstOrFail();
        $this->assertSame([['id' => '3', 'jumlah' => '2']], json_decode($l->barang, true));
        $this->assertSame([['id' => '4', 'jumlah' => '1']], json_decode($l->barang_kembali, true));
    }

    public function test_saklar_hidup_form_menampilkan_barang_second_dan_kondisi_kembali(): void
    {
        config(['api.kondisi_barang' => true]);

        $html = $this->teknisi()->get('/laporan/create')->assertOk()->getContent();
        $this->assertStringContainsString('<optgroup label="Barang second (bekas layak pakai)">', $html);
        $this->assertStringContainsString('value="second:4" data-nama="ONT ZTE">ONT ZTE (second, stok 2)</option>', $html);
        // barang keluar tidak punya select kondisi; barang kembali punya, "second" di urutan pertama (bawaan)
        $this->assertStringNotContainsString('id="barang_id_kondisi"', $html);
        $this->assertMatchesRegularExpression('#id="barang_kembali_id_kondisi"[^>]*>\s*<option value="second">#', $html);
        $this->assertStringContainsString('<option value="rusak">Rusak</option>', $html);

        // daftar second disimpan 60 detik: form kedua tidak memanggil Gudang lagi
        $this->teknisi()->get('/laporan/create')->assertOk();
        $this->assertCount(1, $this->panggilan('/api/get-barang-second'));
    }

    public function test_gudang_menolak_429_form_tetap_jalan_tanpa_barang_second(): void
    {
        config(['api.kondisi_barang' => true]);
        $this->palsukanApi(['/api/get-barang-second' => Http::response('<html>Too Many Requests</html>', 429)]);

        $html = $this->teknisi()->get('/laporan/create')->assertOk()->getContent();
        $this->assertStringNotContainsString('value="second:', $html);
        $this->assertStringContainsString('id="barang_kembali_id_kondisi"', $html);
    }

    public function test_laporan_perbaikan_second_rusak_sampai_accept_ke_gudang(): void
    {
        config(['api.kondisi_barang' => true]);

        // JS memecah "second:4" menjadi barang_ids[]=4 + barang_kondisi[]=second
        $this->kirimLaporan([
            'barang_ids' => ['3', '4'], 'jumlah' => ['2', '1'], 'barang_kondisi' => ['normal', 'second'],
            'barang_kembali_ids' => ['4', '4', '3'], 'jumlah_kembali' => ['1', '1', '5'], 'barang_kembali_kondisi' => ['second', 'rusak', 'normal'],
        ]);
        $l = LaporanKerja::firstOrFail();
        $this->assertSame([['id' => '3', 'jumlah' => '2'], ['id' => '4', 'jumlah' => '1', 'kondisi' => 'second']], json_decode($l->barang, true));
        $this->assertSame([
            ['id' => '4', 'jumlah' => '1', 'kondisi' => 'second'],
            ['id' => '4', 'jumlah' => '1', 'kondisi' => 'rusak'],
            ['id' => '3', 'jumlah' => '5'],
        ], json_decode($l->barang_kembali, true));

        // tampil berlabel di form edit (laporan dikembalikan ke draft dulu supaya bisa diedit)
        $l->update(['status' => 'draft']);
        $this->teknisi()->get('/laporan/' . $l->id . '/edit')->assertOk()
            ->assertSee('ONT ZTE (second)')->assertSee('ONT ZTE (rusak)')
            ->assertSee('data-kondisi="rusak"', false)->assertSee('name="barang_kembali_kondisi[]" value="rusak"', false);
        $l->update(['status' => 'pending']);

        // stok ONT normal hanya 10, second 1 tidak ikut dicek di sini (Gudang yang mengecek stok second)
        $this->masuk(1, 'superadmin', 'Super')->put('/laporan-admin/' . $l->id, ['status' => 'selesai'])->assertSessionHas('success');
        $this->assertSame('selesai', $l->fresh()->status);

        $jual = $this->panggilan('/api/penjualan');
        $beli = $this->panggilan('/api/pembelian');
        $this->assertCount(1, $jual);
        $this->assertCount(1, $beli);
        $this->assertSame([['id' => '3', 'jumlah' => '2'], ['id' => '4', 'jumlah' => '1', 'kondisi' => 'second']], $jual[0][2]['barang']);
        $this->assertSame([
            ['id' => '4', 'jumlah' => '1', 'kondisi' => 'second'],
            ['id' => '4', 'jumlah' => '1', 'kondisi' => 'rusak'],
            ['id' => '3', 'jumlah' => '5'],
        ], $beli[0][2]['barang']);
    }

    public function test_laporan_lama_tanpa_kondisi_tetap_terkirim_normal_walau_saklar_hidup(): void
    {
        config(['api.kondisi_barang' => true]);
        $l = LaporanKerja::create([
            'user_id' => self::TEKNISI, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'lama', 'alamat_kegiatan' => 'Jl. Lama', 'status' => 'pending',
            'barang' => json_encode([['id' => 3, 'jumlah' => 1]]), 'barang_kembali' => json_encode([['id' => 4, 'jumlah' => 1]]),
        ]);

        $this->masuk(1, 'superadmin', 'Super')->put('/laporan-admin/' . $l->id, ['status' => 'selesai'])->assertSessionHas('success');
        $this->assertSame([['id' => 3, 'jumlah' => 1]], $this->panggilan('/api/penjualan')[0][2]['barang']);
        $this->assertSame([['id' => 4, 'jumlah' => 1]], $this->panggilan('/api/pembelian')[0][2]['barang']);
    }

    public function test_gabung_laporan_barang_second_dan_rusak(): void
    {
        config(['api.kondisi_barang' => true]);
        $l = LaporanKerja::create([
            'user_id' => 502, 'tanggal_kegiatan' => '2026-12-13', 'jam_mulai' => '08:00:00', 'jam_selesai' => '12:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'tim', 'alamat_kegiatan' => 'Jl. Tim', 'status' => 'draft',
            'barang_kembali' => json_encode([['id' => 4, 'jumlah' => 1, 'user_id' => (string) self::TEKNISI]]),
        ]);

        $this->teknisi()->get('/laporan-gabung/' . $l->id)->assertOk()
            ->assertSee('value="second:4"', false)->assertSee('id="barang_kembali_id_kondisi"', false);

        $this->teknisi()->post('/laporan-gabung/' . $l->id, [
            'tanggal_datang' => '2026-12-13', 'jam_datang' => '09:00', 'jam_pulang' => '11:00',
            'barang_ids' => ['4', '3'], 'jumlah' => ['1', '2'], 'barang_kondisi' => ['second', 'normal'],
            'barang_kembali_ids' => ['4', '4'], 'jumlah_kembali' => ['2', '1'], 'barang_kembali_kondisi' => ['rusak', 'normal'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('laporan.index'));

        $l->refresh();
        $u = (string) self::TEKNISI;
        $this->assertSame([
            ['id' => '4', 'jumlah' => 1, 'user_id' => $u, 'kondisi' => 'second'],
            ['id' => '3', 'jumlah' => 2, 'user_id' => $u],
        ], json_decode($l->barang, true));
        // baris lama (normal) tidak tercampur dengan baris rusak; baris "normal" baru dijumlahkan ke baris lama
        $this->assertSame([
            ['id' => 4, 'jumlah' => 2, 'user_id' => $u],
            ['id' => '4', 'jumlah' => 2, 'user_id' => $u, 'kondisi' => 'rusak'],
        ], json_decode($l->barang_kembali, true));
    }

    /** Bug lama: barang kembali yang sudah dipilih lalu kegiatan diganti ke mitra ikut tersimpan & terkirim ke Gudang. */
    public function test_laporan_mitra_mengabaikan_barang_kembali_yang_tertinggal(): void
    {
        $this->palsukanApi(['/api/get-customer' => Http::response([['id' => 7, 'nama' => 'Mitra A']])]);
        $this->teknisi()->get('/laporan/create')->assertOk()->assertSee('id="peringatan-kembali-mitra"', false);

        $mitra = ['jenis_kegiatan' => 'mitra', 'customer_id' => '7', 'jenis_pekerjaan_mitra' => 'perbaikan'];
        $this->kirimLaporan($mitra + [
            'barang_ids' => ['3'], 'jumlah' => ['1'],
            'barang_kembali_ids' => ['4'], 'jumlah_kembali' => ['1'], 'barang_kembali_kondisi' => ['rusak'],
        ]);
        $l = LaporanKerja::firstOrFail();
        $this->assertSame([['id' => '3', 'jumlah' => '1']], json_decode($l->barang, true));
        $this->assertNull(json_decode($l->barang_kembali, true));

        // edit: laporan non-mitra berbarang kembali diganti ke mitra → barang kembali dibuang
        $biasa = LaporanKerja::create([
            'user_id' => self::TEKNISI, 'tanggal_kegiatan' => '2026-12-13', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'x', 'alamat_kegiatan' => 'y', 'status' => 'draft',
            'barang_kembali' => json_encode([['id' => '4', 'jumlah' => '1']]),
        ]);
        $this->teknisi()->put('/laporan/' . $biasa->id, $mitra + [
            'tanggal_kegiatan' => '2026-12-13', 'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
            'keterangan_kegiatan' => 'x', 'alamat_kegiatan' => 'y', 'status' => 'draft',
            'barang_kembali_ids' => ['4'], 'jumlah_kembali' => ['1'],
        ])->assertSessionHasNoErrors();
        $this->assertNull(json_decode($biasa->fresh()->barang_kembali, true));

        // non-mitra tetap menyimpan barang kembali seperti dulu
        $this->kirimLaporan(['barang_kembali_ids' => ['4'], 'jumlah_kembali' => ['2']]);
        $this->assertSame([['id' => '4', 'jumlah' => '2']], json_decode(LaporanKerja::latest('id')->first()->barang_kembali, true));
    }

    public function test_gabung_laporan_mitra_tanpa_barang_kembali(): void
    {
        $l = LaporanKerja::create([
            'user_id' => 502, 'tanggal_kegiatan' => '2026-12-13', 'jam_mulai' => '08:00:00', 'jam_selesai' => '12:00:00',
            'jenis_kegiatan' => 'mitra', 'customer_id' => 7, 'keterangan_kegiatan' => 'tim', 'alamat_kegiatan' => 'Jl. Tim', 'status' => 'draft',
        ]);
        $this->teknisi()->get('/laporan-gabung/' . $l->id)->assertOk()->assertSee('id="barangModal"', false)->assertDontSee('id="barangKembaliModal"', false);

        $this->teknisi()->post('/laporan-gabung/' . $l->id, [
            'tanggal_datang' => '2026-12-13', 'jam_datang' => '09:00', 'jam_pulang' => '11:00',
            'barang_ids' => ['3'], 'jumlah' => ['1'], 'barang_kembali_ids' => ['4'], 'jumlah_kembali' => ['1'],
        ])->assertSessionHasNoErrors();
        $l->refresh();
        $this->assertSame([['id' => '3', 'jumlah' => 1, 'user_id' => (string) self::TEKNISI]], json_decode($l->barang, true));
        $this->assertNull(json_decode($l->barang_kembali, true));
    }
}

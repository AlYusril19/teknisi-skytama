<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use App\Models\Tagihan;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Item gaji & gaji staff: status item, penghapusan, baris sisa yang mengunci item, dan perintah gaji:bersihkan-sisa. */
class GajiStaffTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi([
            '/api/get-teknisi/' => Http::response([['id' => 501, 'name' => 'Teknisi Ani', 'role' => 'staff']]),
            '/api/get-helper/' => Http::response([]),
        ]);
        $this->penggunaGudang[501] = ['name' => 'Teknisi Ani', 'role' => 'staff'];
        $this->masuk(1, 'superadmin', 'Super');
    }

    protected function tearDown(): void
    {
        PengaturanTagihan::resetCache();
        parent::tearDown();
    }

    private function item(string $nama = 'Gaji Pokok', int $aktif = 1): int
    {
        return DB::table('item_gaji')->insertGetId(['nama' => $nama, 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => $aktif]);
    }

    private function gaji(array $isi): int
    {
        return DB::table('gaji_detail_default')->insertGetId($isi + ['jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => 1]);
    }

    private function user(int $id, string $nama, string $role = 'staff', string $status = 'aktif'): void
    {
        DB::table('users')->insert(['id' => $id, 'name' => $nama, 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role,
            'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function isianItem(array $isi = []): array
    {
        return $isi + ['nama' => 'Gaji Pokok', 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => '1',
            'dasar_tarif_jam' => '1', 'dasar_lembur' => '1', 'dasar_libur' => '1', 'transport_harian' => '0'];
    }

    // ---------- gejala production ----------

    public function test_status_item_tampil_sesuai_data_dan_bisa_diubah(): void
    {
        $id = $this->item();
        // dulu selalu "Nonaktif": model meng-cast boolean, view membandingkan === 1
        $this->get('/item-gaji')->assertOk()->assertSee('rounded-pill">Aktif<', false)->assertDontSee('rounded-pill">Nonaktif<', false);

        $this->put("/item-gaji/$id", $this->isianItem(['aktif' => '0']))->assertSessionHas('success');
        $this->get('/item-gaji')->assertSee('rounded-pill">Nonaktif<', false)->assertDontSee('rounded-pill">Aktif<', false);

        $this->put("/item-gaji/$id", $this->isianItem())->assertSessionHas('success');
        $this->assertSame(1, (int) DB::table('item_gaji')->value('aktif'));
        $this->get('/item-gaji')->assertSee('rounded-pill">Aktif<', false)->assertDontSee('rounded-pill">Nonaktif<', false);
    }

    public function test_pesan_gagal_hapus_item_menyebut_pemakainya(): void
    {
        $id = $this->item();
        $this->user(601, 'Budi Lama', 'staff', 'nonaktif');
        $this->gaji(['teknisi_id' => 601, 'item_gaji_id' => $id]);
        $this->gaji(['role' => 'magang', 'item_gaji_id' => $id, 'jumlah' => 0]);

        $this->delete("/item-gaji/$id")->assertSessionHas('error', fn ($p) => str_contains($p, 'Budi Lama (akun nonaktif)')
            && str_contains($p, 'role magang') && str_contains($p, 'Buka Gaji Staff'));
        $this->assertSame(1, DB::table('item_gaji')->count());
        $this->get('/item-gaji')->assertSee('Budi Lama (akun nonaktif)');
    }

    public function test_pemilik_di_luar_daftar_terlihat_lalu_dikosongkan_dan_item_bisa_dihapus(): void
    {
        $id = $this->item();
        $lain = $this->item('Uang Makan');
        $this->user(601, 'Budi Lama', 'staff', 'nonaktif');
        $this->gaji(['teknisi_id' => 601, 'item_gaji_id' => $id]);
        $this->gaji(['teknisi_id' => 601, 'item_gaji_id' => $lain, 'aktif' => 0, 'jumlah' => 0]);
        $this->gaji(['teknisi_id' => 777, 'item_gaji_id' => $id]);
        $this->gaji(['role' => 'staff', 'item_gaji_id' => $id]);

        $this->get('/gaji-default')->assertOk()->assertSee('Di luar daftar staff')->assertSee('Budi Lama')->assertSee('akun nonaktif, 2 item')
            ->assertSee('User #777')->assertSee('akun tidak ditemukan')->assertSee(route('gaji-default.show', 777));

        // akun yang sudah dihapus di Gudang: halaman rincian dulu error 500
        $this->apiTambahan = ['/api/get-user/777' => Http::response(['message' => 'No query results'], 404)] + $this->apiTambahan;
        $this->get('/gaji-default/777')->assertOk()->assertSee('tidak ditemukan di Gudang')->assertSee('Kosongkan');

        foreach ([601, 777, 'staff'] as $pemilik) {
            $this->post(route('gaji-default.kosongkan', $pemilik))->assertSessionHas('success');
        }
        $this->assertSame(0, DB::table('gaji_detail_default')->count());
        $this->get('/gaji-default')->assertDontSee('Di luar daftar staff');
        $this->delete("/item-gaji/$id")->assertSessionHas('success');
        $this->delete("/item-gaji/$lain")->assertSessionHas('success');
        $this->assertSame(0, DB::table('item_gaji')->count());
        $this->post(route('gaji-default.kosongkan', 601))->assertSessionHas('error');
    }

    public function test_kosongkan_satu_orang_tidak_menyentuh_yang_lain(): void
    {
        $id = $this->item();
        $this->gaji(['teknisi_id' => 501, 'item_gaji_id' => $id]);
        $sisa = [$this->gaji(['teknisi_id' => 502, 'item_gaji_id' => $id]), $this->gaji(['role' => 'staff', 'item_gaji_id' => $id]), $this->gaji(['role' => 'magang', 'item_gaji_id' => $id])];
        $this->post(route('gaji-default.kosongkan', 501));
        $this->assertSame($sisa, DB::table('gaji_detail_default')->orderBy('id')->pluck('id')->all());
    }

    // ---------- kendala lain ----------

    public function test_tambah_ubah_hapus_gaji(): void
    {
        $id = $this->item();
        $kirim = ['teknisi_id' => 501, 'item_gaji_id' => $id, 'jumlah' => 1000, 'aktif' => 1];
        // nominal kosong dulu error 500
        $this->post('/gaji-default', ['jumlah' => ''] + $kirim)->assertSessionHas('error', 'Nominal gaji wajib diisi.');
        $this->post('/gaji-default', ['jumlah' => 99999999999] + $kirim)->assertSessionHas('error', 'Nominal gaji terlalu besar.');
        $this->post('/gaji-default', array_diff_key($kirim, ['teknisi_id' => 1]))->assertSessionHas('error');
        $this->assertSame(0, DB::table('gaji_detail_default')->count());

        // jenis ikut master item, bukan isian form
        $this->post('/gaji-default', $kirim + ['jenis' => 'potong'])->assertSessionHas('success');
        $b = DB::table('gaji_detail_default')->first();
        $this->assertSame([501, null, 'tambah', 1000], [(int) $b->teknisi_id, $b->role, $b->jenis, (int) $b->jumlah]);
        $this->post('/gaji-default', $kirim)->assertSessionHas('error');

        $this->put("/gaji-default/{$b->id}", ['jumlah' => 2500, 'aktif' => 0])->assertSessionHas('success');
        $b = DB::table('gaji_detail_default')->first();
        $this->assertSame([2500, 0], [(int) $b->jumlah, (int) $b->aktif]);
        $this->get('/gaji-default/501')->assertOk()->assertSee('Rp 2.500');
        $this->delete("/gaji-default/{$b->id}")->assertSessionHas('success');
        $this->assertSame(0, DB::table('gaji_detail_default')->count());

        DB::table('item_gaji')->update(['aktif' => 0]);
        $this->post('/gaji-default', $kirim)->assertSessionHas('error', fn ($p) => str_contains($p, 'nonaktif'));
        $this->get('/gaji-default/tidakada')->assertNotFound();
    }

    public function test_sumber_gaji_di_daftar_sama_dengan_yang_dipakai_tagihan(): void
    {
        $id = $this->item();
        $this->get('/gaji-default')->assertOk()->assertSee('Belum diatur')->assertSee('tidak bisa di-Accept');
        $this->gaji(['role' => 'staff', 'item_gaji_id' => $id]);
        $this->get('/gaji-default')->assertSee('Default role')->assertSee('Rp 2.080.000')->assertDontSee('tidak bisa di-Accept');
        // baris aktif bernilai 0 tetap dipakai tagihan: dulu daftar menampilkan gaji role
        $this->gaji(['teknisi_id' => 501, 'item_gaji_id' => $id, 'jumlah' => 0]);
        $this->get('/gaji-default')->assertSee('Khusus')->assertSee('Tarif jasanya jadi Rp 0');
    }

    public function test_halaman_tetap_terbuka_saat_gudang_mati(): void
    {
        $this->user(501, 'Ani Lokal');
        $this->apiTambahan = ['/api/get-teknisi/' => Http::response(null, 500)] + $this->apiTambahan;
        $this->get('/gaji-default')->assertOk()->assertSee('Gudang tidak bisa dihubungi')->assertSee('Ani Lokal');
    }

    public function test_route_kosong_diarahkan_dan_izin_dijaga(): void
    {
        $id = $this->item();
        $this->get('/gaji-staff')->assertRedirect(route('gaji-default.index'));
        $this->get('/gaji-default/create')->assertRedirect(route('gaji-default.index'));
        $this->gaji(['teknisi_id' => 501, 'item_gaji_id' => $id]);

        $this->masuk(9, 'operator');
        foreach (['/item-gaji', '/gaji-default', '/gaji-default/501'] as $url) {
            $this->assertNotSame(200, $this->get($url)->status(), $url);
        }
        $this->post(route('gaji-default.kosongkan', 501));
        $this->assertSame(1, DB::table('gaji_detail_default')->count());
    }

    // ---------- dampak ke tagihan (rumus tidak berubah, hanya dipastikan) ----------

    private function accept(): array
    {
        $l = LaporanKerja::create(['user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji', 'status' => 'pending']);
        $this->put('/laporan-admin/' . $l->id, ['status' => 'selesai']);

        return [$l->fresh()->status, (float) Tagihan::where('laporan_id', $l->id)->sum('total_biaya')];
    }

    /** @dataProvider mesin */
    public function test_dampak_gaji_kosong_nol_dan_item_nonaktif(string $baru): void
    {
        PengaturanTagihan::simpan(['tagihan_baru_aktif' => $baru]);
        $id = $this->item();
        $this->assertSame(['pending', 0.0], $this->accept(), 'gaji belum diatur: laporan tidak bisa di-Accept');

        $this->gaji(['role' => 'staff', 'item_gaji_id' => $id]);
        $this->assertSame(['selesai', 20000.0], $this->accept(), 'gaji default role: 10.000 x 2 jam');

        DB::table('item_gaji')->update(['aktif' => 0]);
        $this->assertSame(['selesai', 20000.0], $this->accept(), 'status item tidak memengaruhi gaji yang sudah dipasang');

        $b = $this->gaji(['teknisi_id' => 501, 'item_gaji_id' => $id, 'jumlah' => 0]);
        $this->assertSame(['selesai', 0.0], $this->accept(), 'gaji khusus Rp 0 menang atas gaji role');

        DB::table('gaji_detail_default')->where('id', $b)->update(['aktif' => 0]);
        $this->assertSame(['selesai', 20000.0], $this->accept(), 'gaji khusus nonaktif: kembali ke gaji role');
    }

    public static function mesin(): array
    {
        return ['mesin lama' => ['0'], 'mesin baru' => ['1']];
    }

    // ---------- gaji:bersihkan-sisa ----------

    public function test_perintah_bersihkan_sisa(): void
    {
        Storage::fake('local');
        $id = $this->item();
        $this->user(501, 'Teknisi Ani');
        $this->user(601, 'Budi Lama', 'staff', 'nonaktif');
        $this->user(602, 'Cici Berjalan', 'staff', 'nonaktif');
        LaporanKerja::create(['user_id' => 602, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji', 'status' => 'pending']);
        $sisa = [$this->gaji(['teknisi_id' => 601, 'item_gaji_id' => $id]), $this->gaji(['item_gaji_id' => $id])];
        $tetap = [$this->gaji(['teknisi_id' => 501, 'item_gaji_id' => $id]), $this->gaji(['teknisi_id' => 602, 'item_gaji_id' => $id]),
            $this->gaji(['teknisi_id' => 777, 'item_gaji_id' => $id]), $this->gaji(['role' => 'staff', 'item_gaji_id' => $id])];
        $ids = fn () => DB::table('gaji_detail_default')->orderBy('id')->pluck('id')->all();

        $this->artisan('gaji:bersihkan-sisa', ['--coba' => true])->expectsOutputToContain('[COBA] Tidak ada yang dihapus')->assertSuccessful();
        $this->assertSame([...$sisa, ...$tetap], $ids());

        $this->artisan('gaji:bersihkan-sisa')->expectsConfirmation('Hapus 2 baris itu? Salinannya disimpan dulu.', 'no')->assertSuccessful();
        $this->assertCount(6, $ids());

        $this->artisan('gaji:bersihkan-sisa')->expectsConfirmation('Hapus 2 baris itu? Salinannya disimpan dulu.', 'yes')->assertSuccessful();
        $this->assertSame($tetap, $ids());
        $berkas = Storage::disk('local')->allFiles('cadangan-gaji');
        $this->assertSame($sisa, array_column(json_decode(Storage::disk('local')->get($berkas[0]), true), 'id'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Biaya;
use App\Models\LaporanKerja;
use App\Models\MitraLuar;
use App\Models\Tagihan;
use App\Models\Teknisi;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Pengecualian transport: jarak mitra di bawah minimum KM = Biaya Transport Rp0 (App\Services\MinimumTransport).
 * Default (0) = tanpa minimum, angka tagihan sama seperti sebelumnya. Berlaku untuk rumus lama & mesin baru.
 */
class MinimumTransportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi(['/api/get-customer' => Http::response([['id' => 7, 'mitra_id' => 700, 'nama' => 'Mitra Dekat', 'hp' => '0811']])]);
        $item = DB::table('item_gaji')->insertGetId(['nama' => 'Gaji pokok', 'jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1]);
        foreach ([501, 502] as $id) { // Rp10.000 per jam
            DB::table('gaji_detail_default')->insert(['teknisi_id' => $id, 'item_gaji_id' => $item, 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => 1]);
            $this->penggunaGudang[$id] = ['name' => 'Teknisi ' . $id, 'role' => 'staff'];
        }
        PengaturanTagihan::resetCache();
    }

    protected function tearDown(): void
    {
        PengaturanTagihan::resetCache();
        parent::tearDown();
    }

    public static function mesin(): array
    {
        return ['rumus lama' => ['0'], 'mesin baru' => ['1']];
    }

    private function biaya($jarak, array $isi = []): Biaya
    {
        return Biaya::updateOrCreate(['customer_id' => 7], $isi + ['jam_kerja' => 0, 'jam_lembur' => 0, 'kabel' => 0, 'transport' => 50000, 'jarak_tempuh' => $jarak]);
    }

    private function laporan(array $isi = []): LaporanKerja
    {
        return LaporanKerja::create($isi + [
            'user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '12:00:00',
            'jenis_kegiatan' => 'mitra', 'jenis_pekerjaan_mitra' => 'perbaikan', 'customer_id' => 7,
            'keterangan_kegiatan' => 'uji minimum transport', 'status' => 'pending',
        ]);
    }

    private function accept(LaporanKerja $l, array $data = [])
    {
        return $this->masuk(1, 'superadmin')->put('/laporan-admin/' . $l->id, $data + ['status' => 'selesai']);
    }

    private function transport(LaporanKerja $l): ?Tagihan
    {
        return Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'like', 'Biaya Transport%')->first();
    }

    private function atur(string $mesin, $minimum = null): void
    {
        PengaturanTagihan::simpan(['tagihan_baru_aktif' => $mesin] + ($minimum === null ? [] : ['transport_min_km' => (string) $minimum]));
    }

    /** @dataProvider mesin */
    public function test_default_tidak_mengubah_angka(string $mesin): void
    {
        $this->atur($mesin);
        $this->biaya(3);
        $l = $this->laporan();
        $this->accept($l)->assertSessionHas('success');

        // 50.000 + perjalanan 3 km x 1,05 x 2 = 6,3 km: BBM 6,3 x 232 = 1.462 + waktu 10.000/60 x 1,56 x 6,3 = 1.638
        $t = $this->transport($l);
        $this->assertSame(53100.0, (float) $t->total_biaya);
        $this->assertArrayNotHasKey('bebas_transport', $t->rincian);
        $this->assertSame(40000.0, (float) Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'Biaya Kerja')->value('total_biaya'));
    }

    /** @dataProvider mesin */
    public function test_di_bawah_minimum_transport_nol_dan_alasannya_dicatat(string $mesin): void
    {
        $this->atur($mesin, 5);
        $this->biaya(3);
        $l = $this->laporan();

        $pratinjau = $this->masuk(1, 'superadmin')->getJson(route('laporan-admin.pratinjau', $l->id))->assertOk()
            ->assertJsonPath('baris.1.nama', 'Biaya Transport')->assertJsonPath('baris.1.total', 0)->assertJsonPath('total', 40000);
        $this->assertStringContainsString('jarak 3 km, di bawah minimum 5 km', implode(' ', $pratinjau->json('peringatan')));

        $this->accept($l)->assertSessionHas('success');
        $t = $this->transport($l);
        $this->assertSame([0.0, 0.0, 0.0], [(float) $t->total_biaya, (float) $t->total_sebelum_diskon, (float) $t->potongan_diskon]);
        $this->assertEquals([3, 5, 53100], [$t->rincian['bebas_transport']['jarak_km'], $t->rincian['bebas_transport']['minimum_km'], $t->rincian['bebas_transport']['nilai_semula']]);
        // biaya kerja tidak ikut berubah
        $this->assertSame(40000.0, (float) Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'Biaya Kerja')->value('total_biaya'));

        // alasan terlihat admin di detail laporan & halaman ubah tagihan
        $alasan = 'Tidak ditagih: jarak 3 km, di bawah minimum 5 km';
        $this->masuk(1, 'superadmin')->get('/laporan-admin/' . $l->id)->assertOk()->assertSee($alasan);
        $this->masuk(1, 'superadmin')->get(route('tagihan-laporan.edit', $l->id))->assertOk()->assertSee($alasan);
    }

    /** @dataProvider mesin */
    public function test_tepat_dan_di_atas_minimum_tetap_ditagih(string $mesin): void
    {
        $this->biaya(5);
        $this->atur($mesin, 5);
        $tepat = $this->laporan();
        $this->accept($tepat)->assertSessionHas('success');
        $this->assertSame(55166.0, round((float) $this->transport($tepat)->total_biaya)); // 50.000 + 10,5 km x 232 (2.436) + waktu 2.730

        $this->biaya(5.01);
        $atas = $this->laporan(['tanggal_kegiatan' => '2026-12-02']);
        $this->accept($atas)->assertSessionHas('success');
        $this->assertGreaterThan(55166.0, (float) $this->transport($atas)->total_biaya);

        $this->biaya(4.99); // toleransi 5% tidak ikut dibandingkan
        $bawah = $this->laporan(['tanggal_kegiatan' => '2026-12-03']);
        $this->accept($bawah)->assertSessionHas('success');
        $this->assertSame(0.0, (float) $this->transport($bawah)->total_biaya);
    }

    /** @dataProvider mesin */
    public function test_km_kosong_tetap_ditagih_dengan_peringatan(string $mesin): void
    {
        $this->atur($mesin, 5);
        $this->biaya(0);
        $l = $this->laporan();
        $pratinjau = $this->masuk(1, 'superadmin')->getJson(route('laporan-admin.pratinjau', $l->id))->assertOk()->assertJsonPath('baris.1.total', 50000);
        $this->assertStringContainsString('belum diisi', implode(' ', $pratinjau->json('peringatan')));

        $this->accept($l)->assertSessionHas('success');
        $this->assertSame(50000.0, (float) $this->transport($l)->total_biaya);
    }

    /** @dataProvider mesin */
    public function test_batas_per_mitra_menimpa_batas_umum(string $mesin): void
    {
        $this->atur($mesin, 5);
        $this->biaya(3, ['transport_min_km' => 0]); // 0 = selalu ditagih
        $selalu = $this->laporan();
        $this->accept($selalu)->assertSessionHas('success');
        $this->assertSame(53100.0, (float) $this->transport($selalu)->total_biaya);

        $this->atur($mesin, 0);
        $this->biaya(3, ['transport_min_km' => 4]);
        $khusus = $this->laporan(['tanggal_kegiatan' => '2026-12-02']);
        $this->accept($khusus)->assertSessionHas('success');
        $this->assertSame(0.0, (float) $this->transport($khusus)->total_biaya);
    }

    /** @dataProvider mesin */
    public function test_tim_diskon_dan_laporan_kedua_hari_yang_sama(string $mesin): void
    {
        $this->atur($mesin, 5);
        $this->biaya(3);
        $l = $this->laporan();
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502, 'helper' => false]);
        $this->accept($l, ['diskon' => 10])->assertSessionHas('success');
        $t = $this->transport($l);
        $this->assertSame([0.0, 0.0], [(float) $t->total_biaya, (float) $t->potongan_diskon]);

        // laporan kedua hari itu: tanpa centang tidak ada baris; dengan centang tetap Rp0
        $kedua = $this->laporan(['jam_mulai' => '13:00:00', 'jam_selesai' => '14:00:00']);
        $this->accept($kedua)->assertSessionHas('success');
        $this->assertNull($this->transport($kedua));
        $ketiga = $this->laporan(['jam_mulai' => '14:00:00', 'jam_selesai' => '15:00:00']);
        $this->accept($ketiga, ['transport_mitra' => 'on'])->assertSessionHas('success');
        $this->assertSame(0.0, (float) $this->transport($ketiga)->total_biaya);
    }

    /** @dataProvider mesin */
    public function test_mitra_tidak_terdaftar_memakai_batas_umum(string $mesin): void
    {
        PengaturanTagihan::simpan(['mitra_luar_transport' => '15000']);
        $this->atur($mesin, 5);
        $mitra = MitraLuar::cariAtauBuat('Pak Budi', '0812-3456');
        $isi = ['customer_id' => null, 'mitra_luar_id' => $mitra->id, 'alamat_kegiatan' => 'Jl. Luar'];

        $dekat = $this->laporan($isi);
        $this->accept($dekat, ['jarak_luar' => 2.5])->assertSessionHas('success');
        $this->assertSame(0.0, (float) $this->transport($dekat)->total_biaya);
        $this->assertSame(40000.0, (float) $dekat->refresh()->tagihan->sum('total_biaya'));
        $this->masuk(1, 'superadmin')->get(route('mitra-luar.show', $dekat->penagihan_id))->assertOk()
            ->assertSee('Tidak ditagih: jarak 2,5 km, di bawah minimum 5 km');
        // invoice untuk mitra: baris Rp0 terlihat, alasan internal tidak
        $this->get(\App\Services\MitraLuarTagihan::tautanInvoice($dekat->penagihan()->firstOrFail()))->assertOk()
            ->assertSee('Biaya Transport')->assertDontSee('di bawah minimum');

        $kosong = $this->laporan($isi + ['tanggal_kegiatan' => '2026-12-02']); // admin tidak mengisi jarak
        $this->accept($kosong)->assertSessionHas('success');
        $this->assertSame(15000.0, (float) $this->transport($kosong)->total_biaya);
    }

    /** @dataProvider mesin */
    public function test_laporan_bukan_mitra_tidak_terpengaruh(string $mesin): void
    {
        $l = fn (string $tanggal) => $this->laporan(['jenis_kegiatan' => 'perbaikan', 'customer_id' => null, 'jenis_pekerjaan_mitra' => null, 'tanggal_kegiatan' => $tanggal]);
        $this->atur($mesin);
        $tanpa = $l('2026-12-01');
        $this->accept($tanpa, ['transport' => 'on'])->assertSessionHas('success');
        $this->atur($mesin, 5);
        $dengan = $l('2026-12-02');
        $this->accept($dengan, ['transport' => 'on'])->assertSessionHas('success');

        $baris = fn ($x) => Tagihan::where('laporan_id', $x->id)->orderBy('id')->get(['nama_biaya', 'total_biaya', 'rincian'])->toArray();
        $this->assertSame($baris($tanpa), $baris($dengan));
    }

    public function test_tagihan_lama_tidak_berubah_dan_ubah_manual_menghapus_alasan(): void
    {
        $this->atur('1');
        $this->biaya(3);
        $lama = $this->laporan();
        $this->accept($lama)->assertSessionHas('success');
        $this->atur('1', 5);
        $this->assertSame(53100.0, (float) $this->transport($lama)->total_biaya);

        $l = $this->laporan(['tanggal_kegiatan' => '2026-12-02']);
        $this->accept($l)->assertSessionHas('success');
        $t = $this->transport($l);
        $this->masuk(1, 'superadmin')->put(route('tagihan-laporan.update', $l->id), ['baris' => [['id' => $t->id, 'nama_biaya' => 'Biaya Transport', 'total_biaya' => 25000]]])
            ->assertSessionHas('success');
        $t->refresh();
        $this->assertSame([25000.0, 25000.0], [(float) $t->total_biaya, (float) $t->total_sebelum_diskon]);
        $this->masuk(1, 'superadmin')->get('/laporan-admin/' . $l->id)->assertOk()->assertDontSee('Tidak ditagih: jarak');
    }

    public function test_pengaturan_umum_dan_per_mitra_bisa_disimpan(): void
    {
        $dasar = ['tingkat' => [['mulai_jam' => 1, 'pengali' => 2]]];
        $form = array_intersect_key(PengaturanTagihan::DEFAULTS, array_flip(['pembagi_jam', 'durasi_shift_jam', 'markup_persen', 'toleransi_jarak_persen',
            'menit_per_km_motor', 'menit_per_km_mobil', 'bbm_per_km_motor', 'bbm_per_km_mobil', 'jam_normal_mulai', 'jam_normal_selesai']))
            + ['lembur_tingkat' => $dasar['tingkat'], 'libur_tingkat' => $dasar['tingkat']];
        $simpan = fn (array $isi) => $this->masuk(1, 'superadmin')->put(route('pengaturan-tagihan.update'), $isi + $form);

        $simpan(['transport_min_km' => '7.5'])->assertSessionHas('success');
        $this->assertSame(7.5, PengaturanTagihan::angka('transport_min_km'));
        $simpan([])->assertSessionHas('success'); // form lama yang masih terbuka tidak mengubah nilainya
        $this->assertSame(7.5, PengaturanTagihan::angka('transport_min_km'));
        $this->masuk(1, 'superadmin')->get(route('pengaturan-tagihan.index'))->assertOk()->assertSee('name="transport_min_km"', false)->assertSee('value="7.5"', false);
        $simpan(['transport_min_km' => '-1'])->assertSessionHasErrors('transport_min_km');
        $simpan(['transport_min_km' => ''])->assertSessionHas('success');
        $this->assertSame(0.0, PengaturanTagihan::angka('transport_min_km'));

        // menu Biaya: kosong = ikut umum (null), 0 = selalu ditagih
        $this->masuk(1, 'superadmin')->post('/biaya-admin', ['customer_id' => 7, 'transport' => 50000, 'jarak_tempuh' => 3, 'transport_min_km' => ''])->assertSessionHas('success');
        $b = Biaya::where('customer_id', 7)->firstOrFail();
        $this->assertNull($b->transport_min_km);
        $ubah = fn (array $isi) => $this->masuk(1, 'superadmin')->put('/biaya-admin/' . $b->id, $isi + ['transport' => 50000, 'jarak_tempuh' => 3])->assertSessionHas('success');
        $ubah(['transport_min_km' => '0']);
        $this->assertSame(0.0, (float) $b->refresh()->transport_min_km);
        $this->assertNotNull($b->transport_min_km);
        $ubah(['transport_min_km' => '4']);
        $ubah([]); // form lama tanpa kolom ini
        $this->assertSame(4.0, (float) $b->refresh()->transport_min_km);
        $this->masuk(1, 'superadmin')->get('/biaya-admin/' . $b->id . '/edit')->assertOk()->assertSee('name="transport_min_km"', false);
        $this->masuk(1, 'superadmin')->get('/biaya-admin/create')->assertOk()->assertSee('name="transport_min_km"', false);
        $this->masuk(1, 'superadmin')->get('/biaya-admin')->assertOk()->assertSee('min. 4 km');
    }
}

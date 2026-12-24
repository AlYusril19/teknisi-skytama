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
 * Batas KM transport (App\Services\BatasTransport): jarak di bawah minimum / di atas maksimum = uang transport per orang
 * memakai Biaya Transport mitra, bukan gaji transport. BBM & ganti waktu selalu ditagih. Default (0) = angka tidak berubah.
 */
class BatasTransportTest extends TestCase
{
    use RefreshDatabase;

    private const GAJI = 30000.0;   // gaji transport per orang
    private const MITRA = 12000.0;  // Biaya Transport mitra per orang

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi(['/api/get-customer' => Http::response([['id' => 7, 'mitra_id' => 700, 'nama' => 'Mitra Uji', 'hp' => '0811']])]);
        $gaji = ['jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1];
        $pokok = DB::table('item_gaji')->insertGetId($gaji + ['nama' => 'Gaji pokok', 'dasar_tarif_jam' => 1, 'dasar_lembur' => 1, 'dasar_libur' => 1, 'transport_harian' => 0]);
        $transport = DB::table('item_gaji')->insertGetId($gaji + ['nama' => 'Transport', 'dasar_tarif_jam' => 0, 'dasar_lembur' => 0, 'dasar_libur' => 0, 'transport_harian' => 1]);
        foreach ([501, 502] as $id) { // Rp10.000 per jam + transport harian Rp30.000
            DB::table('gaji_detail_default')->insert(['teknisi_id' => $id, 'item_gaji_id' => $pokok, 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => 1]);
            DB::table('gaji_detail_default')->insert(['teknisi_id' => $id, 'item_gaji_id' => $transport, 'jenis' => 'tambah', 'jumlah' => self::GAJI, 'aktif' => 1]);
            $this->penggunaGudang[$id] = ['name' => 'Teknisi ' . $id, 'role' => 'staff'];
        }
        PengaturanTagihan::simpan(['tagihan_baru_aktif' => '1']);
    }

    protected function tearDown(): void
    {
        PengaturanTagihan::resetCache();
        parent::tearDown();
    }

    private function biaya($jarak, array $isi = []): Biaya
    {
        return Biaya::updateOrCreate(['customer_id' => 7], $isi + ['jam_kerja' => 0, 'jam_lembur' => 0, 'kabel' => 0, 'transport' => self::MITRA, 'jarak_tempuh' => $jarak]);
    }

    private function batas($min, $maks = 0): void
    {
        PengaturanTagihan::simpan(['transport_min_km' => (string) $min, 'transport_max_km' => (string) $maks]);
    }

    private int $hari = 0;

    /** Laporan baru di tanggal berbeda, supaya aturan "sekali per hari" tidak ikut campur. */
    private function laporan(array $isi = []): LaporanKerja
    {
        return LaporanKerja::create($isi + [
            'user_id' => 501, 'tanggal_kegiatan' => '2026-12-' . str_pad((string) ++$this->hari, 2, '0', STR_PAD_LEFT), 'jam_mulai' => '08:00:00', 'jam_selesai' => '12:00:00',
            'jenis_kegiatan' => 'mitra', 'jenis_pekerjaan_mitra' => 'perbaikan', 'customer_id' => 7,
            'keterangan_kegiatan' => 'uji batas transport', 'status' => 'pending',
        ]);
    }

    private function accept(LaporanKerja $l, array $data = [])
    {
        return $this->masuk(1, 'superadmin')->put('/laporan-admin/' . $l->id, $data + ['status' => 'selesai'])->assertSessionHas('success');
    }

    private function transport(LaporanKerja $l): Tagihan
    {
        return Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'like', 'Biaya Transport%')->firstOrFail();
    }

    /** Uang transport saja: total baris dikurangi BBM & ganti waktu. */
    private function uang(LaporanKerja $l): float
    {
        $t = $this->transport($l);

        return (float) $t->total_biaya - (float) $t->rincian['perjalanan']['total'];
    }

    private function terima($jarak, array $biaya = [], array $data = []): LaporanKerja
    {
        $this->biaya($jarak, $biaya);
        $l = $this->laporan();
        $this->accept($l, $data);

        return $l;
    }

    public function test_default_tanpa_batas_memakai_gaji_transport(): void
    {
        $l = $this->terima(3);
        $t = $this->transport($l);
        // 30.000 + 3 km x 1,05 x 2: BBM 1.462 + ganti waktu 1.560 (3 km x 2, tanpa toleransi)
        $this->assertSame(33022.0, (float) $t->total_biaya);
        $this->assertEquals([1462, 1560], [$t->rincian['perjalanan']['total_kendaraan'], $t->rincian['perjalanan']['total_waktu']]);
        $this->assertArrayNotHasKey('batas_transport', $t->rincian);
    }

    public function test_di_bawah_minimum_memakai_biaya_mitra_dan_bbm_waktu_tetap_ditagih(): void
    {
        $this->batas(5);
        $l = $this->terima(3);
        $t = $this->transport($l);
        $this->assertSame([15022.0, 15022.0, 0.0], [(float) $t->total_biaya, (float) $t->total_sebelum_diskon, (float) $t->potongan_diskon]);
        $this->assertEquals(3022, $t->rincian['perjalanan']['total']);
        $this->assertSame(40000.0, (float) Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'Biaya Kerja')->value('total_biaya'));

        $alasan = 'Jarak 3 km, di bawah minimum 5 km: uang transport memakai Biaya mitra Rp 12.000 per orang';
        $this->get('/laporan-admin/' . $l->id)->assertOk()->assertSee($alasan);
        $this->get(route('tagihan-laporan.edit', $l->id))->assertOk()->assertSee($alasan);

        $p = $this->laporan();
        $pratinjau = $this->getJson(route('laporan-admin.pratinjau', $p->id))->assertOk()->assertJsonPath('baris.1.total', 15022);
        $this->assertStringContainsString('di bawah minimum 5 km', implode(' ', $pratinjau->json('peringatan')));
    }

    public function test_toleransi_jarak_hanya_untuk_kendaraan_bukan_ganti_waktu(): void
    {
        $biaya = $this->biaya(10);
        $l = $this->laporan();
        $hitung = function (string $toleransi, bool $baru) use ($l, $biaya) {
            PengaturanTagihan::simpan(['toleransi_jarak_persen' => $toleransi]);
            $r = \App\Services\KendaraanLaporan::rumus($l, $biaya, $baru);

            return [$r['total_kendaraan'], $r['total_waktu'], $r['waktu_list'][0]['menit']];
        };
        // 20 km pp x Rp232 dan 20 km x 1,56 menit x Rp10.000/60
        $this->assertEquals([4640, 5200, 31], $hitung('0', true));
        $this->assertEquals([4872, 5200, 31], $hitung('5', true));
        $this->assertEquals([5568, 5200, 31], $hitung('20', true));
        // rumus lama tetap 5% untuk keduanya: 21 km x 1,56 = 32,76 menit
        $this->assertSame(33.0, (float) $hitung('20', false)[2]);
    }

    public function test_diskon_ganti_waktu_persen_per_laporan(): void
    {
        $this->biaya(10); // BBM 4.872 (toleransi 5%), ganti waktu 5.200
        $p = $this->laporan();
        // dua diskon tersembunyi di balik tombol; terbuka sendiri bila laporannya sudah punya diskon
        $tertutup = '<div class="collapse " id="diskon-' . $p->id . '"';
        $this->masuk(1, 'superadmin')->get('/laporan-admin/create')->assertOk()->assertSee($tertutup, false)
            ->assertSee('Diskon gaji')->assertSee('name="diskon"', false)->assertSee('name="diskon_waktu"', false);
        $p->update(['diskon' => 5]);
        $this->get('/laporan-admin/create')->assertOk()->assertDontSee($tertutup, false)->assertSee('<div class="collapse show" id="diskon-' . $p->id . '"', false);
        $p->update(['diskon' => null]);
        $this->getJson(route('laporan-admin.pratinjau', $p->id) . '?diskon_waktu=25')->assertOk()
            ->assertJsonPath('baris.1.total', 30000 + 4872 + 3900)->assertJsonPath('ringkasan.perjalanan.potongan_waktu', 1300);

        $nilai = fn ($t) => [(float) $t->total_biaya, (float) $t->total_sebelum_diskon, (float) $t->potongan_diskon];
        $this->accept($p, ['diskon_waktu' => 25]);
        $t = $this->transport($p);
        $this->assertSame([38772.0, 40072.0, 1300.0], $nilai($t));
        $this->assertSame(40072.0, \App\Services\DiskonTagihan::hitungBalik($t));
        $catatan = 'Ganti waktu perjalanan Rp 5.200, diskon 25% = -Rp 1.300';
        $this->get('/laporan-admin/' . $p->id)->assertSee($catatan);
        $this->get(route('tagihan-laporan.edit', $p->id))->assertSee($catatan);
        $this->assertSame(40000.0, (float) Tagihan::where('laporan_id', $p->id)->where('nama_biaya', 'Biaya Kerja')->value('total_biaya'), 'biaya kerja tidak ikut');

        // bersama diskon laporan 10%: uang transport 27.000, BBM penuh, ganti waktu 3.900
        $this->accept($l = $this->laporan(), ['diskon' => 10, 'diskon_waktu' => 25]);
        $this->assertSame([35772.0, 40072.0, 4300.0], $nilai($this->transport($l)));
        $this->assertSame(40072.0, \App\Services\DiskonTagihan::hitungBalik($this->transport($l)));

        $this->accept($penuh = $this->laporan(), ['diskon_waktu' => 100]);
        $this->assertSame(34872.0, (float) $this->transport($penuh)->total_biaya);
        $this->accept($tanpa = $this->laporan(), ['diskon_waktu' => '']);
        $this->assertSame([40072.0, 40072.0, 0.0], $nilai($this->transport($tanpa)));
        $this->assertArrayNotHasKey('potongan_waktu', $this->transport($tanpa)->rincian['perjalanan']);

        $salah = $this->laporan();
        $this->put('/laporan-admin/' . $salah->id, ['status' => 'selesai', 'diskon_waktu' => 101])->assertSessionHasErrors('diskon_waktu');
        $this->assertSame('pending', $salah->refresh()->status);

        // rumus lama: kolom tidak tampil & isian diabaikan
        PengaturanTagihan::simpan(['tagihan_baru_aktif' => '0']);
        $this->get('/laporan-admin/create')->assertOk()->assertSee('Diskon gaji')->assertDontSee('name="diskon_waktu"', false);
        $this->accept($a = $this->laporan());
        $this->accept($b = $this->laporan(), ['diskon_waktu' => 50]);
        $this->assertSame((float) $this->transport($a)->total_biaya, (float) $this->transport($b)->total_biaya);
    }

    public function test_batas_atas_dan_bawah_tepat_di_angkanya(): void
    {
        $this->batas(5, 30);
        foreach ([[4.99, self::MITRA], [5, self::GAJI], [5.01, self::GAJI], [29.99, self::GAJI], [30, self::GAJI], [30.01, self::MITRA], [80, self::MITRA]] as [$jarak, $harap]) {
            $this->assertSame($harap, $this->uang($this->terima($jarak)), "jarak {$jarak} km");
        }
        $this->batas(0, 30); // hanya maksimum
        $this->assertSame(self::GAJI, $this->uang($this->terima(1)));
        $jauh = $this->terima(40);
        $this->assertSame(self::MITRA, $this->uang($jauh));
        $this->assertGreaterThan(0, $this->transport($jauh)->rincian['perjalanan']['total']);
        $this->get('/laporan-admin/' . $jauh->id)->assertSee('Jarak 40 km, di atas maksimum 30 km');
    }

    public function test_jarak_kosong_tetap_gaji_transport_dengan_peringatan(): void
    {
        $this->batas(5, 30);
        $this->biaya(0);
        $p = $this->laporan();
        $pratinjau = $this->masuk(1, 'superadmin')->getJson(route('laporan-admin.pratinjau', $p->id))->assertOk()->assertJsonPath('baris.1.total', 30000);
        $this->assertStringContainsString('Jarak tempuh mitra ini belum diisi, jadi batas transport (5–30 km)', implode(' ', $pratinjau->json('peringatan')));
        $this->assertSame(self::GAJI, $this->uang($this->terima(0)));
    }

    public function test_batas_per_mitra_menimpa_batas_umum(): void
    {
        $this->batas(5, 30);
        $this->assertSame(self::GAJI, $this->uang($this->terima(3, ['transport_min_km' => 0])));
        $this->assertSame(self::GAJI, $this->uang($this->terima(40, ['transport_min_km' => null, 'transport_max_km' => 0])));
        $this->assertSame(self::MITRA, $this->uang($this->terima(20, ['transport_max_km' => 15])));
        $this->batas(0);
        $this->assertSame(self::MITRA, $this->uang($this->terima(3, ['transport_min_km' => 4, 'transport_max_km' => null])));
    }

    public function test_tim_dan_diskon(): void
    {
        $this->batas(5);
        $this->biaya(3);
        $l = $this->laporan();
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502, 'helper' => false]);
        $this->accept($l, ['diskon' => 10]);
        // 2 orang x 12.000 x 90%; BBM & ganti waktu tidak kena diskon (seperti sebelumnya)
        $this->assertSame(21600.0, $this->uang($l));
        $this->assertSame(2400.0, (float) $this->transport($l)->potongan_diskon);
    }

    public function test_biaya_mitra_kosong_admin_diminta_mengisi_manual(): void
    {
        $this->batas(5, 30);
        $this->biaya(40, ['transport' => null]);
        $l = $this->laporan();
        // kartu approval: pemberitahuan + kolom isian
        $this->masuk(1, 'superadmin')->get('/laporan-admin/create')->assertOk()->assertSee('name="transport_manual"', false)
            ->assertSee('Jarak 40 km di luar batas transport (5–30 km) dan Biaya Transport mitra belum diisi');
        $this->assertStringContainsString('Isi manual', implode(' ', $this->getJson(route('laporan-admin.pratinjau', $l->id))->json('peringatan')));

        $this->accept($l, ['transport_manual' => 20000])->assertSessionMissing('transportManual');
        $this->assertSame(20000.0, $this->uang($l));
        $this->get('/laporan-admin/' . $l->id)->assertSee('uang transport diisi manual Rp 20.000 per orang');

        // tidak diisi: tetap bisa disetujui, uang transport Rp0, admin diingatkan
        $kosong = $this->laporan();
        $this->accept($kosong)->assertSessionHas('transportManual', ['laporan_id' => $kosong->id, 'jarak' => '40']);
        $this->assertSame(0.0, $this->uang($kosong));
        $this->get('/laporan-admin/create')->assertSee('Uang transport laporan #' . $kosong->id . ' masih Rp 0');
        $this->get('/laporan-admin/' . $kosong->id)->assertSee('Isi manual lewat Ubah tagihan');
        $t = $this->transport($kosong);
        $this->put(route('tagihan-laporan.update', $kosong->id), ['baris' => [['id' => $t->id, 'nama_biaya' => 'Biaya Transport', 'total_biaya' => 90000]]])->assertSessionHas('success');
        $this->get('/laporan-admin/' . $kosong->id)->assertDontSee('Isi manual lewat Ubah tagihan');
        $this->assertSame(90000.0, (float) $t->refresh()->total_biaya);

        // Biaya Transport terisi (termasuk 0 = gratis): isian manual diabaikan & tidak ada pemberitahuan
        $nol = $this->terima(40, ['transport' => 0], ['transport_manual' => 99999]);
        $this->assertSame(0.0, $this->uang($nol));
        $this->biaya(40);
        $this->laporan();
        $this->get('/laporan-admin/create')->assertOk()->assertDontSee('name="transport_manual"', false);
        // di dalam rentang: tidak diminta walau Biaya Transport kosong
        $this->biaya(10, ['transport' => null]);
        $this->get('/laporan-admin/create')->assertOk()->assertDontSee('name="transport_manual"', false);
    }

    public function test_role_tanpa_izin_opsi_tagihan_tidak_bisa_mengisi_manual(): void
    {
        $this->batas(5);
        $this->biaya(3, ['transport' => null]);
        $l = $this->laporan();
        $this->masuk(2, 'operator');
        if (\App\Services\HakAkses::punya('laporan.opsi_tagihan')) {
            $this->markTestSkipped('Operator bawaan punya izin opsi tagihan.');
        }
        $this->put('/laporan-admin/' . $l->id, ['status' => 'selesai', 'transport_manual' => 99999, 'diskon_waktu' => 100])->assertSessionHas('success');
        $this->assertSame(0.0, $this->uang($l));
        $this->assertArrayNotHasKey('potongan_waktu', $this->transport($l)->rincian['perjalanan']);
    }

    public function test_mitra_tidak_terdaftar_memakai_transport_cadangan(): void
    {
        $this->batas(5, 30);
        PengaturanTagihan::simpan(['mitra_luar_transport' => '15000']);
        $isi = ['customer_id' => null, 'mitra_luar_id' => MitraLuar::cariAtauBuat('Pak Budi', '0812-3456')->id, 'alamat_kegiatan' => 'Jl. Luar'];
        foreach ([[2.5, 15000.0], [10, self::GAJI], [45, 15000.0]] as [$jarak, $harap]) {
            $l = $this->laporan($isi);
            $this->accept($l, ['jarak_luar' => $jarak]);
            $this->assertSame($harap, $this->uang($l), "jarak {$jarak} km");
        }
        $this->get(route('mitra-luar.show', $l->refresh()->penagihan_id))->assertOk()->assertSee('di atas maksimum 30 km');
        $this->get(\App\Services\MitraLuarTagihan::tautanInvoice($l->penagihan()->firstOrFail()))->assertOk()->assertDontSee('di atas maksimum');

        // cadangan belum diatur (0): kolom manual muncul
        PengaturanTagihan::simpan(['mitra_luar_transport' => '0']);
        $l = $this->laporan($isi);
        $this->get('/laporan-admin/create')->assertOk()->assertSee('name="transport_manual"', false)->assertSee('Transport cadangan belum diatur');
        $this->accept($l, ['jarak_luar' => 45, 'transport_manual' => 25000]);
        $this->assertSame(25000.0, $this->uang($l));
    }

    public function test_rumus_lama_dan_laporan_bukan_mitra_tidak_terpengaruh(): void
    {
        $baris = fn ($x) => Tagihan::where('laporan_id', $x->id)->orderBy('id')->get(['nama_biaya', 'total_biaya', 'rincian'])->toArray();
        $biasa = ['jenis_kegiatan' => 'perbaikan', 'customer_id' => null, 'jenis_pekerjaan_mitra' => null];
        foreach (['0', '1'] as $mesin) {
            PengaturanTagihan::simpan(['tagihan_baru_aktif' => $mesin]);
            $hasil = [];
            foreach ([[0, 0], [5, 30]] as [$min, $maks]) {
                $this->batas($min, $maks);
                $this->accept($l = $this->laporan($biasa), ['transport' => 'on']);
                $hasil[] = $baris($l);
                if ($mesin === '0') {
                    $hasil[] = $baris($this->terima(3));
                }
            }
            $this->assertEquals(array_slice($hasil, 0, count($hasil) / 2), array_slice($hasil, count($hasil) / 2), 'mesin ' . $mesin);
        }
    }

    public function test_pengaturan_umum_dan_per_mitra_bisa_disimpan(): void
    {
        $tingkat = [['mulai_jam' => 1, 'pengali' => 2]];
        $form = array_intersect_key(PengaturanTagihan::DEFAULTS, array_flip(['pembagi_jam', 'durasi_shift_jam', 'markup_persen', 'toleransi_jarak_persen',
            'menit_per_km_motor', 'menit_per_km_mobil', 'bbm_per_km_motor', 'bbm_per_km_mobil', 'jam_normal_mulai', 'jam_normal_selesai']))
            + ['tagihan_baru_aktif' => '1', 'lembur_tingkat' => $tingkat, 'libur_tingkat' => $tingkat];
        $simpan = fn (array $isi) => $this->masuk(1, 'superadmin')->put(route('pengaturan-tagihan.update'), $isi + $form);
        $nilai = fn () => [PengaturanTagihan::angka('transport_min_km'), PengaturanTagihan::angka('transport_max_km')];

        $simpan(['transport_min_km' => '7.5', 'transport_max_km' => '30'])->assertSessionHas('success');
        $this->assertSame([7.5, 30.0], $nilai());
        $simpan([])->assertSessionHas('success'); // form lama yang masih terbuka tidak mengubah nilainya
        $this->assertSame([7.5, 30.0], $nilai());
        $this->get(route('pengaturan-tagihan.index'))->assertOk()->assertSee('name="transport_min_km"', false)->assertSee('name="transport_max_km"', false)->assertSee('value="7.5"', false);
        $simpan(['transport_min_km' => '-1'])->assertSessionHasErrors('transport_min_km');
        $simpan(['transport_min_km' => '20', 'transport_max_km' => '10'])->assertSessionHasErrors('transport_max_km');
        $simpan(['transport_min_km' => '', 'transport_max_km' => ''])->assertSessionHas('success');
        $this->assertSame([0.0, 0.0], $nilai());

        // menu Biaya: kosong = ikut umum (null), 0 = tanpa batas
        $this->post('/biaya-admin', ['customer_id' => 7, 'transport' => 50000, 'jarak_tempuh' => 3, 'transport_min_km' => '', 'transport_max_km' => ''])->assertSessionHas('success');
        $b = Biaya::where('customer_id', 7)->firstOrFail();
        $this->assertSame([null, null], [$b->transport_min_km, $b->transport_max_km]);
        $ubah = fn (array $isi) => $this->put('/biaya-admin/' . $b->id, $isi + ['transport' => 50000, 'jarak_tempuh' => 3]);
        $ubah(['transport_min_km' => '4', 'transport_max_km' => '0'])->assertSessionHas('success');
        $ubah([])->assertSessionHas('success'); // form lama tanpa kolom ini
        $b->refresh();
        $this->assertSame(['4.00', '0.00'], [(string) $b->transport_min_km, (string) $b->transport_max_km]);
        $ubah(['transport_min_km' => '9', 'transport_max_km' => '8'])->assertSessionHasErrors('transport_max_km');
        $this->get('/biaya-admin/' . $b->id . '/edit')->assertOk()->assertSee('name="transport_min_km"', false)->assertSee('name="transport_max_km"', false);
        $this->get('/biaya-admin/create')->assertOk()->assertSee('name="transport_max_km"', false);
        $this->get('/biaya-admin')->assertOk()->assertSee('batas transport: minimum 4 km')->assertDontSee('Belum diisi');
        $b->update(['transport' => null]);
        $this->get('/biaya-admin')->assertOk()->assertSee('Belum diisi');
    }
}

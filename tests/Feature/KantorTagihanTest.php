<?php

namespace Tests\Feature;

use App\Models\BiayaJarakKantor;
use App\Models\LaporanKantor;
use App\Models\LaporanKerja;
use App\Models\MitraLuar;
use App\Models\Tagihan;
use App\Services\KantorLaporan;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\DataKantor;
use Tests\TestCase;

/**
 * Kantor keberangkatan & jarak per kantor pada tagihan mitra (App\Services\KantorLaporan).
 * Angka ANGKA_LAMA direkam dari kode sebelum fitur ini ada: tanpa data kantor baru, tagihan harus persis sama.
 */
class KantorTagihanTest extends TestCase
{
    use DataKantor;
    use RefreshDatabase;

    /** nama => [total tiap baris tagihan, subtotal kendaraan, ganti waktu per orang, jarak_km] */
    private const ANGKA_LAMA = [
        'lama · sendiri' => [[40577.0, 19930.0], [3859.0], [4071.0], 7.72],
        'lama · tim tiga' => [[121731.0, 62992.0], [3859.0, 10295.0], [4071.0, 3268.0, 5498.0], 7.72],
        'lama · tim diskon' => [[103471.0, 80911.0], [7193.0, 19190.0], [7588.0, 6092.0, 10249.0], 14.39],
        'lama · di luar batas' => [[121731.0, 48119.0], [1733.0, 4622.0], [1828.0, 1467.0, 2469.0], 3.47],
        'lama · laporan lama' => [[40577.0, 28964.0], [5408.0, 5408.0], [6148.0], 11.66],
        'lama · tanpa jarak' => [[121731.0, 36000.0], [], [], 0.0],
        'lama · mitra luar' => [[133904.0, 32316.0], [4620.0, 12326.0], [4874.0, 3913.0, 6583.0], 9.24],
        'baru · sendiri' => [[40000.0, 37681.0], [3859.0], [3822.0], 7.72],
        'baru · tim tiga' => [[120000.0, 117751.0], [5402.0, 10295.0], [3822.0, 3058.0, 5174.0], 7.72],
        'baru · tim diskon' => [[102000.0, 123733.0], [10070.0, 19190.0], [7124.0, 5699.0, 9645.0], 14.39],
        'baru · di luar batas' => [[120000.0, 48460.0], [2426.0, 4622.0], [1716.0, 1373.0, 2323.0], 3.47],
        'baru · laporan lama' => [[40000.0, 46588.0], [5408.0, 5408.0], [5772.0], 11.66],
        'baru · tanpa jarak' => [[120000.0, 90000.0], [], [], 0.0],
        'baru · mitra luar' => [[132000.0, 123226.0], [6468.0, 12326.0], [4576.0, 3661.0, 6195.0], 9.24],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKantor();
    }

    protected function tearDown(): void
    {
        PengaturanTagihan::resetCache();
        parent::tearDown();
    }

    /** Skenario pembanding: [mesin, jarak, tim, isian Setujui, isi laporan, batas minimum]. */
    private function skenario(): array
    {
        $luar = ['customer_id' => null, 'mitra_luar_id' => MitraLuar::cariAtauBuat('Pak Budi', '0812-3456')->id];
        $tim3 = [501 => 'pribadi', 502 => null, 503 => 'mobil'];

        return [
            'sendiri' => [7.35, [501 => 'kantor'], [], [], 0],
            'tim tiga' => [7.35, $tim3, [], [], 0],
            'tim diskon' => [13.7, $tim3, ['diskon' => 15, 'diskon_waktu' => 20], [], 0],
            'di luar batas' => [3.3, $tim3, [], [], 5],
            'laporan lama' => [11.1, [], ['kendaraan' => 2], [], 0],
            'tanpa jarak' => [0, $tim3, [], [], 5],
            'mitra luar' => [0, $tim3, ['jarak_luar' => 8.8, 'markup_luar' => 10], $luar, 0],
        ];
    }

    private function rekamAngka(): array
    {
        $hasil = [];
        foreach (['0', '1'] as $mesin) {
            foreach ($this->skenario() as $nama => [$jarak, $tim, $data, $isi, $min]) {
                PengaturanTagihan::simpan(['tagihan_baru_aktif' => $mesin, 'transport_min_km' => (string) $min]);
                $this->biaya($jarak);
                $this->setujui($l = $this->laporan($tim, $isi), $data);
                $p = $this->transport($l)->rincian['perjalanan'];
                $hasil[($mesin ? 'baru' : 'lama') . ' · ' . $nama] = [
                    Tagihan::where('laporan_id', $l->id)->orderBy('id')->get()->map(fn ($t) => (float) $t->total_biaya)->all(),
                    array_map(fn ($k) => (float) $k['subtotal'], $p['kendaraan_list']), array_map(fn ($w) => (float) $w['waktu'], $p['waktu_list']), (float) $p['jarak_km'],
                ];
            }
        }

        return $hasil;
    }

    public function test_tanpa_data_kantor_angka_persis_sama_dengan_kode_lama(): void
    {
        $this->assertSame(self::ANGKA_LAMA, $this->rekamAngka());
    }

    /** Angka tetap sama selama belum ada jarak cabang: kantor belum ditandai pusat, cabang tanpa jarak, atau migrasi belum dijalankan. */
    public function test_angka_lama_tetap_sama_walau_ada_kantor_dan_absensi(): void
    {
        [$pusat, $cabang] = $this->duaKantor();
        for ($i = 1; $i <= 28; $i++) {
            $tgl = '2026-11-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $this->absen(501, $tgl, $pusat->id);
            $this->absen(502, $tgl, $cabang->id);
            $this->absen(503, $tgl, $cabang->id);
        }
        $this->assertSame(self::ANGKA_LAMA, $this->rekamAngka(), 'jarak cabang belum diisi');
        $this->assertGreaterThan(0, LaporanKantor::where('jarak_cadangan', true)->count());

        $pusat->update(['kantor' => 'cabang']);
        BiayaJarakKantor::query()->delete();
        $this->hari = 14;
        LaporanKerja::query()->delete();
        $this->assertSame(self::ANGKA_LAMA, $this->rekamAngka(), 'kantor pusat belum ditandai');
    }

    /** Bawaan: orang absen / dijadwalkan di cabang dan jarak cabang sudah diisi, tagihan mitra tetap persis angka lama (keputusan owner 30 Des 2026). */
    public function test_saklar_mati_cabang_tidak_mengubah_tagihan_mitra(): void
    {
        $this->assertSame('0', PengaturanTagihan::DEFAULTS['kantor_cabang_aktif']);
        [, $cabang] = $this->duaKantor('0');
        \Illuminate\Support\Facades\DB::table('users')->where('id', 502)->update(['role' => 'magang']);
        \App\Services\DivisiMagang::reset();
        \App\Models\KantorTetap::create(['user_id' => 502, 'area_id' => $cabang->id]); // kantor asal anak magang, hanya untuk PIC-nya
        $this->assertSame($cabang->id, \App\Services\PicMagang::kantorAnggota([502])[502]['area']->id);
        $b = $this->biaya(1);
        BiayaJarakKantor::create(['biaya_id' => $b->id, 'area_id' => $cabang->id, 'jarak_km' => 40]);
        for ($i = 1; $i <= 28; $i++) {
            $tgl = '2026-11-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            foreach ([501, 502, 503] as $id) {
                $this->absen($id, $tgl, $cabang->id);
            }
            \App\Models\JadwalKantor::create(['user_id' => 502, 'tanggal' => $tgl, 'area_id' => $cabang->id, 'oleh' => 503, 'oleh_pic' => true]);
        }
        $this->assertSame(self::ANGKA_LAMA, $this->rekamAngka());
        $this->assertSame(0, LaporanKantor::count());

        // isian kantor tidak tampil, dan isian dari halaman yang masih terbuka diabaikan
        $this->hari = 0;
        LaporanKerja::query()->delete();
        PengaturanTagihan::simpan(['tagihan_baru_aktif' => '1', 'transport_min_km' => '0']);
        $this->biaya(10);
        $l = $this->laporan([501 => 'kantor']);
        $this->masuk(1, 'superadmin')->get('/laporan-admin/create')->assertOk()->assertDontSee('Kantor keberangkatan</strong>', false);
        $this->get('/laporan-admin')->assertOk()->assertDontSee('Semua Kantor');
        LaporanKantor::create(['laporan_id' => $l->id, 'user_id' => '501', 'area_id' => $cabang->id, 'nama' => 'Kantor Cabang', 'pusat' => false, 'sumber' => 'absen']); // sisa saat saklar pernah hidup
        $this->setujui($l, ['koreksi_kantor' => [501 => $cabang->id], 'jarak_kantor' => [$cabang->id => 99]]);
        $this->assertEquals(5250, $this->transport($l)->rincian['perjalanan']['total_kendaraan']);
        $this->assertSame(0, LaporanKantor::count());

        // saklar dihidupkan: laporan berikutnya memakai sistem baru, yang sudah disetujui tidak berubah
        $lama = $this->transport($l)->total_biaya;
        PengaturanTagihan::simpan(['kantor_cabang_aktif' => '1']);
        $m = $this->laporan([501 => 'kantor']);
        $this->setujui($m);
        $this->assertEquals(21000, $this->transport($m)->rincian['perjalanan']['total_kendaraan']); // 40 km dari cabang
        $this->assertEquals($lama, $this->transport($l)->total_biaya);
    }

    public function test_saklar_kantor_cabang_di_pengaturan_tagihan(): void
    {
        $this->masuk(1, 'superadmin')->get(route('pengaturan-tagihan.index'))->assertOk()->assertSee('kantor_cabang_aktif', false);
        $isi = array_intersect_key(PengaturanTagihan::semua(), array_flip(['pembagi_jam', 'jam_normal_mulai', 'jam_normal_selesai', 'durasi_shift_jam', 'markup_persen', 'toleransi_jarak_persen',
            'biaya_waktu_per_menit', 'menit_per_km_motor', 'menit_per_km_mobil', 'bbm_per_km_motor', 'bbm_per_km_mobil', 'transport_min_km', 'transport_max_km']))
            + ['lembur_tingkat' => PengaturanTagihan::tingkat('lembur_tingkat'), 'libur_tingkat' => PengaturanTagihan::tingkat('libur_tingkat')];
        foreach ([['1', '1'], [null, '1'], ['0', '0']] as [$kirim, $harap]) { // null = form lama tanpa kotak ini
            $this->put(route('pengaturan-tagihan.update'), $isi + ($kirim === null ? [] : ['kantor_cabang_aktif' => $kirim]))->assertSessionHasNoErrors()->assertSessionHas('success');
            PengaturanTagihan::resetCache();
            $this->assertSame($harap, PengaturanTagihan::get('kantor_cabang_aktif'));
        }
    }

    public function test_migrasi_belum_dijalankan_perilaku_lama(): void
    {
        app()->instance('kantor.tersedia', false);
        app()->instance('klaim.tersedia', false);
        $this->biaya(10);
        $l = $this->laporan([501 => 'pribadi', 502 => null]);
        $this->masuk(1, 'superadmin')->get('/laporan-admin/create')->assertOk()->assertDontSee('Kantor keberangkatan</strong>', false);
        $this->setujui($l);
        $this->assertSame(0, LaporanKantor::count());
        $this->masuk(1, 'superadmin')->get('/laporan-admin/' . $l->id)->assertOk()->assertDontSee('klaim-kendaraan', false);
        $this->masuk(1, 'superadmin')->get('/laporan-admin')->assertOk();
        $this->masuk(1, 'superadmin')->get('/biaya-admin')->assertOk()->assertDontSee('Belum punya jarak');
        $this->masuk(1, 'superadmin')->put('/laporan-admin/' . $l->id, ['status' => 'cancel']);
        $this->assertSame('pending', $l->fresh()->status);
    }

    /** Pelapor dari pusat 10 km, rekan membawa kendaraan sendiri dari cabang 30 km, rekan kedua menumpang dari cabang. */
    public function test_tim_campuran_dihitung_dari_kantor_masing_masing(): void
    {
        [$pusat, $cabang] = $this->duaKantor();
        $b = $this->biaya(10);
        BiayaJarakKantor::create(['biaya_id' => $b->id, 'area_id' => $cabang->id, 'jarak_km' => 30]);
        foreach (['1', '0'] as $mesin) {
            PengaturanTagihan::simpan(['tagihan_baru_aktif' => $mesin]);
            $l = $this->laporan([501 => 'kantor', 502 => 'pribadi', 503 => null]);
            $tgl = $l->tanggal_kegiatan;
            $this->absen(501, $tgl, $pusat->id);
            $this->absen(502, $tgl, $cabang->id);
            $this->absen(503, $tgl, $cabang->id);
            $this->setujui($l);
            $p = $this->transport($l)->rincian['perjalanan'];
            // toleransi 5%: motor kantor 10 km, motor pribadi 30 km (BBM 250/km, penyusutan 100/km hanya mesin baru)
            $this->assertEquals([5250, $mesin ? 22050 : 15750], array_column($p['kendaraan_list'], 'subtotal'));
            $this->assertSame(['Kantor Pusat', 'Kantor Cabang'], array_column($p['kendaraan_list'], 'kantor'));
            // menit per km motor = 1,56; mesin baru tanpa toleransi
            $f = $mesin ? 1 : 1.05;
            $menit = fn ($km) => PengaturanTagihan::angka('menit_per_km_motor') * $km * 2 * $f;
            $gaji = $mesin ? [10000, 8000, 12000] : array_map(fn ($g) => ($g * 208 + 30000) / 208, [10000, 8000, 12000]);
            $this->assertEquals([round($gaji[0] / 60 * $menit(10)), round($gaji[1] / 60 * $menit(30)), round($gaji[2] / 60 * $menit(30))], array_column($p['waktu_list'], 'waktu'));
            $this->assertStringContainsString('Motor Pribadi', $p['waktu_list'][2]['naik']); // menumpang kendaraan dari kantornya sendiri
            $this->assertEquals([10, 30, 30], LaporanKantor::where('laporan_id', $l->id)->orderBy('user_id')->pluck('jarak_km')->all());
        }
    }

    public function test_batas_km_dicek_per_orang_dari_kantornya(): void
    {
        [$pusat, $cabang] = $this->duaKantor();
        PengaturanTagihan::simpan(['transport_min_km' => '5']);
        $b = $this->biaya(3);
        BiayaJarakKantor::create(['biaya_id' => $b->id, 'area_id' => $cabang->id, 'jarak_km' => 20]);
        $l = $this->laporan([501 => 'kantor', 502 => 'pribadi']);
        $this->absen(501, $l->tanggal_kegiatan, $pusat->id);
        $this->absen(502, $l->tanggal_kegiatan, $cabang->id);
        $this->setujui($l);
        $r = $this->transport($l)->rincian;
        $this->assertEquals([12000, 30000], array_column($r['orang'], 'transport')); // pusat 3 km: Biaya mitra; cabang 20 km: gaji transport
        $this->assertStringContainsString('Kantor Pusat: Jarak 3 km', $r['batas_transport']['alasan']);
        $this->assertStringNotContainsString('Kantor Cabang', $r['batas_transport']['alasan']);
    }

    public function test_jarak_kosong_diperingatkan_dan_bisa_diisi_saat_setujui(): void
    {
        [, $cabang] = $this->duaKantor();
        $b = $this->biaya(10);
        $l = $this->laporan([501 => 'kantor']);
        $this->absen(501, $l->tanggal_kegiatan, $cabang->id);
        $this->masuk(1, 'superadmin')->get('/laporan-admin/create')->assertOk()->assertSee('Jarak dari Kantor Cabang ke mitra ini belum diisi')->assertSee("jarak_kantor[{$cabang->id}]", false);

        $lihat = fn (array $isi) => $this->masuk(1, 'superadmin')->getJson('/laporan-admin/' . $l->id . '/pratinjau?' . http_build_query($isi))->assertOk()->json();
        $kosong = $lihat([]);
        $this->assertStringContainsString('Jarak dari Kantor Cabang ke mitra ini belum diisi; dipakai jarak dari kantor pusat (10 km).', implode(' ', $kosong['peringatan']));
        $this->assertEquals(5250, $kosong['ringkasan']['perjalanan']['total_kendaraan']);
        $this->assertEquals(21000, $lihat(['jarak_kantor' => [$cabang->id => 40]])['ringkasan']['perjalanan']['total_kendaraan']);
        $this->assertSame(0, BiayaJarakKantor::count(), 'pratinjau tidak menyimpan');

        $this->setujui($l, ['jarak_kantor' => [$cabang->id => 40]]);
        $this->assertEquals(21000, $this->transport($l)->rincian['perjalanan']['total_kendaraan']);
        $this->assertEquals(40, BiayaJarakKantor::where('biaya_id', $b->id)->value('jarak_km'));
        $this->assertDatabaseHas('laporan_kantor', ['laporan_id' => $l->id, 'jarak_cadangan' => 0]);

        // sudah ada di menu Biaya: isian dari kartu lain tidak menimpanya
        KantorLaporan::simpanIsian($b, [$cabang->id => 99]);
        $this->assertEquals(40, BiayaJarakKantor::where('biaya_id', $b->id)->value('jarak_km'));
    }

    public function test_admin_mengganti_kantor_dan_operator_tidak_bisa(): void
    {
        [$pusat, $cabang] = $this->duaKantor();
        $b = $this->biaya(10);
        BiayaJarakKantor::create(['biaya_id' => $b->id, 'area_id' => $cabang->id, 'jarak_km' => 30]);
        $isi = ['koreksi_kantor' => [501 => $cabang->id]];

        $l = $this->laporan([501 => 'kantor']);
        $this->absen(501, $l->tanggal_kegiatan, $pusat->id);
        $this->masuk(2, 'operator')->put('/laporan-admin/' . $l->id, $isi + ['status' => 'selesai'])->assertSessionHas('success');
        $this->assertDatabaseHas('laporan_kantor', ['laporan_id' => $l->id, 'area_id' => $pusat->id, 'sumber' => 'absen']);

        $l = $this->laporan([501 => 'kantor']);
        $this->absen(501, $l->tanggal_kegiatan, $pusat->id);
        $this->setujui($l, $isi);
        $k = LaporanKantor::where('laporan_id', $l->id)->first();
        $this->assertSame([$cabang->id, 'admin', 30.0], [$k->area_id, $k->sumber, $k->jarak_km]);
        $this->assertEquals(15750, $this->transport($l)->rincian['perjalanan']['total_kendaraan']);

        // setelah disetujui tidak dibaca ulang walau kantor / jarak berubah
        $total = $this->transport($l)->total_biaya;
        BiayaJarakKantor::query()->update(['jarak_km' => 5]);
        $cabang->update(['nama' => 'Nama Baru']);
        KantorLaporan::catat($l->fresh());
        $this->assertSame('Kantor Cabang', KantorLaporan::untuk($l->fresh())['501']['nama']);
        $this->assertEquals($total, $this->transport($l)->total_biaya);
    }

    public function test_mitra_tidak_terdaftar_satu_jarak_untuk_semua_atau_per_kantor(): void
    {
        [$pusat, $cabang] = $this->duaKantor();
        $isi = ['customer_id' => null, 'mitra_luar_id' => MitraLuar::cariAtauBuat('Pak Budi', '0812-3456')->id];
        foreach ([[['jarak_luar' => 10], [5250, 7350]], [['jarak_luar' => 10, 'jarak_kantor' => [$cabang->id => 20]], [5250, 14700]]] as [$data, $harap]) {
            $l = $this->laporan([501 => 'kantor', 502 => 'pribadi'], $isi);
            $this->absen(501, $l->tanggal_kegiatan, $pusat->id);
            $this->absen(502, $l->tanggal_kegiatan, $cabang->id);
            $this->setujui($l, $data);
            $p = $this->transport($l)->rincian['perjalanan'];
            $this->assertEquals($harap, array_column($p['kendaraan_list'], 'subtotal'));
            $this->assertSame([], $p['peringatan']);
        }
        $this->assertSame(0, BiayaJarakKantor::count());
    }

    public function test_transport_harian_memberi_tahu_bila_dari_kantor_lain(): void
    {
        [$pusat, $cabang] = $this->duaKantor();
        $this->biaya(10);
        $a = $this->laporan([501 => 'kantor']);
        $this->absen(501, $a->tanggal_kegiatan, $pusat->id);
        $this->absen(502, $a->tanggal_kegiatan, $cabang->id);
        $this->setujui($a);
        $b = $this->laporan([501 => 'kantor', 502 => 'pribadi'], ['tanggal_kegiatan' => $a->tanggal_kegiatan, 'jam_mulai' => '13:00:00', 'jam_selesai' => '15:00:00']);
        $pesan = 'Transport hari ini ditagih dari Kantor Pusat, sedangkan laporan ini juga berangkat dari Kantor Cabang';
        $this->masuk(1, 'superadmin')->get('/laporan-admin/create')->assertSee($pesan);
        foreach (['1', '0'] as $mesin) {
            PengaturanTagihan::simpan(['tagihan_baru_aktif' => $mesin]);
            $d = $this->masuk(1, 'superadmin')->getJson('/laporan-admin/' . $b->id . '/pratinjau')->assertOk()->json();
            $this->assertStringContainsString($pesan, implode(' ', $d['peringatan']));
        }
        $this->setujui($b);
        $this->assertSame(0, Tagihan::where('laporan_id', $b->id)->where('nama_biaya', 'like', '%Transport%')->count());
    }
}

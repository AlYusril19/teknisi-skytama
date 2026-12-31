<?php

namespace Tests\Feature;

use App\Models\AbsenArea;
use App\Models\BiayaJarakKantor;
use App\Models\LaporanKantor;
use App\Services\KantorLaporan;
use App\Services\KehadiranLaporan;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\DataKantor;
use Tests\TestCase;

/** Kantor dibaca dari absensi, penanda kantor di area kerja, jarak per kantor di menu Biaya, serta tampilan & filter laporan. */
class KantorLaporanTest extends TestCase
{
    use DataKantor;
    use RefreshDatabase;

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

    private function kantor($l): array
    {
        return KantorLaporan::untuk($l->fresh())->map(fn ($k) => [$k['nama'], $k['sumber']])->all();
    }

    public function test_kantor_dari_absen_tanggal_laporan_absen_terakhir_atau_pusat(): void
    {
        [$pusat, $cabang] = $this->duaKantor();
        $l = $this->laporan([501 => 'kantor', 502 => null, 503 => null], ['tanggal_kegiatan' => '2026-11-20']);
        $this->absen(501, '2026-11-19', $pusat->id);
        $this->absen(501, '2026-11-20', $cabang->id);
        $this->absen(502, '2026-11-11', $pusat->id);
        $this->absen(502, '2026-11-12', $cabang->id);
        $this->absen(502, '2026-11-21', $pusat->id); // sesudah laporan: tidak dipakai
        $this->assertSame(['501' => ['Kantor Cabang', 'absen'], '502' => ['Kantor Cabang', 'terakhir'], '503' => ['Kantor Pusat', 'pusat']], $this->kantor($l));

        KantorLaporan::catat($l);
        $this->masuk(1, 'superadmin')->get('/laporan-admin/' . $l->id)->assertOk()->assertSee('dari absen terakhir 12/11/2026')->assertSee('belum ada absen, dianggap kantor pusat');
        $this->masuk(1, 'superadmin')->getJson('/laporan-admin/' . $l->id)->assertOk()->assertJsonCount(3, 'kantor');
    }

    public function test_absen_tidak_sah_area_lain_dan_shift_malam(): void
    {
        [$pusat, $cabang] = $this->duaKantor();
        $gudang = AbsenArea::create(['nama' => 'Gudang Cabang', 'lat' => -7.9, 'lng' => 112.5, 'radius_m' => 50, 'aktif' => true, 'kantor' => 'bagian', 'kantor_id' => $cabang->id]);
        $magang = AbsenArea::create(['nama' => 'Area Magang', 'lat' => -7.6, 'lng' => 112.5, 'radius_m' => 50, 'aktif' => true, 'divisi' => 'magang']);
        $l = $this->laporan([501 => 'kantor', 502 => null, 503 => null], ['tanggal_kegiatan' => '2026-11-20']);
        $this->absen(501, '2026-11-18', $gudang->id);                                                             // bagian dari cabang
        $this->absen(501, '2026-11-19', $magang->id);                                                             // bukan kantor: dilewati
        $this->absen(501, '2026-11-20', $pusat->id, ['masuk_sah' => 'menunggu']);                                 // belum disetujui
        $this->absen(502, '2026-11-20', $cabang->id, ['masuk_sah' => 'disetujui', 'masuk_alasan' => 'di luar area (2.300 m)']); // area terdekat, bukan kantornya
        $this->absen(503, '2026-11-20', $cabang->id, ['masuk_sah' => 'disetujui', 'masuk_alasan' => 'wajah tidak dikenali']);
        $this->assertSame(['501' => ['Kantor Cabang', 'terakhir'], '502' => ['Kantor Pusat', 'pusat'], '503' => ['Kantor Cabang', 'absen']], $this->kantor($l));

        // shift malam 25-26 Nov di cabang, laporan pukul 01.00 tanggal 26
        $m = $this->laporan([501 => 'kantor'], ['tanggal_kegiatan' => '2026-11-26', 'jam_mulai' => '01:00:00', 'jam_selesai' => '03:00:00']);
        $this->absen(501, '2026-11-25', $cabang->id, ['jadwal_mulai' => '2026-11-25 22:00:00', 'jadwal_selesai' => '2026-11-26 06:00:00']);
        $this->absen(501, '2026-11-26', $pusat->id);
        $this->assertSame(['501' => ['Kantor Cabang', 'absen']], $this->kantor($m));
    }

    public function test_kantor_dicatat_saat_laporan_disimpan_dan_saat_digabungi(): void
    {
        [, $cabang] = $this->duaKantor();
        $this->absen(501, now()->toDateString(), $cabang->id);
        $isi = ['jenis_kegiatan' => 'psb', 'keterangan_kegiatan' => 'pasang baru', 'alamat_kegiatan' => 'Jl. Uji', 'tanggal_kegiatan' => now()->toDateString(),
            'jam_mulai' => '08:00', 'jam_selesai' => '10:00', 'status' => 'draft', 'teknisi_ids' => [502]];
        $this->masuk(501, 'staff')->post('/laporan', $isi)->assertSessionHasNoErrors()->assertRedirect(route('laporan.index'));
        $l = \App\Models\LaporanKerja::latest('id')->firstOrFail();
        $this->assertSame(['501' => 'absen', '502' => 'pusat'], LaporanKantor::where('laporan_id', $l->id)->orderBy('user_id')->pluck('sumber', 'user_id')->all());

        KehadiranLaporan::gabung($l, '503', false, [], $l->waktuMulai()->addHour(), $l->waktuSelesai()->addHour(), null);
        $this->assertSame(3, LaporanKantor::where('laporan_id', $l->id)->count());

        // rekan dilepas dari laporan: baris kantornya ikut hilang
        $this->masuk(501, 'staff')->put('/laporan/' . $l->id, array_diff_key($isi, ['teknisi_ids' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(['501'], LaporanKantor::where('laporan_id', $l->id)->pluck('user_id')->all());
    }

    public function test_daftar_laporan_menampilkan_dan_menyaring_kantor(): void
    {
        $l1 = $this->laporan([501 => 'kantor'], ['keterangan_kegiatan' => 'kegiatan-satu']);
        $this->masuk(1, 'superadmin')->get('/laporan-admin')->assertOk()->assertDontSee('Semua Kantor'); // satu kantor / belum ada: tampilan lama
        [$pusat, $cabang] = $this->duaKantor();
        $l2 = $this->laporan([502 => 'kantor', 503 => null], ['keterangan_kegiatan' => 'kegiatan-dua']);
        $this->absen(503, $l2->tanggal_kegiatan, $cabang->id);
        KantorLaporan::catat($l1);
        KantorLaporan::catat($l2);
        \App\Models\LaporanKerja::query()->update(['status' => 'selesai']); // daftar hanya memuat laporan selesai
        $this->masuk(1, 'superadmin')->get('/laporan-admin')->assertOk()->assertSee('Semua Kantor')->assertSee('kegiatan-satu')->assertSee('kegiatan-dua');
        $this->get('/laporan-admin?kantor=' . $cabang->id)->assertOk()->assertDontSee('kegiatan-satu')->assertSee('kegiatan-dua')->assertSee('Kantor Pusat, Kantor Cabang');
        $this->get('/laporan-admin?kantor=999')->assertOk()->assertSee('kegiatan-satu');
    }

    public function test_penanda_kantor_di_area_absensi(): void
    {
        PengaturanTagihan::simpan(['kantor_cabang_aktif' => '1']);
        $area = fn (string $nama, array $isi = []) => $isi + ['nama' => $nama, 'titik' => '-7.5,112.5', 'radius_m' => 100, 'aktif' => 1];
        $this->masuk(1, 'superadmin');
        $this->post('/absensi-area', $area('Pusat'))->assertSessionHas('success');
        $pusat = AbsenArea::firstWhere('nama', 'Pusat');
        $this->assertSame('pusat', $pusat->kantor, 'area pertama otomatis kantor pusat');
        $this->post('/absensi-area', $area('Cabang', ['kantor' => 'cabang']))->assertSessionHas('success', fn ($p) => str_contains($p, 'Isi jarak tiap mitra'));
        $cabang = AbsenArea::firstWhere('nama', 'Cabang');
        $this->post('/absensi-area', $area('Gudang', ['kantor' => 'bagian:' . $cabang->id]))->assertSessionHas('success');
        $this->assertSame($cabang->id, KantorLaporan::kantorArea(AbsenArea::firstWhere('nama', 'Gudang')->id)->id);
        $this->assertSame(['Pusat', 'Cabang'], KantorLaporan::daftar()->pluck('nama')->values()->all());

        // pusat & induk yang masih dipakai tidak bisa dilepas atau dihapus
        $this->put('/absensi-area/' . $pusat->id, $area('Pusat', ['kantor' => 'bukan']))->assertSessionHasErrors('kantor');
        $this->delete('/absensi-area/' . $pusat->id)->assertSessionHas('error');
        $this->put('/absensi-area/' . $cabang->id, $area('Cabang', ['kantor' => 'bukan']))->assertSessionHasErrors('kantor');
        $this->delete('/absensi-area/' . $cabang->id)->assertSessionHas('error');
        $this->assertSame(3, AbsenArea::count());
        $this->put('/absensi-area/' . $pusat->id, $area('Pusat Baru Nama'))->assertSessionHas('success'); // tanpa isian kantor: penandanya tetap
        $this->assertSame('pusat', $pusat->fresh()->kantor);

        // memindah kantor pusat: yang lama menjadi cabang
        $this->put('/absensi-area/' . $cabang->id, $area('Cabang', ['kantor' => 'pusat']))->assertSessionHas('success', fn ($p) => str_contains($p, 'Periksa lagi jarak'));
        $this->assertSame(['cabang', 'pusat'], [$pusat->fresh()->kantor, $cabang->fresh()->kantor]);
        $this->get('/absensi?tab=area')->assertOk()->assertSee('Bagian dari Cabang');
    }

    public function test_jarak_per_kantor_di_menu_biaya(): void
    {
        [, $cabang] = $this->duaKantor();
        $this->masuk(1, 'superadmin');
        $isi = ['customer_id' => 7, 'jam_kerja' => 0, 'jam_lembur' => 0, 'kabel' => 0, 'transport' => 12000, 'jarak_tempuh' => 10];
        $this->get('/biaya-admin/create')->assertOk()->assertSee('Jarak dari Kantor Pusat')->assertSee("jarak_kantor[{$cabang->id}]", false)->assertSee('data-lihat-rute="-7.9,112.5"', false);
        $this->post('/biaya-admin', $isi + ['titik' => 'https://maps.google.com/?q=-7.61,112.52', 'jarak_kantor' => [$cabang->id => '']])->assertSessionHas('success');
        $b = \App\Models\Biaya::firstWhere('customer_id', 7);
        $this->assertEquals([-7.61, 112.52], [(float) $b->lat, (float) $b->lng]);
        $this->assertSame(0, BiayaJarakKantor::count());
        $this->get('/biaya-admin?belum=' . $cabang->id)->assertOk()->assertSee('Kantor Cabang (1)')->assertSee('Mitra Uji');

        unset($isi['customer_id']);
        $this->put('/biaya-admin/' . $b->id, $isi + ['titik' => 'bukan titik'])->assertSessionHasErrors('titik');
        $this->put('/biaya-admin/' . $b->id, $isi + ['jarak_kantor' => [$cabang->id => 5000]])->assertSessionHasErrors('jarak_kantor.' . $cabang->id);
        $this->put('/biaya-admin/' . $b->id, $isi + ['jarak_kantor' => [$cabang->id => 22.5]])->assertSessionHas('success');
        $this->assertEquals(22.5, $b->jarakKantor()->value('jarak_km'));
        $this->assertEquals(-7.61, (float) $b->fresh()->lat, 'titik tidak dikirim = tidak berubah');
        $this->get('/biaya-admin?belum=' . $cabang->id)->assertOk()->assertSee('Semua mitra sudah punya jarak dari Kantor Cabang');
        $this->put('/biaya-admin/' . $b->id, $isi + ['jarak_kantor' => [$cabang->id => '']])->assertSessionHas('success');
        $this->assertSame(0, BiayaJarakKantor::count());
        $this->assertEquals(10, $b->fresh()->jarak_tempuh);
    }

    /** Staf pusat ditugaskan absen di cabang: transportnya tetap dari kantor pusat (keputusan owner 29 Des 2026). */
    public function test_kantor_tetap_mengalahkan_absen_di_kantor_lain(): void
    {
        [$pusat, $cabang] = $this->duaKantor();
        $b = $this->biaya(3);
        BiayaJarakKantor::create(['biaya_id' => $b->id, 'area_id' => $cabang->id, 'jarak_km' => 20]);
        PengaturanTagihan::simpan(['transport_min_km' => '5']);
        $l = $this->laporan([501 => 'kantor', 502 => 'pribadi']);
        $this->absen(501, $l->tanggal_kegiatan, $cabang->id);
        $this->absen(502, $l->tanggal_kegiatan, $cabang->id);
        KantorLaporan::catat($l); // laporan sudah dikirim sebelum kantor tetapnya diisi

        $simpan = fn (array $isi) => $this->masuk(1, 'superadmin')->post('/absensi-kantor-tetap', ['kantor_tetap' => $isi]);
        $this->masuk(1, 'superadmin')->get('/absensi?tab=area')->assertOk()->assertSee('Kantor tetap staf')->assertSee('kantor_tetap[501]', false);
        $simpan([501 => $pusat->id, 502 => '', 503 => ''])->assertSessionHas('success');
        $this->assertSame([501 => $pusat->id], KantorLaporan::tetap()->all());
        $this->assertDatabaseHas('audit_log', ['aksi' => 'absensi.kantor_tetap']);
        $this->assertSame(['501' => ['Kantor Pusat', 'tetap'], '502' => ['Kantor Cabang', 'absen']], $this->kantor($l));
        $this->get('/laporan-admin/create')->assertOk()->assertSee('kantor tetap');

        // 501 dihitung 3 km dari pusat (di bawah minimum: Biaya Transport mitra), 502 20 km dari cabang (gaji transport)
        $this->setujui($l);
        $r = $this->transport($l)->rincian;
        $this->assertEquals([12000, 30000], array_column($r['orang'], 'transport'));
        $this->assertSame(['Kantor Pusat', 'Kantor Cabang'], array_column($r['perjalanan']['kendaraan_list'], 'kantor'));

        // laporan yang sudah disetujui tidak berubah; laporan berikutnya mengikuti absen lagi
        $simpan([501 => ''])->assertSessionHas('success');
        $this->assertSame('tetap', KantorLaporan::untuk($l->fresh())['501']['sumber']);
        $m = $this->laporan([501 => 'kantor']);
        $this->absen(501, $m->tanggal_kegiatan, $cabang->id);
        $this->assertSame(['501' => ['Kantor Cabang', 'absen']], $this->kantor($m));
    }

    public function test_kantor_tetap_admin_masih_bisa_ganti_dan_kantor_terpakai_tidak_bisa_dihapus(): void
    {
        [$pusat, $cabang] = $this->duaKantor();
        $this->biaya(10);
        $this->masuk(1, 'superadmin')->post('/absensi-kantor-tetap', ['kantor_tetap' => [501 => $cabang->id]])->assertSessionHas('success');
        $l = $this->laporan([501 => 'kantor']);
        $this->setujui($l, ['koreksi_kantor' => [501 => $pusat->id]]);
        $this->assertDatabaseHas('laporan_kantor', ['laporan_id' => $l->id, 'area_id' => $pusat->id, 'sumber' => 'admin']);

        $this->delete('/absensi-area/' . $cabang->id)->assertSessionHas('error', fn ($p) => str_contains($p, 'kantor tetap 1 staf'));
        $this->post('/absensi-kantor-tetap', ['kantor_tetap' => [501 => 999]])->assertSessionHasErrors('kantor_tetap.501');
        $this->assertSame([501 => $cabang->id], KantorLaporan::tetap()->all());

        // tanpa izin absen.kelola ditolak
        $this->masuk(2, 'operator')->post('/absensi-kantor-tetap', ['kantor_tetap' => [501 => $pusat->id]]);
        $this->masuk(501, 'staff')->post('/absensi-kantor-tetap', ['kantor_tetap' => [501 => $pusat->id]]);
        $this->assertSame([501 => $cabang->id], \App\Models\KantorTetap::pluck('area_id', 'user_id')->all());

        // tabelnya belum dimigrasi: mengikuti absen seperti biasa
        app()->instance('kantor.tetap.tersedia', false);
        KantorLaporan::lupakan();
        $this->masuk(1, 'superadmin')->get('/absensi?tab=area')->assertOk()->assertDontSee('Kantor tetap staf');
        $this->assertSame(['501' => ['Kantor Pusat', 'pusat']], $this->kantor($this->laporan([501 => 'kantor'])));
    }
}

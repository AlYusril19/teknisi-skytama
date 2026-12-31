<?php

namespace Tests\Feature;

use App\Models\Biaya;
use App\Models\BiayaJarakKantor;
use App\Models\LaporanKendaraan;
use App\Models\LaporanKerja;
use App\Models\Reimburse;
use App\Services\KlaimKendaraan;
use App\Services\PengaturanTagihan;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\DataKantor;
use Tests\TestCase;

/** Klaim reimburse kendaraan pribadi oleh admin, dan nasib pengajuan lama dari form laporan. */
class KlaimKendaraanTest extends TestCase
{
    use DataKantor;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKantor();
        $this->biaya(10);
    }

    protected function tearDown(): void
    {
        PengaturanTagihan::resetCache();
        parent::tearDown();
    }

    private function klaim(LaporanKerja $l, int $uid, $km, $nominal, int $admin = 1, string $role = 'superadmin')
    {
        return $this->masuk($admin, $role)->post('/laporan-admin/' . $l->id . '/klaim-kendaraan', ['user_id' => (string) $uid, 'jarak_km' => $km, 'nominal' => $nominal]);
    }

    private function nota(LaporanKerja $l, int $uid, string $status): Reimburse
    {
        return Reimburse::create(['laporan_id' => $l->id, 'user_id' => (string) $uid, 'kendaraan_id' => $this->kendaraan['pribadi']->id, 'jenis' => 'bbm', 'nominal' => 25000,
            'foto_nota' => 'nota_reimburse/lama.jpg', 'status' => $status, 'nominal_disetujui' => $status === 'diajukan' ? null : 25000]);
    }

    public function test_klaim_dari_kantor_pembawa_sekali_saja_dan_siap_dicairkan(): void
    {
        [, $cabang] = $this->duaKantor();
        BiayaJarakKantor::create(['biaya_id' => Biaya::value('id'), 'area_id' => $cabang->id, 'jarak_km' => 30]);
        $l = $this->laporan([501 => 'kantor', 502 => 'pribadi', 503 => null]);
        $this->absen(502, $l->tanggal_kegiatan, $cabang->id);
        $this->klaim($l, 502, 30, 21000)->assertSessionHas('error'); // belum disetujui
        $this->setujui($l, ['diskon' => 50, 'diskon_waktu' => 50])->assertSessionHas('klaimKendaraan', $l->id);
        $this->assertSame(0, Reimburse::count(), 'tidak pernah otomatis');
        $tagihan = $l->tagihan()->pluck('total_biaya')->all();

        // 30 km x 2 x (BBM 250 + penyusutan 100); tanpa toleransi, ganti waktu, maupun diskon mitra
        $d = KlaimKendaraan::daftar($l->fresh());
        $this->assertCount(1, $d); // kendaraan kantor & "Bersama" tidak dapat
        $this->assertSame(['502', 30.0, 21000.0, 'Kantor Cabang', 'belum'], [$d[0]['user_id'], $d[0]['km'], $d[0]['nominal'], $d[0]['kantor'], $d[0]['keadaan']]);
        $this->masuk(1, 'superadmin')->get('/laporan-admin/' . $l->id)->assertOk()->assertSee('Klaim kendaraan pribadi')->assertSee('value="21000"', false);

        $this->klaim($l, 503, 30, 1000)->assertSessionHas('error');
        $this->klaim($l, 501, 30, 1000)->assertSessionHas('error');
        $this->klaim($l, 502, 30, 21000)->assertSessionHas('success');
        $this->klaim($l, 502, 30, 21000)->assertSessionHas('error', 'Kendaraan ini sudah diklaim.');
        $r = Reimburse::sole();
        $this->assertSame(['502', 'disetujui', 21000.0, null], [$r->user_id, $r->status, (float) $r->nominal_disetujui, $r->pencairan_id]);
        $this->assertEquals($tagihan, $l->tagihan()->pluck('total_biaya')->all(), 'tagihan mitra tidak berubah');
        $this->get('/laporan-admin/' . $l->id)->assertSee('Sudah diklaim')->assertDontSee('data-tarif-klaim="', false);
        $this->get('/reimburse-admin?status=disetujui')->assertOk()->assertSee('Batalkan klaim');
        $this->get('/reimburse-admin/teknisi/502')->assertOk();
        $this->masuk(502, 'staff')->get('/reimburse-saya')->assertOk()->assertSee('dari laporan #' . $l->id);
    }

    public function test_kunci_unik_mencegah_klaim_bersamaan(): void
    {
        $l = $this->laporan([501 => 'pribadi']);
        $this->setujui($l);
        $this->assertInstanceOf(Reimburse::class, KlaimKendaraan::klaim($l, '501', 10, 7000));
        $this->expectException(QueryException::class);
        Reimburse::create(['laporan_id' => $l->id, 'user_id' => '501', 'jenis' => 'bbm', 'nominal' => 1, 'status' => 'disetujui', 'klaim_kunci' => Reimburse::value('klaim_kunci')]);
    }

    public function test_nominal_dikoreksi_dan_isian_diperiksa(): void
    {
        $l = $this->laporan([501 => 'pribadi']);
        $this->setujui($l);
        $this->klaim($l, 501, '', 5000)->assertSessionHasErrors('jarak_km');
        $this->klaim($l, 501, 0, 5000)->assertSessionHasErrors('jarak_km');
        $this->klaim($l, 501, 10, '')->assertSessionHasErrors('nominal');
        $this->klaim($l, 501, 10, 6000000)->assertSessionHasErrors('nominal');
        $this->klaim($l, 501, 10, 9500)->assertSessionHas('success');
        $r = Reimburse::sole();
        $this->assertEquals([7000, 9500, 7000], [$r->nominal, $r->nominal_disetujui, $r->klaim['hitungan']]);
    }

    public function test_tanpa_izin_ditolak(): void
    {
        $l = $this->laporan([501 => 'pribadi']);
        $this->setujui($l);
        $this->klaim($l, 501, 10, 7000, 2, 'operator');
        $this->klaim($l, 501, 10, 7000, 501, 'staff');
        $this->assertSame(0, Reimburse::count());
        $this->masuk(2, 'operator')->get('/laporan-admin/' . $l->id)->assertOk()->assertDontSee('Klaim kendaraan pribadi');
    }

    public function test_laporan_dibatalkan_klaim_ikut_batal_kecuali_sudah_dicairkan(): void
    {
        $l = $this->laporan([501 => 'pribadi', 502 => 'mobil']);
        $this->setujui($l);
        $this->klaim($l, 501, 10, 7000)->assertSessionHas('success');
        $this->klaim($l, 502, 10, 9000)->assertSessionHas('success');
        Reimburse::where('user_id', '502')->update(['status' => 'dicairkan']);
        $this->masuk(1, 'superadmin')->put('/laporan-admin/' . $l->id, ['status' => 'cancel']);
        $this->assertSame('pending', $l->fresh()->status);
        $this->assertSame(['502'], Reimburse::pluck('user_id')->all());

        // disetujui lagi: yang batal bisa diklaim lagi, yang sudah dicairkan tidak bisa dobel
        $this->setujui($l->fresh());
        $this->klaim($l, 501, 10, 7000)->assertSessionHas('success');
        $this->klaim($l, 502, 10, 9000)->assertSessionHas('error', 'Kendaraan ini sudah diklaim.');

        // tombol Batalkan klaim di menu Reimburse
        $this->put('/reimburse-admin/' . Reimburse::where('user_id', '501')->value('id'), ['aksi' => 'batal'])->assertSessionHas('success');
        $this->assertSame('belum', KlaimKendaraan::daftar($l->fresh())->firstWhere('user_id', '501')['keadaan']);
    }

    public function test_bukan_mitra_jarak_diisi_admin(): void
    {
        $l = $this->laporan([501 => 'pribadi'], ['jenis_kegiatan' => 'psb', 'jenis_pekerjaan_mitra' => null, 'customer_id' => null]);
        $this->masuk(1, 'superadmin')->get('/laporan-admin/create?kelompok=biasa')->assertOk();
        $this->setujui($l);
        $d = KlaimKendaraan::daftar($l->fresh())->sole();
        $this->assertSame([null, null], [$d['km'], $d['nominal']]);
        $this->klaim($l, 501, 4, 2800)->assertSessionHas('success');
        $this->assertEquals(2800, Reimburse::sole()->nominal);
    }

    public function test_penyusutan_kosong_hanya_bbm(): void
    {
        $this->kendaraan['pribadi']->update(['penyusutan_per_km' => null]);
        $l = $this->laporan([501 => 'pribadi']);
        $this->setujui($l);
        $this->assertEquals(5000, KlaimKendaraan::daftar($l->fresh())->sole()['nominal']);
        $this->masuk(1, 'superadmin')->get('/laporan-admin/' . $l->id)->assertSee('Penyusutan per km kendaraan ini belum diisi');
    }

    public function test_nota_lama_teknisi_tidak_didobel(): void
    {
        $l = $this->laporan([501 => 'pribadi', 502 => 'mobil']);
        $nota = $this->nota($l, 501, 'diajukan');
        $this->setujui($l);
        $this->klaim($l, 501, 10, 7000)->assertSessionHas('error');
        $nota->update(['status' => 'disetujui']);
        $this->klaim($l, 501, 10, 7000)->assertSessionHas('error', 'Kendaraan ini sudah diklaim.');
        $nota->update(['status' => 'ditolak']);
        $this->klaim($l, 501, 10, 7000)->assertSessionHas('success');
        $this->masuk(1, 'superadmin')->put('/laporan-admin/' . $l->id, ['status' => 'cancel']);
        $this->assertSame([$nota->id], Reimburse::pluck('id')->all(), 'nota teknisi tidak ikut dihapus');
    }

    public function test_pengajuan_lama_selamat_saat_laporan_diedit(): void
    {
        Storage::fake('public');
        $isi = ['jenis_kegiatan' => 'mitra', 'jenis_pekerjaan_mitra' => 'perbaikan', 'customer_id' => 7, 'keterangan_kegiatan' => 'uji', 'alamat_kegiatan' => 'Jl. Uji',
            'tanggal_kegiatan' => now()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '10:00', 'status' => 'draft'];
        $l = $this->laporan([501 => 'pribadi', 502 => 'mobil'], ['status' => 'reject']);
        $this->nota($l, 501, 'diajukan');
        $this->nota($l, 502, 'disetujui');
        $sebelum = Reimburse::orderBy('id')->get()->toArray();
        $this->masuk(501, 'staff')->get('/laporan/' . $l->id . '/edit')->assertOk()->assertDontSee('reimburse[', false);

        // kendaraan kantor, rekan dilepas, kiriman nota dari form lama, lalu jenis kegiatan diganti
        $this->put('/laporan/' . $l->id, $isi + ['kendaraan_id' => $this->kendaraan['kantor']->id,
            'reimburse' => [501 => ['nominal' => 90000, 'nota' => UploadedFile::fake()->image('n.jpg')]]])->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($p) => str_contains($p, 'Nota BBM kendaraan pribadi tidak disimpan'));
        $this->put('/laporan/' . $l->id, ['jenis_kegiatan' => 'psb'] + $isi)->assertSessionHasNoErrors();
        $this->assertFalse((bool) $l->fresh()->kendaraan_per_orang);
        $this->assertSame(0, LaporanKendaraan::where('laporan_id', $l->id)->count());
        $this->assertEquals($sebelum, Reimburse::orderBy('id')->get()->toArray());

        // menghapus laporan akan ikut menghapus reimburse: ditahan
        $this->delete('/laporan/' . $l->id)->assertSessionHas('error');
        $this->assertSame(2, Reimburse::count());
    }

    public function test_kendaraan_dicatat_untuk_kegiatan_bukan_mitra(): void
    {
        $this->masuk(501, 'staff')->post('/laporan', ['jenis_kegiatan' => 'psb', 'keterangan_kegiatan' => 'uji', 'alamat_kegiatan' => 'Jl. Uji', 'tanggal_kegiatan' => now()->toDateString(),
            'jam_mulai' => '08:00', 'jam_selesai' => '10:00', 'status' => 'pending', 'kendaraan_id' => $this->kendaraan['pribadi']->id])->assertSessionHasNoErrors();
        $l = LaporanKerja::latest('id')->firstOrFail();
        $this->assertTrue((bool) $l->kendaraan_per_orang);
        $this->masuk(1, 'superadmin')->get('/laporan-admin/create?kelompok=biasa')->assertOk()->assertSee('Kendaraan (input teknisi)');
    }

    public function test_reimburse_saya_hanya_kendaraan_kantor(): void
    {
        Storage::fake('public');
        $isi = fn (string $k) => ['kendaraan_id' => $this->kendaraan[$k]->id, 'tanggal_beli' => now()->toDateString(), 'nominal' => 20000, 'foto_nota' => UploadedFile::fake()->image('n.jpg')];
        $this->masuk(501, 'staff')->get('/reimburse-saya')->assertOk()->assertSee('Motor Kantor')->assertDontSee('Motor Pribadi');
        $this->post('/reimburse-saya', $isi('pribadi'))->assertSessionHasErrors('kendaraan_id');
        $this->post('/reimburse-saya', $isi('kantor'))->assertSessionHasNoErrors();

        // pengajuan lama untuk kendaraan pribadi masih bisa diperbaiki
        $lama = Reimburse::create(['user_id' => '501', 'kendaraan_id' => $this->kendaraan['pribadi']->id, 'jenis' => 'bbm', 'nominal' => 15000, 'status' => 'ditolak', 'tanggal_beli' => now()->toDateString()]);
        $this->get('/reimburse-saya')->assertOk()->assertSee('Motor Pribadi');
        $this->put('/reimburse-saya/' . $lama->id, $isi('pribadi'))->assertSessionHasNoErrors();
        $this->assertSame('diajukan', $lama->fresh()->status);
    }
}

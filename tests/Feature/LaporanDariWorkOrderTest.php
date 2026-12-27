<?php

namespace Tests\Feature;

use App\Models\JenisPekerjaan;
use App\Models\LaporanKehadiran;
use App\Models\LaporanKerja;
use App\Models\Pengaturan;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPelanggan;
use App\Services\AlurWorkOrder;
use App\Services\LaporanDariWorkOrder;
use App\Services\PengaturanTagihan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** C4: draf laporan kerja otomatis saat WO selesai (RANCANGAN-P1 §4.1, keputusan K-1 & K-2). */
class LaporanDariWorkOrderTest extends TestCase
{
    use RefreshDatabase;

    private const PIC = 711;
    private const REKAN = 712;
    private const HELPER = 713;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        PengaturanTagihan::resetCache();
        foreach ([self::PIC => 'staff', self::REKAN => 'staff', self::HELPER => 'magang'] as $id => $role) {
            User::forceCreate(['id' => $id, 'name' => "U{$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role]);
        }
        session(['user_id' => self::PIC, 'user_name' => 'PIC Uji', 'user_role' => 'staff']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        PengaturanTagihan::resetCache();
        parent::tearDown();
    }

    private function wo(string $jenis = 'perbaikan'): WorkOrder
    {
        $wo = WorkOrder::create([
            'nomor' => 'WO-U' . random_int(100000, 999999),
            'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', $jenis)->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'internet mati', 'status' => 'baru',
        ]);
        WorkOrderPelanggan::create(['work_order_id' => $wo->id, 'billing_customer_id' => 55,
            'snapshot' => ['kode' => 'PLG001', 'nama' => 'Budi Uji', 'alamat' => 'Jl. Melati 3', 'desa' => 'Sukamaju', 'layanan' => ['paket' => 'Home 20M']], 'manual' => false]);

        return $wo;
    }

    private function saatnya(string $waktu): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 ' . $waktu));
    }

    /** PIC ambil 08:00, rekan & helper gabung, mulai 08:10, selesai 10:30. */
    private function kerjakan(WorkOrder $wo, bool $rekanTelat = false): WorkOrder
    {
        $this->saatnya('08:00');
        AlurWorkOrder::ambil($wo, self::PIC);
        AlurWorkOrder::gabung($wo->fresh(), self::HELPER);
        if (! $rekanTelat) {
            AlurWorkOrder::gabung($wo->fresh(), self::REKAN);
        }
        $this->saatnya('08:10');
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');
        if ($rekanTelat) {
            $this->saatnya('09:15');
            AlurWorkOrder::gabung($wo->fresh(), self::REKAN);
        }
        $this->saatnya('10:30');
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'selesai', 'konektor diganti');

        return $wo->fresh();
    }

    public function test_saklar_mati_tidak_membuat_draf(): void
    {
        PengaturanTagihan::simpan(['laporan_draf_otomatis_wo' => '0']);
        $wo = $this->kerjakan($this->wo());

        $this->assertSame('selesai', $wo->status);
        $this->assertNull($wo->laporan_kerja_id);
        $this->assertSame(0, LaporanKerja::count());
    }

    public function test_saklar_bawaan_aktif_membuat_satu_draf_lengkap(): void
    {
        $this->assertSame('1', PengaturanTagihan::DEFAULTS['laporan_draf_otomatis_wo']);
        $wo = $this->kerjakan($this->wo());

        $l = LaporanKerja::findOrFail($wo->laporan_kerja_id);
        $this->assertSame('draft', $l->status, 'tidak pernah otomatis terkirim');
        $this->assertSame(self::PIC, (int) $l->user_id);
        $this->assertSame('perbaikan', $l->jenis_kegiatan);
        $this->assertNull($l->customer_id, 'customer_id (mitra Gudang) tidak diisi dari WO');
        $this->assertSame('2026-12-03', Carbon::parse($l->tanggal_kegiatan)->toDateString());
        $this->assertSame(['08:10', '10:30'], [substr($l->jam_mulai, 0, 5), substr($l->jam_selesai, 0, 5)]);
        $this->assertSame('2026-12-03', Carbon::parse($l->tanggal_selesai)->toDateString());
        $this->assertStringContainsString('[' . $wo->nomor . ']', $l->keterangan_kegiatan);
        $this->assertStringContainsString('Hasil: konektor diganti', $l->keterangan_kegiatan);
        $this->assertStringContainsString('Jl. Melati 3', $l->alamat_kegiatan);

        $tag = Teknisi::where('laporan_id', $l->id)->pluck('helper', 'teknisi_id')->map(fn ($h) => (bool) $h)->all();
        $this->assertEquals([self::REKAN => false, self::HELPER => true], $tag, 'rekan ter-tag, helper ditandai helper, PIC tidak ditag');
        $this->assertSame(0, LaporanKehadiran::where('laporan_id', $l->id)->count(), 'ikut dari awal = ikut jam laporan');
        $this->assertTrue($wo->log()->where('aksi', 'laporan')->exists());
    }

    public function test_jenis_aktivasi_kembali_tersedia_dan_jadi_laporan_pemasangan(): void
    {
        $jenis = JenisPekerjaan::where('kode', 'aktivasi_kembali')->firstOrFail();
        $this->assertTrue($jenis->aktif);
        $this->assertTrue($jenis->perlu_pelanggan);
        $this->assertSame((int) JenisPekerjaan::max('urutan'), $jenis->urutan, 'ditaruh paling akhir, urutan lama tidak berubah');
        $this->assertSame(1, JenisPekerjaan::where('kode', 'instalasi')->value('urutan'));

        $wo = $this->kerjakan($this->wo('aktivasi_kembali'));
        $this->assertSame('pemasangan', LaporanKerja::findOrFail($wo->laporan_kerja_id)->jenis_kegiatan);
    }

    public function test_rekan_yang_menyusul_dapat_jam_sendiri(): void
    {
        $wo = $this->kerjakan($this->wo(), true);
        $j = LaporanKehadiran::where('laporan_id', $wo->laporan_kerja_id)->get();

        $this->assertCount(1, $j);
        $this->assertSame((string) self::REKAN, (string) $j[0]->user_id);
        $this->assertSame('2026-12-03 09:15', $j[0]->mulai->format('Y-m-d H:i'));
        $this->assertSame('2026-12-03 10:30', $j[0]->selesai->format('Y-m-d H:i'));
        $this->assertSame('wo', $j[0]->sumber);
    }

    public function test_tidak_dobel(): void
    {
        $wo = $this->kerjakan($this->wo());
        $this->assertNull(LaporanDariWorkOrder::buatDraf($wo->fresh(), self::PIC));
        $this->assertNull(LaporanDariWorkOrder::buatDraf($wo->fresh(), self::PIC));
        $this->assertSame(1, LaporanKerja::count());
    }

    public function test_gagal_membuat_draf_tidak_menggagalkan_wo_selesai(): void
    {
        LaporanKerja::creating(fn () => throw new \RuntimeException('simulasi gagal'));
        $wo = $this->kerjakan($this->wo());

        $this->assertSame('selesai', $wo->status);
        $this->assertSame('konektor diganti', $wo->catatan_teknisi);
        $this->assertNull($wo->laporan_kerja_id);
        $this->assertSame(0, Teknisi::count(), 'tidak ada sisa setengah jadi');
    }

    public function test_wo_ditunda_jam_segmen_terakhir_dan_ditandai_periksa(): void
    {
        $wo = $this->wo();
        $this->saatnya('08:00');
        AlurWorkOrder::ambil($wo, self::PIC);
        $this->saatnya('08:10');
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');
        $this->saatnya('09:00');
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'tunda', 'menunggu material');
        $this->saatnya('13:00');
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');
        $this->saatnya('14:20');
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'selesai', 'selesai dipasang');

        $wo = $wo->fresh();
        $l = LaporanKerja::findOrFail($wo->laporan_kerja_id);
        $this->assertSame(['13:00', '14:20'], [substr($l->jam_mulai, 0, 5), substr($l->jam_selesai, 0, 5)], 'jeda tidak ikut dihitung (K-2)');
        $this->assertStringContainsString('Dikerjakan juga: 3 Des 08:10–09:00 (ditunda: menunggu material)', $l->keterangan_kegiatan);
        $this->assertTrue(LaporanDariWorkOrder::perluPeriksaJam($wo));
    }

    public function test_jam_sama_tidak_dibaca_sebagai_24_jam(): void
    {
        $wo = $this->wo();
        $this->saatnya('08:00:05');
        AlurWorkOrder::ambil($wo, self::PIC);
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');
        $this->saatnya('08:00:40');
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'selesai', 'cek cepat');

        $l = LaporanKerja::findOrFail($wo->fresh()->laporan_kerja_id);
        $this->assertSame(['08:00', '08:01'], [substr($l->jam_mulai, 0, 5), substr($l->jam_selesai, 0, 5)]);
        $this->assertSame('2026-12-03', Carbon::parse($l->tanggal_selesai)->toDateString());
    }

    public function test_tidak_menyentuh_antrean_admin_tagihan_dan_gudang(): void
    {
        $this->kerjakan($this->wo());

        $this->assertSame(0, LaporanKerja::where('status', 'pending')->count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('tagihan')->count());
        $this->assertEmpty(array_filter($this->kirimanGudang, fn ($k) => $k[0] === 'POST'), 'tidak ada transaksi Gudang');
    }

    public function test_alur_teknisi_di_halaman(): void
    {
        $wo = $this->wo();
        $this->saatnya('08:00');
        AlurWorkOrder::ambil($wo, self::PIC);
        $this->saatnya('08:10');
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');
        $this->saatnya('10:30');

        $this->masuk(self::PIC, 'staff')->post('/tugas/' . $wo->id . '/aksi', ['aksi' => 'selesai', 'catatan' => 'beres'])
            ->assertRedirect(route('tugas.show', $wo->id))->assertSessionHas('success', fn ($p) => str_contains($p, 'Draf laporan kerja sudah dibuat'));
        $id = $wo->fresh()->laporan_kerja_id;
        $this->assertNotNull($id);

        $this->masuk(self::PIC, 'staff')->get('/tugas/' . $wo->id)->assertOk()->assertSee('Periksa & kirim laporan', false)->assertSee(route('laporan.edit', $id));
        $this->masuk(self::PIC, 'staff')->get('/laporan')->assertOk()->assertSee('Dari ' . $wo->nomor);
        $this->masuk(self::PIC, 'staff')->get('/laporan/' . $id . '/edit')->assertOk()->assertSee('Dari work order ' . $wo->nomor)->assertSee('Home 20M');

        // teknisi memeriksa lalu mengirim: baru menjadi pending (alur lama)
        $this->masuk(self::PIC, 'staff')->put('/laporan/' . $id, [
            'tanggal_kegiatan' => '2026-12-03', 'jam_mulai' => '08:10', 'jam_selesai' => '10:30',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'diperiksa', 'alamat_kegiatan' => 'Jl. Melati 3', 'status' => 'pending',
        ])->assertSessionHas('success');
        $this->assertSame('pending', LaporanKerja::find($id)->status);
    }

    public function test_foto_kamera_di_aksi_wo_dikompres_dan_tampil_di_riwayat(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $wo = $this->wo();
        $this->saatnya('08:00');
        AlurWorkOrder::ambil($wo, self::PIC);
        $this->saatnya('08:10');

        $this->masuk(self::PIC, 'staff')->post('/tugas/' . $wo->id . '/aksi', [
            'aksi' => 'mulai',
            'foto' => [\Illuminate\Http\UploadedFile::fake()->image('a.jpg', 3000, 2000), \Illuminate\Http\UploadedFile::fake()->image('b.png', 800, 600)],
        ])->assertRedirect(route('tugas.show', $wo->id))->assertSessionHas('success');

        $log = \App\Models\WorkOrderLog::where('work_order_id', $wo->id)->where('aksi', 'mulai')->firstOrFail();
        $this->assertCount(2, $log->foto);
        $isi = \Illuminate\Support\Facades\Storage::disk('public')->get($log->foto[0]);
        $this->assertSame(1280, max(array_slice(getimagesizefromstring($isi), 0, 2)), 'dikompres ke maks 1280 px');

        $this->masuk(self::PIC, 'staff')->get('/tugas/' . $wo->id)->assertOk()->assertSee('storage/' . $log->foto[0], false)->assertSee('Ambil foto');
        $this->masuk(1, 'superadmin')->get(route('work-order.show', $wo->id))->assertOk()->assertSee('storage/' . $log->foto[1], false);

        // lebih dari 4 foto ditolak, status tidak berubah
        $this->saatnya('10:30');
        $this->masuk(self::PIC, 'staff')->post('/tugas/' . $wo->id . '/aksi', ['aksi' => 'selesai', 'catatan' => 'ok',
            'foto' => array_map(fn ($i) => \Illuminate\Http\UploadedFile::fake()->image("f{$i}.jpg"), range(1, 5))])->assertSessionHasErrors('foto');
        $this->assertSame('dikerjakan', $wo->fresh()->status);
    }

    public function test_saklar_di_halaman_pengaturan(): void
    {
        $this->assertSame('1', PengaturanTagihan::get('laporan_draf_otomatis_wo'));
        $this->assertSame(0, Pengaturan::where('kunci', 'laporan_draf_otomatis_wo')->count());
    }

    public function test_alamat_laporan_mengikuti_wo_dan_bisa_diubah(): void
    {
        $wo = $this->kerjakan($this->wo());
        $id = $wo->laporan_kerja_id;
        $alamatWo = $wo->alamatLaporan();
        $this->assertSame('Jl. Melati 3, Sukamaju', $alamatWo);

        $this->masuk(self::PIC, 'staff')->get('/laporan/' . $id . '/edit')->assertOk()
            ->assertSee('Mengikuti ' . $wo->nomor)->assertSee('name="alamat_ikut_wo"', false);

        $isi = ['tanggal_kegiatan' => '2026-12-03', 'jam_mulai' => '08:10', 'jam_selesai' => '10:30',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'diperiksa', 'status' => 'draft'];

        // "Ubah": alamat ketikan teknisi dipakai, form berikutnya menampilkan ketikan itu
        $this->put('/laporan/' . $id, $isi + ['alamat_kegiatan' => 'Tiang depan balai desa'])->assertSessionHas('success');
        $this->assertSame('Tiang depan balai desa', LaporanKerja::find($id)->alamat_kegiatan);
        $this->get('/laporan/' . $id . '/edit')->assertOk()->assertSee('value="Tiang depan balai desa"', false)->assertSee('Pakai alamat ' . $wo->nomor);

        // mengikuti WO: alamat diambil dari WO, bukan dari kiriman form
        $this->put('/laporan/' . $id, $isi + ['alamat_kegiatan' => 'lama', 'alamat_ikut_wo' => '1'])->assertSessionHas('success');
        $this->assertSame($alamatWo, LaporanKerja::find($id)->alamat_kegiatan);
    }

    public function test_wo_tanpa_alamat_teknisi_tetap_mengisi_sendiri(): void
    {
        $wo = WorkOrder::create(['nomor' => 'WO-TANPA', 'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'x', 'status' => 'baru']);
        $this->assertNull($wo->alamatLaporan());
    }
}

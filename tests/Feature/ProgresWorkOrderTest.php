<?php

namespace Tests\Feature;

use App\Models\BookingMitra;
use App\Models\Galeri;
use App\Models\JenisPekerjaan;
use App\Models\LaporanJeda;
use App\Models\LaporanKerja;
use App\Models\Pengaturan;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\AlurWorkOrder;
use App\Services\Kpi\PengaturanKpi;
use App\Services\LaporanDariWorkOrder;
use App\Services\PengaturanTagihan;
use App\Services\ProgresWorkOrder;
use App\Services\TutupOtomatis;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** "Masih dalam proses" dan Break yang masuk ke laporan (DOKUMENTASI §10.9). */
class ProgresWorkOrderTest extends TestCase
{
    use RefreshDatabase;

    private const PIC = 741;
    private const REKAN = 742;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        Storage::fake('public');
        Cache::flush();
        TutupOtomatis::reset();
        PengaturanTagihan::resetCache();
        foreach ([self::PIC, self::REKAN] as $id) {
            User::forceCreate(['id' => $id, 'name' => "U{$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => 'staff']);
        }
        PengaturanTagihan::simpan([ProgresWorkOrder::SAKLAR => '1']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        PengaturanTagihan::resetCache();
        PengaturanKpi::resetCache();
        TutupOtomatis::reset();
        parent::tearDown();
    }

    private function jam(string $waktu): void
    {
        Carbon::setTestNow(Carbon::parse(strlen($waktu) > 8 ? $waktu : '2026-12-03 ' . $waktu));
    }

    private function mulai(string $jam = '08:00'): WorkOrder
    {
        $this->jam($jam);
        $wo = WorkOrder::create(['nomor' => 'WO-P' . random_int(100000, 999999), 'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'tarik kabel', 'alamat' => 'Desa Uji', 'status' => 'baru']);
        $this->masuk(self::PIC, 'staff');
        AlurWorkOrder::ambil($wo, self::PIC);
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');

        return $wo->fresh();
    }

    private function aksi(WorkOrder $wo, string $jam, array $isi)
    {
        $this->jam($jam);

        return $this->masuk(self::PIC, 'staff')->post("/tugas/{$wo->id}/aksi", $isi);
    }

    private function proses(WorkOrder $wo, string $jam, string $catatan)
    {
        return $this->aksi($wo, $jam, ['aksi' => 'proses', 'catatan' => $catatan, 'foto' => [UploadedFile::fake()->image('p.jpg', 60, 60)]]);
    }

    /** @return array{0: LaporanKerja, 1: array} laporan dan tundanya */
    private function laporan(WorkOrder $wo): array
    {
        $l = LaporanKerja::findOrFail($wo->fresh()->laporan_kerja_id);

        return [$l, LaporanJeda::where('laporan_id', $l->id)->orderBy('mulai')->get()
            ->map(fn ($j) => [$j->user_id, $j->mulai->format('H:i'), $j->selesai->format('H:i'), $j->alasan, $j->catatan])->all()];
    }

    public function test_bawaan_mati_tidak_ada_tombol_baru(): void
    {
        $this->assertSame('0', PengaturanTagihan::DEFAULTS[ProgresWorkOrder::SAKLAR]);
        PengaturanTagihan::simpan([ProgresWorkOrder::SAKLAR => '0']);
        $wo = $this->mulai();
        $this->get("/tugas/{$wo->id}")->assertOk()->assertDontSee('data-aksi="proses"', false)->assertDontSee('id="modalTunda"', false)->assertSee('Pelanggan tidak di rumah?');
        $this->aksi($wo, '09:00', ['aksi' => 'proses'])->assertSessionHas('error');
        $this->aksi($wo, '09:00', ['aksi' => 'tunda', 'jeda_alasan' => 'cuaca'])->assertSessionHas('error'); // catatan tetap wajib
        $this->assertSame('dikerjakan', $wo->fresh()->status);
    }

    public function test_masih_dalam_proses_memperbarui_batas_tanpa_memecah_jam(): void
    {
        PengaturanKpi::simpan(['kpi_tutup_otomatis_aktif' => '1', 'kpi_tutup_kerja_jam' => '12']);
        Pengaturan::updateOrCreate(['kunci' => TutupOtomatis::KUNCI_MULAI], ['nilai' => '2026-12-01 00:00:00']);
        $wo = $this->mulai();
        $this->assertSame('2026-12-03 20:00', TutupOtomatis::tenggatWo($wo)['batas']->format('Y-m-d H:i'));
        $this->get("/tugas/{$wo->id}")->assertSee('data-aksi="proses"', false)->assertSee('03-12 20:00');

        // catatan dan foto wajib
        $this->aksi($wo, '14:00', ['aksi' => 'proses', 'catatan' => 'tanpa foto'])->assertSessionHas('error');
        $this->proses($wo, '14:00', ' ')->assertSessionHas('error');
        $this->assertSame(0, $wo->log()->where('aksi', 'proses')->count());

        $this->proses($wo, '15:00', 'kabel 100 m terpasang')->assertSessionHas('success');
        $this->assertSame('2026-12-04 03:00', TutupOtomatis::tenggatWo($wo->fresh())['batas']->format('Y-m-d H:i'));
        $this->assertSame(['dikerjakan', '08:00'], [$wo->fresh()->status, $wo->fresh()->mulai_at->format('H:i')]);
        $this->proses($wo, '15:02', 'dobel')->assertSessionHas('error'); // tertekan dua kali
        $this->proses($wo, '16:00', 'kabel 200 m terpasang');
        $this->assertSame(2, $wo->log()->where('aksi', 'proses')->count());
        $this->get("/tugas/{$wo->id}")->assertSee('Masih dalam proses</strong>', false)->assertSee('kabel 200 m terpasang')
            ->assertSee('rel="noopener" data-foto', false)->assertSee('js/foto-popup.js', false); // foto dibuka sebagai popup

        $this->aksi($wo, '17:00', ['aksi' => 'selesai', 'catatan' => 'beres']);
        [$l, $jeda] = $this->laporan($wo);
        $this->assertSame(['08:00', '17:00', []], [substr($l->jam_mulai, 0, 5), substr($l->jam_selesai, 0, 5), $jeda]);
        $this->assertFalse(LaporanDariWorkOrder::perluPeriksaJam($wo->fresh()));
    }

    public function test_break_masuk_ke_waktu_tunda_laporan(): void
    {
        $wo = $this->mulai();
        $this->get("/tugas/{$wo->id}")->assertSee('id="modalTunda"', false)->assertDontSee('Pelanggan tidak di rumah?</h6>', false);
        $this->aksi($wo, '12:00', ['aksi' => 'tunda', 'jeda_alasan' => 'istirahat', 'catatan' => 'catatan hasil belum jadi'])->assertSessionHas('success');
        $this->assertSame('tertunda', $wo->fresh()->status);
        $this->get("/tugas/{$wo->id}")->assertSee('Lanjutkan kerja');
        $this->aksi($wo, '13:00', ['aksi' => 'mulai']);
        $this->aksi($wo, '14:00', ['aksi' => 'tunda', 'jeda_alasan' => 'cuaca', 'jeda_catatan' => 'hujan deras']);
        $this->aksi($wo, '14:45', ['aksi' => 'mulai']);
        $this->aksi($wo, '17:00', ['aksi' => 'selesai', 'catatan' => 'beres']);

        [$l, $jeda] = $this->laporan($wo);
        $this->assertSame(['08:00', '17:00'], [substr($l->jam_mulai, 0, 5), substr($l->jam_selesai, 0, 5)]);
        $this->assertSame([[null, '12:00', '13:00', 'istirahat', null], [null, '14:00', '14:45', 'cuaca', 'hujan deras']], $jeda);
        $this->assertSame((9 * 60 - 105) * 60, $l->durasiBersihDetik());
        $this->assertStringNotContainsString('Dikerjakan juga', $l->keterangan_kegiatan);
        $this->assertFalse(LaporanDariWorkOrder::perluPeriksaJam($wo->fresh()));
        $this->get('/laporan')->assertOk()->assertDontSee('Periksa jam');
        $this->get("/laporan/{$l->id}/edit")->assertOk()->assertSee('hujan deras')->assertDontSee('Periksa jam: sempat ditunda');
    }

    public function test_lanjut_besok_dan_jadwal_ulang_tetap_sesi_terpisah(): void
    {
        $wo = $this->mulai();
        $this->aksi($wo, '17:00', ['aksi' => 'tunda', 'jeda_alasan' => 'lainnya', 'jeda_catatan' => 'lanjut besok']);
        $this->aksi($wo, '2026-12-04 08:00', ['aksi' => 'mulai']);
        $this->aksi($wo, '2026-12-04 10:00', ['aksi' => 'tunda', 'jeda_alasan' => 'menunggu']);
        $this->aksi($wo, '2026-12-04 10:30', ['aksi' => 'mulai']);
        $this->aksi($wo, '2026-12-04 12:00', ['aksi' => 'selesai', 'catatan' => 'beres']);

        [$l, $jeda] = $this->laporan($wo);
        $this->assertSame(['2026-12-04', '08:00'], [Carbon::parse($l->tanggal_kegiatan)->toDateString(), substr($l->jam_mulai, 0, 5)]);
        $this->assertSame([[null, '10:00', '10:30', 'menunggu', null]], $jeda);
        $this->assertSame("3 Des 08:00 Mulai: tarik kabel\n3 Des 17:00 Ditunda: Lainnya. lanjut besok\n08:00 Lanjut\n12:00 Selesai: beres", $l->keterangan_kegiatan);
        $this->assertTrue(LaporanDariWorkOrder::perluPeriksaJam($wo->fresh()));
    }

    public function test_break_langsung_setelah_mulai_tidak_membuat_laporan_tertolak(): void
    {
        $wo = $this->mulai();
        $this->aksi($wo, '08:00:20', ['aksi' => 'tunda', 'jeda_alasan' => 'cuaca']);
        $this->aksi($wo, '09:00:10', ['aksi' => 'mulai']);
        $this->aksi($wo, '09:00:50', ['aksi' => 'selesai', 'catatan' => 'beres']);
        [$l, $jeda] = $this->laporan($wo);
        $this->assertSame(['09:00', []], [substr($l->jam_mulai, 0, 5), $jeda]);
    }

    public function test_draf_otomatis_mati_break_terisi_di_form(): void
    {
        PengaturanTagihan::simpan(['laporan_draf_otomatis_wo' => '0']);
        $wo = $this->mulai();
        $this->aksi($wo, '12:00', ['aksi' => 'tunda', 'jeda_alasan' => 'istirahat', 'jeda_catatan' => 'makan siang']);
        $this->aksi($wo, '13:00', ['aksi' => 'mulai']);
        $this->aksi($wo, '15:00', ['aksi' => 'selesai', 'catatan' => 'beres']);
        $this->assertNull($wo->fresh()->laporan_kerja_id);
        $this->get('/laporan/create?wo=' . $wo->id)->assertOk()->assertSee('makan siang')->assertSee('"jam_mulai":"08:00"', false)
            ->assertSee('08:00 Mulai: tarik kabel\\n15:00 Selesai: beres', false);
    }

    public function test_keterangan_ringkas_dan_foto_wo_masuk_ke_laporan(): void
    {
        $wo = $this->mulai();
        $wo->pelanggan()->create(['snapshot' => ['nama' => 'Bu Siti', 'kode' => 'PLG77', 'desa' => 'Uji']]);
        $this->proses($wo, '09:00', "kabel 100 m\nsudah terpasang");
        $this->aksi($wo, '12:00', ['aksi' => 'tunda', 'jeda_alasan' => 'istirahat']);
        $this->aksi($wo, '13:00', ['aksi' => 'mulai']);
        $this->proses($wo, '14:00', 'pasang ODP');
        $this->aksi($wo, '15:00', ['aksi' => 'selesai', 'catatan' => 'redaman normal', 'foto' => [UploadedFile::fake()->image('s.jpg', 60, 60)]]);

        [$l] = $this->laporan($wo);
        $this->assertSame("08:00 Mulai: tarik kabel\n09:00 Dalam proses: kabel 100 m sudah terpasang\n14:00 Dalam proses: pasang ODP\n15:00 Selesai: redaman normal", $l->keterangan_kegiatan);

        // foto disalin (2 proses + 1 selesai), tidak dobel bila dipanggil ulang, dan foto WO tetap ada setelah foto laporan dihapus
        $foto = Galeri::where('laporan_id', $l->id)->pluck('file_path');
        $this->assertCount(3, $foto);
        LaporanDariWorkOrder::salinFoto($wo->fresh());
        $this->assertSame(3, Galeri::where('laporan_id', $l->id)->count());
        Storage::disk('public')->assertExists($foto->all());
        $this->get("/laporan/{$l->id}/edit")->assertOk()->assertSee('Terisi dari catatan work order')->assertSee($foto[0])
            ->assertSee('id="fotoTersimpan" data-foto-grup', false);

        // nomor WO & pelanggan tidak di keterangan, tetapi tetap tampil dan bisa dicari
        $this->get('/laporan?search=siti')->assertOk()->assertSee('Bu Siti')->assertSee('kabel 100 m');
        $this->get('/laporan?search=PLG99')->assertOk()->assertDontSee('kabel 100 m');
        $this->assertSame([$l->id], LaporanKerja::where('keterangan_kegiatan', 'like', '%x%')->atauWorkOrder($wo->nomor)->pluck('id')->all());
        $l->update(['status' => 'selesai']);
        $this->get('/laporan-all?search=siti')->assertOk()->assertSee('Bu Siti');

        $l->delete();
        Storage::disk('public')->assertMissing($foto->all());
        Storage::disk('public')->assertExists($wo->log()->where('aksi', 'proses')->first()->foto);
    }

    public function test_saklar_mati_keterangan_dan_foto_seperti_dulu(): void
    {
        PengaturanTagihan::simpan([ProgresWorkOrder::SAKLAR => '0']);
        $wo = $this->mulai();
        $this->aksi($wo, '15:00', ['aksi' => 'selesai', 'catatan' => 'beres', 'foto' => [UploadedFile::fake()->image('s.jpg', 60, 60)]]);
        [$l] = $this->laporan($wo);
        $this->assertSame('[' . $wo->nomor . "] Perbaikan gangguan - Tanpa pelanggan\ntarik kabel\nHasil: beres", $l->keterangan_kegiatan);
        $this->assertSame(0, Galeri::count());
    }

    public function test_wo_booking_tidak_memuat_kontak_dan_tautan_di_keterangan(): void
    {
        $wo = $this->mulai();
        $wo->update(['deskripsi' => "[BK-1] Booking mitra Maju\nganti ONT\nKontak di lokasi: Budi 0812\nLokasi: https://peta.test"]);
        BookingMitra::forceCreate(['nomor' => 'BK-1', 'mitra_id' => 1, 'customer_id' => 5, 'jenis_pekerjaan' => 'perbaikan', 'deskripsi' => 'ganti ONT', 'status' => 'diterima', 'jadwal_minta' => now(), 'alamat' => 'Uji', 'work_order_id' => $wo->id]);
        $this->aksi($wo, '09:00', ['aksi' => 'selesai', 'catatan' => 'beres']);
        $this->assertSame("08:00 Mulai: ganti ONT\n09:00 Selesai: beres", $this->laporan($wo)[0]->keterangan_kegiatan);
    }
}

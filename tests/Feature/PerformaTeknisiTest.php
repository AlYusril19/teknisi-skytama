<?php

namespace Tests\Feature;

use App\Models\AbsenCatatan;
use App\Models\Absensi as AbsensiModel;
use App\Models\JadwalKerjaPola;
use App\Models\LaporanKerja;
use App\Models\Pengaturan;
use App\Models\Peran;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderCatatan;
use App\Models\WorkOrderTeknisi;
use App\Services\Absensi;
use App\Services\HakAkses;
use App\Services\JadwalKerja;
use App\Services\Performa\BarangPerforma;
use App\Services\Performa\DisiplinTeknisi;
use App\Services\Performa\ModelPerforma;
use App\Services\Performa\PerformaTeknisi;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Performa pengerjaan teknisi (docs/RANCANGAN-PERFORMA.md): izin, pembacaan laporan, dan pemisahan performa individu dari tim. */
class PerformaTeknisiTest extends TestCase
{
    use RefreshDatabase;

    private const CEPAT = 901;
    private const LAMBAT = 902;
    private const HELPER = 903;
    private const MAGANG = 910;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));
        $kabel = ['nama_kategori' => 'Kabel', 'satuan' => 'm'];
        $this->palsukanApi([
            '/api/get-barang/77' => Http::response(['id' => 77, 'nama_barang' => 'HTB arsip', 'kategori' => ['nama_kategori' => 'HTB', 'satuan' => null]]),
            '/api/get-barang' => Http::response([
                ['id' => 1, 'nama_barang' => 'Kabel Fiber dc 1c', 'kategori' => $kabel],
                ['id' => 2, 'nama_barang' => 'Patchcord 3M Biru', 'kategori' => $kabel],
                ['id' => 3, 'nama_barang' => 'Kabel Ties', 'kategori' => $kabel],
                ['id' => 4, 'nama_barang' => 'HTB PCB 2F4L', 'kategori' => ['nama_kategori' => 'HTB', 'satuan' => null]],
                ['id' => 5, 'nama_barang' => 'Global 1 core Galvanis', 'kategori' => null],
            ]),
        ]);
        foreach ([self::CEPAT => 'Tono', self::LAMBAT => 'Tini', self::HELPER => 'Hadi', self::MAGANG => 'Magang'] as $id => $nama) {
            User::forceCreate(['id' => $id, 'name' => $nama, 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => 'staff', 'status' => 'aktif']);
        }
    }

    protected function tearDown(): void
    {
        JadwalKerja::reset(); // cache statis tidak boleh terbawa ke tes lain
        Absensi::reset();
        parent::tearDown();
    }

    private function laporan(int $oleh, int $menit, array $rekan = [], array $lain = []): LaporanKerja
    {
        static $n = 0;
        $mulai = now()->subDays(1 + $n++ % 100)->setTime(8, 0);
        $l = LaporanKerja::forceCreate($lain + ['user_id' => $oleh, 'tanggal_kegiatan' => $mulai->toDateString(), 'jam_mulai' => '08:00:00',
            'jam_selesai' => $mulai->copy()->addMinutes($menit)->format('H:i:s'), 'tanggal_selesai' => $mulai->copy()->addMinutes($menit)->toDateString(),
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'cek pelanggan', 'status' => 'selesai', 'barang' => null]);
        foreach ($rekan as $r => $helper) {
            Teknisi::create(['teknisi_id' => $r, 'helper' => $helper, 'laporan_id' => $l->id]);
        }

        return $l;
    }

    private function hasil(array $filter = []): array
    {
        return PerformaTeknisi::hasil(PerformaTeknisi::filter($filter));
    }

    /** Tono dan Tini bergantian dengan helper yang sama; Tini butuh waktu dua kali lebih lama. */
    private function timBergantian(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $goyang = 1 + (($i * 7) % 11 - 5) / 25; // variasi ±20%
            $this->laporan(self::CEPAT, (int) round(50 * $goyang), $i % 3 ? [self::HELPER => 1] : []);
            $this->laporan(self::LAMBAT, (int) round(100 * $goyang), $i % 3 ? [self::HELPER => 1] : []);
        }
    }

    private function izinkan(): void
    {
        Peran::create(['kode' => 'analis', 'nama' => 'Analis', 'portal' => 'admin', 'izin' => [PerformaTeknisi::IZIN]]);
        HakAkses::resetCache();
    }

    public function test_hanya_pemegang_izin_yang_bisa_membuka(): void
    {
        foreach (HakAkses::BAWAAN as $kode => $p) {
            $this->assertNotContains(PerformaTeknisi::IZIN, $p['izin'], "izin performa tidak boleh bawaan role {$kode}");
        }
        foreach (['staff', 'magang', 'admin', 'kepala_teknisi', 'gm'] as $i => $role) {
            $kode = $this->masuk(950 + $i, $role)->get('/performa-teknisi')->getStatusCode();
            $this->assertContains($kode, [302, 403], $role);
        }
        // izin tidak berlaku di portal teknisi walau tercentang di role-nya
        Peran::where('kode', 'staff')->first()->update(['izin' => [PerformaTeknisi::IZIN]]);
        HakAkses::resetCache();
        $this->assertFalse(HakAkses::punya(PerformaTeknisi::IZIN, 'staff'));

        $this->izinkan();
        $this->masuk(960, 'analis')->get('/performa-teknisi')->assertOk()->assertSee('Data belum cukup untuk membandingkan');
        $this->masuk(960, 'analis')->get('/beranda-kerja')->assertOk()->assertSee('/performa-teknisi');
    }

    public function test_performa_individu_terpisah_dari_kerja_tim(): void
    {
        $this->timBergantian();
        $h = $this->hasil();
        $this->assertSame(60, $h['jumlah']);
        $this->assertTrue($h['siap']);
        $this->assertGreaterThanOrEqual(PerformaTeknisi::AKURASI_TARGET, $h['akurasi']['cocok'] / $h['akurasi']['uji']);
        $this->assertSame('cepat', $h['orang'][self::CEPAT]['hasil']);
        $this->assertSame('lambat', $h['orang'][self::LAMBAT]['hasil']);
        $this->assertSame('cepat', $h['orang'][self::CEPAT]['banding'][self::LAMBAT]['hasil']);
        $this->assertSame('helper', $h['orang'][self::HELPER]['peran']);
        $this->assertNull($h['orang'][self::HELPER]['pasangan']);

        $this->izinkan();
        $this->masuk(960, 'analis')->get('/performa-teknisi')->assertOk()->assertSeeInOrder(['Tono', 'lebih cepat', 'Tini', 'lebih lama'])->assertSee('saat diuji');
        $this->masuk(960, 'analis')->get('/performa-teknisi/' . self::CEPAT)->assertOk()->assertSee('Dibanding orang lain')->assertSee('Kasus serupa');
        $this->masuk(960, 'analis')->get('/performa-teknisi/999')->assertNotFound();
    }

    public function test_tanpa_perbedaan_nyata_tidak_ada_kesimpulan(): void
    {
        for ($i = 0; $i < 40; $i++) { // lama kerja tidak bergantung pada orangnya
            $this->laporan($i % 2 ? self::CEPAT : self::LAMBAT, 30 + (($i * 37) % 90), []);
        }
        $h = $this->hasil();
        foreach ($h['orang'] as $o) {
            $this->assertNotContains($o['hasil'], ['cepat', 'lambat']);
        }
    }

    public function test_pasangan_tetap_ditandai_dan_akun_bersama_tidak_dinilai(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->laporan(self::CEPAT, 50 + $i, [self::HELPER => 1]);
            $this->laporan(self::LAMBAT, 90 + $i, [self::MAGANG => 1]);
        }
        $h = $this->hasil();
        $this->assertSame(self::HELPER, $h['orang'][self::CEPAT]['pasangan']);
        $this->assertTrue($h['orang'][self::MAGANG]['bersama']);
        $this->assertFalse($h['orang'][self::MAGANG]['dinilai']);
        $this->izinkan();
        $this->masuk(960, 'analis')->get('/performa-teknisi')->assertOk()->assertSee('selalu berpasangan dengan Hadi');
        $this->masuk(960, 'analis')->get('/performa-teknisi/' . self::MAGANG)->assertNotFound();
    }

    public function test_barang_kabel_dan_kasus_dikenali(): void
    {
        $b = fn (array $isi) => ['barang' => json_encode(array_map(fn ($id, $n) => ['id' => (string) $id, 'jumlah' => (string) $n], array_keys($isi), $isi))];
        $kabel = $this->laporan(self::CEPAT, 120, [], $b([1 => 150]));
        $galvanis = $this->laporan(self::CEPAT, 120, [], $b([5 => 40]));      // tanpa kategori, dikenali dari nama
        $pendek = $this->laporan(self::CEPAT, 60, [], $b([1 => 14]));        // di bawah 15 m
        $patch = $this->laporan(self::CEPAT, 60, [], $b([2 => 20, 3 => 50])); // patchcord & kabel ties bersatuan meter
        $arsip = $this->laporan(self::CEPAT, 60, [], $b([77 => 1]));          // barang arsip: diambil satu per satu
        $kosong = $this->laporan(self::CEPAT, 60);
        $baris = collect($this->hasil()['baris'])->keyBy('id');
        $this->assertSame(['kabel'], $baris[$kabel->id]['kasus']);
        $this->assertSame(150.0, (float) $baris[$kabel->id]['meter']);
        $this->assertTrue($baris[$galvanis->id]['tarik']);
        $this->assertFalse($baris[$pendek->id]['tarik']);
        $this->assertSame([false, ['patchcord']], [$baris[$patch->id]['tarik'], $baris[$patch->id]['kasus']]);
        $this->assertSame(['htb'], $baris[$arsip->id]['kasus']);
        $this->assertSame(['tanpa'], $baris[$kosong->id]['kasus']);

        $this->assertSame(2, $this->hasil(['kasus' => 'kabel'])['jumlah']);
        $this->assertSame(1, $this->hasil(['kabel' => 'sedang'])['jumlah']);
        $this->assertSame(1, $this->hasil(['kasus' => 'htb'])['jumlah']);
        PerformaTeknisi::simpanPengaturan(['performa_kabel_min_meter' => 10], 1);
        $this->assertSame(3, $this->hasil(['kasus' => 'kabel'])['jumlah']);
    }

    public function test_laporan_yang_menyesatkan_tidak_dihitung(): void
    {
        $this->laporan(self::CEPAT, 60);
        $this->laporan(self::CEPAT, 1);                                       // jam janggal
        $this->laporan(self::CEPAT, 60, [], ['status' => 'pending']);
        $this->laporan(self::CEPAT, 60, [], ['jenis_kegiatan' => 'project']);
        $this->laporan(self::CEPAT, 60, [], ['jenis_kegiatan' => 'mitra', 'customer_id' => 5]);
        $oto = $this->laporan(self::CEPAT, 600);
        WorkOrder::forceCreate(['nomor' => 'WO-UJI-1', 'jenis_pekerjaan_id' => \App\Models\JenisPekerjaan::value('id'), 'status' => 'selesai',
            'laporan_kerja_id' => $oto->id, 'tutup_otomatis' => 'kerja', 'deskripsi' => 'uji', 'dibuat_oleh' => 1]);
        $h = $this->hasil();
        $this->assertSame(1, $h['jumlah']);
        $this->assertSame(['durasi' => 1, 'otomatis' => 1, 'proyek' => 1], $h['lewat']);
        $this->assertSame(1, $this->hasil(['kelompok' => 'mitra'])['jumlah']);
        $this->assertSame(1, $this->hasil(['jenis' => 'project'])['jumlah']);
        $this->assertSame(2, $this->hasil(['kelompok' => 'semua'])['jumlah']);
    }

    public function test_gudang_mati_halaman_tetap_terbuka(): void
    {
        $this->palsukanApi(['/api/get-barang' => Http::response('rusak', 500)]);
        $this->laporan(self::CEPAT, 60, [], ['barang' => json_encode([['id' => 1, 'jumlah' => 100]])]);
        $this->izinkan();
        $this->masuk(960, 'analis')->get('/performa-teknisi?periode=zz&jenis[]=x&kasus=<b>')->assertOk()->assertSee('1 barang lama belum terbaca');
    }

    public function test_pengaturan_disimpan_dan_dicatat(): void
    {
        $this->izinkan();
        $isi = ['performa_kabel_min_meter' => 20, 'performa_min_laporan' => 10, 'performa_yakin_persen' => 85];
        $this->masuk(960, 'analis')->post('/performa-teknisi/pengaturan', $isi + ['akun_bersama' => [self::HELPER]])->assertRedirect(route('performa.index'));
        $this->assertSame('20', Pengaturan::where('kunci', 'performa_kabel_min_meter')->value('nilai'));
        $this->assertSame([self::HELPER], PerformaTeknisi::akunBersama());
        $this->assertDatabaseHas('audit_log', ['aksi' => 'performa.pengaturan']);
        $this->masuk(960, 'analis')->post('/performa-teknisi/pengaturan', $isi); // semua centang dilepas = tidak ada akun bersama
        $this->assertSame([], PerformaTeknisi::akunBersama());
        $this->masuk(960, 'analis')->post('/performa-teknisi/pengaturan', ['performa_yakin_persen' => 40] + $isi)->assertSessionHasErrors('performa_yakin_persen');
        $this->masuk(961, 'staff')->post('/performa-teknisi/pengaturan', $isi);
        $this->assertSame('85', PerformaTeknisi::pengaturan()['performa_yakin_persen']);
    }

    public function test_teknisi_tidak_melihat_jejak_fitur(): void
    {
        foreach (['/teknisi', '/panduan', '/kpi-saya'] as $url) {
            $this->masuk(self::CEPAT, 'staff')->get($url)->assertDontSee('performa-teknisi')->assertDontSee('Performa Teknisi');
        }
    }

    /** 15 hari kerja: Tono 2 telat (1 dikecualikan) + 1 tidak hadir, Tini tertib. */
    private function absensiUji(): void
    {
        Absensi::simpan(['absen_aktif' => '1', 'absen_mulai' => '2026-12-01']);
        Pengaturan::where('kunci', 'absen_mulai')->update(['nilai' => '2026-12-01']);
        foreach ([self::CEPAT, self::LAMBAT] as $u) {
            foreach (range(1, 6) as $hari) {
                JadwalKerjaPola::create(['user_id' => $u, 'hari' => $hari, 'jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00']);
            }
        }
        JadwalKerja::reset();
        Absensi::reset();
        for ($d = Carbon::parse('2026-12-01'); $d->lte(Carbon::parse('2026-12-19')); $d->addDay()) {
            foreach ([self::CEPAT, self::LAMBAT] as $u) {
                if ($d->isSunday() || ($u === self::CEPAT && $d->day === 5)) {
                    continue;
                }
                $telat = $u === self::CEPAT && in_array($d->day, [2, 3], true) ? 40 : 0;
                AbsensiModel::forceCreate(['user_id' => $u, 'tanggal' => $d->toDateString(), 'divisi' => 'skytama', 'status' => $telat ? 'telat' : 'tepat', 'menit_telat' => $telat,
                    'jadwal_mulai' => $d->copy()->setTime(8, 0), 'jadwal_selesai' => $d->copy()->setTime(16, 0),
                    'masuk_at' => $d->copy()->setTime(8, $telat), 'masuk_sah' => 'sah', 'pulang_at' => $d->copy()->setTime(16, 5), 'pulang_sah' => 'sah']);
            }
        }
        AbsenCatatan::create(['user_id' => self::CEPAT, 'tanggal' => '2026-12-03', 'jenis' => 'telat', 'menit' => 40, 'status' => 'dikecualikan', 'alasan' => 'rahasia keluarga']);
    }

    private function woUji(int $utama, int $jumlah, array $catatan = [], ?int $helper = null): void
    {
        static $n = 0;
        for ($i = 0; $i < $jumlah; $i++) {
            $wo = WorkOrder::forceCreate(['nomor' => 'WO-DSP-' . ++$n, 'jenis_pekerjaan_id' => \App\Models\JenisPekerjaan::value('id'), 'status' => 'selesai', 'deskripsi' => 'uji', 'dibuat_oleh' => 1]);
            WorkOrderTeknisi::create(['work_order_id' => $wo->id, 'user_id' => $utama, 'utama' => true]);
            if ($helper) {
                WorkOrderTeknisi::create(['work_order_id' => $wo->id, 'user_id' => $helper, 'utama' => false]);
            }
            foreach ($catatan[$i] ?? [] as $jenis => $status) {
                WorkOrderCatatan::create(['work_order_id' => $wo->id, 'user_id' => $utama, 'jenis' => $jenis, 'status' => $status]);
            }
        }
    }

    public function test_disiplin_menggabungkan_kehadiran_dan_work_order(): void
    {
        $this->absensiUji();
        \App\Services\DisiplinWorkOrder::berlakuSejak();
        $this->woUji(self::CEPAT, 10, [['telat_mulai' => 'aktif', 'lokasi' => 'diajukan'], ['sekaligus' => 'dikecualikan'], ['garansi' => 'aktif']], self::HELPER);
        $this->woUji(self::LAMBAT, 3);

        $d = DisiplinTeknisi::hasil(6)['orang'];
        $tono = $d[self::CEPAT];
        $this->assertSame([17, 1, 1], [$tono['hadir']['wajib'], $tono['hadir']['telat'], $tono['hadir']['alpa']]);
        $this->assertSame(91, $tono['nilai_hadir']); // 100 × (1 − (1 + 0,5) / 17)
        $this->assertSame([1, 10, 90], [$tono['wo']['bercatatan'], $tono['wo']['jumlah'], $tono['nilai_wo']]); // dikecualikan & garansi tidak dihitung
        $this->assertSame(91, $tono['nilai']);
        $this->assertSame(100, $d[self::LAMBAT]['nilai_hadir']);
        $this->assertNull($d[self::LAMBAT]['nilai_wo']); // 3 WO: belum cukup
        $this->assertSame(100, $d[self::LAMBAT]['nilai']);
        $this->assertArrayNotHasKey(self::HELPER, $d); // helper tidak dinilai dari WO yang dipegang orang lain
        $this->assertStringNotContainsString('rahasia', json_encode($d));

        // pengecualian baru langsung terbaca
        $this->travel(2)->seconds();
        WorkOrderCatatan::where('status', '!=', 'dikecualikan')->where('jenis', '!=', 'garansi')->get()->each->update(['status' => 'dikecualikan']);
        $this->assertSame(100, DisiplinTeknisi::hasil(6)['orang'][self::CEPAT]['nilai_wo']);
    }

    public function test_disiplin_tampil_di_halaman_dan_aman_tanpa_data(): void
    {
        $this->izinkan();
        $this->masuk(960, 'analis')->get('/performa-teknisi')->assertOk()->assertSee('Belum ada data absensi atau catatan work order');
        $this->absensiUji();
        $this->laporan(self::CEPAT, 60);
        $this->masuk(960, 'analis')->get('/performa-teknisi?kelompok=mitra')->assertOk()->assertSeeInOrder(['Disiplin kerja', 'Tono', 'Tini']); // tidak ikut filter pelanggan
        $this->masuk(960, 'analis')->get('/performa-teknisi/' . self::CEPAT)->assertOk()->assertSee('Hadir 16 dari 17 hari wajib')->assertSee('Telat 30 menit')->assertDontSee('rahasia');
    }

    public function test_model_menolak_data_terlalu_sedikit(): void
    {
        $this->assertNull(ModelPerforma::latih([['menit' => 10.0, 'fitur' => [], 'porsi' => [1 => 1.0], 'bobot' => 1.0]]));
        $this->assertNull(BarangPerforma::kabel(['nama' => 'Tang Kabel', 'kategori' => null, 'satuan' => null]));
    }
}

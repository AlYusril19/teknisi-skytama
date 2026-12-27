<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramNotification;
use App\Models\JadwalKerjaPola;
use App\Models\LaporanJeda;
use App\Models\LaporanKehadiran;
use App\Models\LaporanKerja;
use App\Models\ShiftKerja;
use App\Models\Tagihan;
use App\Models\Teknisi;
use App\Services\DashboardAnalitik;
use App\Services\JadwalKerja;
use App\Services\JedaLaporan;
use App\Services\KalkulatorTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Waktu tunda / break mengurangi jam kerja, dan rekan yang "Beda jam" mengisi jam + tundanya sendiri
 * (laporan belum bisa di-Post sebelum semuanya mengisi).
 * Tarif uji: 501 = 10.000/jam (lembur 20.000), 502 = 20.000/jam (lembur 40.000). 2026-12-01 = Selasa.
 */
class JedaLaporanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        $item = DB::table('item_gaji')->insertGetId(['nama' => 'Gaji pokok', 'jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1]);
        $shift = ShiftKerja::create(['nama' => 'Shift Uji', 'jam_mulai' => '08:00:00', 'jam_selesai' => '17:00:00', 'aktif' => true]);
        foreach ([501 => ['PIC A', 2080000], 502 => ['Rekan B', 4160000], 503 => ['Luar C', 2080000]] as $id => [$nama, $gaji]) {
            DB::table('users')->insert(['id' => $id, 'name' => $nama, 'role' => 'staff', 'email' => "u{$id}@uji.test", 'password' => 'x']);
            DB::table('gaji_detail_default')->insert(['teknisi_id' => $id, 'item_gaji_id' => $item, 'jenis' => 'tambah', 'jumlah' => $gaji, 'aktif' => 1]);
            $this->penggunaGudang[$id] = ['name' => $nama, 'role' => 'staff'];
            JadwalKerjaPola::create(['user_id' => $id, 'hari' => 2, 'shift_kerja_id' => $shift->id]);
        }
        JadwalKerja::reset();
    }

    private function form(array $isi = []): array
    {
        return $isi + [
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji tunda', 'alamat_kegiatan' => 'Jl. Uji', 'tanggal_kegiatan' => '2026-12-01',
            'jam_mulai' => '09:00', 'jam_selesai' => '19:30', 'status' => 'pending', 'jam_orang' => ['_' => 1], 'jeda' => ['_' => 1],
        ];
    }

    private function laporan(array $isi = []): LaporanKerja
    {
        return LaporanKerja::create($isi + ['user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '09:00:00', 'jam_selesai' => '19:30:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji tunda', 'alamat_kegiatan' => 'Jl. Uji', 'status' => 'pending']);
    }

    private function tunda(LaporanKerja $l, string $a, string $b, ?string $uid = null, string $tgl = '2026-12-01'): void
    {
        LaporanJeda::create(['laporan_id' => $l->id, 'user_id' => $uid, 'mulai' => "$tgl $a", 'selesai' => "$tgl $b", 'alasan' => 'cuaca', 'catatan' => 'rahasia tim']);
    }

    private function terakhir(): LaporanKerja
    {
        return LaporanKerja::where('keterangan_kegiatan', 'uji tunda')->latest('id')->firstOrFail();
    }

    private function accept(LaporanKerja $l): array
    {
        $this->masuk(1, 'admin')->put('/laporan-admin/' . $l->id, ['status' => 'selesai'])->assertSessionHas('success');

        return Tagihan::where('laporan_id', $l->id)->orderBy('id')->pluck('total_biaya')->map(fn ($x) => (float) $x)->all();
    }

    public function test_beberapa_tunda_dipotong_dari_jam_normal_lalu_dibulatkan(): void
    {
        $this->masuk(501, 'staff', 'PIC A')->post('/laporan', $this->form(['jeda' => ['_' => 1,
            ['mulai' => '12:00', 'selesai' => '13:00', 'alasan' => 'istirahat'],
            ['mulai' => '15:00', 'selesai' => '16:15', 'alasan' => 'cuaca', 'catatan' => 'hujan deras'],
        ]]))->assertSessionHas('success');
        $l = $this->terakhir();
        $this->assertSame('pending', $l->status);
        $this->assertSame(2, LaporanJeda::where('laporan_id', $l->id)->whereNull('user_id')->count());
        $this->assertSame((int) (8.25 * 3600), $l->durasiBersihDetik());

        // mesin baru: normal 8 - 2,25 = 5,75 -> 6 jam; lembur 17.00-19.30 = 2,5 -> 3 jam
        $r = app(KalkulatorTagihan::class)->hitung($l->fresh());
        $this->assertSame([6, 3], [$r['ringkasan']['jam_normal'], $r['ringkasan']['jam_lembur']]);
        $this->assertSame(135, $r['ringkasan']['orang'][0]['tunda_menit']);

        // rumus lama: 6 x 10.000 dan 3 x 20.000
        $this->assertSame([60000.0, 60000.0], $this->accept($l));
    }

    public function test_tunda_lembur_tumpang_tindih_dan_lewat_tengah_malam(): void
    {
        $l = $this->laporan(['jam_selesai' => '01:00:00', 'tanggal_selesai' => '2026-12-02']);
        $this->tunda($l, '18:00', '20:00');
        $this->tunda($l, '19:00', '21:00'); // tumpang tindih: total 3 jam
        $this->tunda($l, '00:00', '00:30', null, '2026-12-02');
        $r = app(KalkulatorTagihan::class)->hitung($l);
        $this->assertSame([8, 5], [$r['ringkasan']['jam_normal'], $r['ringkasan']['jam_lembur']], 'lembur 8 - 3,5 = 4,5 -> 5');
        $this->assertSame([80000.0, 100000.0], $this->accept($l));
    }

    public function test_lembur_habis_terpotong_tidak_jadi_baris_tagihan(): void
    {
        $l = $this->laporan(['jam_selesai' => '18:00:00']);
        $this->tunda($l, '17:00', '18:00');
        $this->assertSame([80000.0], $this->accept($l));
    }

    public function test_datang_sebelum_shift_dipotong_di_tempatnya(): void
    {
        $l = $this->laporan(['jam_mulai' => '05:00:00', 'jam_selesai' => '12:00:00']);
        $this->tunda($l, '06:00', '07:00');
        $this->assertSame([40000.0, 40000.0], $this->accept($l), '08-12 = 4 jam kerja; 05-08 dikurangi 1 jam = 2 jam lembur');
    }

    public function test_tanpa_tunda_sama_seperti_dulu(): void
    {
        $l = $this->laporan();
        $r = app(KalkulatorTagihan::class)->hitung($l);
        $this->assertArrayNotHasKey('tunda_menit', $r['ringkasan']['orang'][0]);
        $this->assertSame([80000.0, 60000.0], $this->accept($l));
    }

    public function test_isian_tunda_yang_salah_ditolak(): void
    {
        foreach ([
            'di luar jam kerja' => ['mulai' => '07:00', 'selesai' => '08:00'],
            'belum lengkap' => ['mulai' => '12:00', 'selesai' => ''],
            'seluruh jam kerja' => ['mulai' => '09:00', 'selesai' => '19:30'],
        ] as $pesan => $j) {
            $this->masuk(501, 'staff')->post('/laporan', $this->form(['jeda' => [$j]]))->assertSessionHasErrors('jeda');
            $this->assertStringContainsString($pesan, session('errors')->first('jeda'));
        }
        $this->assertSame(0, LaporanKerja::count());
    }

    public function test_pic_menunggu_rekan_mengisi_jam_dan_tundanya(): void
    {
        $this->penggunaGudang[502]['id_telegram'] = 'tg502';
        $centang = ['teknisi_ids' => [502], 'jam_orang' => ['_' => 1, 502 => ['beda' => 1, 'datang' => '10:00', 'pulang' => '11:00']],
            'jeda' => [['mulai' => '12:00', 'selesai' => '13:00', 'alasan' => 'istirahat']]];
        $this->masuk(501, 'staff', 'PIC A')->post('/laporan', $this->form($centang))->assertSessionHas('success', fn ($p) => str_contains($p, 'BELUM dikirim') && str_contains($p, 'Rekan B'));
        $l = $this->terakhir();
        $this->assertSame('draft', $l->status, 'Post ditahan');
        $this->assertSame('menunggu', LaporanKehadiran::where('laporan_id', $l->id)->where('user_id', '502')->value('sumber'), 'jam dari PIC tidak dipakai');
        $kirim = fn () => Bus::dispatched(SendTelegramNotification::class)->count();
        $this->assertSame(1, $kirim(), 'rekan dikabari');

        // PIC memaksa Post lagi: tetap ditahan, rekan tidak dikabari dua kali
        $this->put('/laporan/' . $l->id, $this->form($centang));
        $this->assertSame('draft', $l->fresh()->status);
        $this->assertSame(1, $kirim());
        $this->get('/laporan')->assertOk()->assertSee('Menunggu jam Rekan B');
        $this->get('/laporan/' . $l->id . '/edit')->assertOk()->assertSee('jeda-daftar', false);

        // rekan melihat permintaan lalu mengisi: 14.00-21.00 (melebihi jam laporan), break 18.00-19.00
        $this->masuk(502, 'staff', 'Rekan B')->get('/laporan')->assertOk()->assertSee('/laporan-jam-saya/' . $l->id, false);
        $this->get('/laporan-jam-saya/' . $l->id)->assertOk()->assertSee('Jam & barang saya', false);
        $this->post('/laporan-jam-saya/' . $l->id, ['tanggal_datang' => '2026-12-01', 'jam_datang' => '14:00', 'jam_pulang' => '21:00',
            'jeda' => [['mulai' => '18:00', 'selesai' => '19:00', 'alasan' => 'cuaca']]])->assertSessionHas('success');
        $this->assertSame(['09:00:00', '19:30:00'], [$l->fresh()->jam_mulai, $l->fresh()->jam_selesai], 'jam laporan milik PIC tidak berubah');
        $this->assertSame(2, $kirim(), 'PIC dikabari');

        // PIC Post: jam & tunda rekan tetap, jam PIC tetap 09.00-19.30
        $this->masuk(501, 'staff', 'PIC A')->put('/laporan/' . $l->id, $this->form(['teknisi_ids' => [502],
            'jeda' => [['mulai' => '12:00', 'selesai' => '13:00', 'alasan' => 'istirahat']],
            'jam_orang' => ['_' => 1, 502 => ['beda' => 1, 'tahu' => 1]]]))->assertSessionHas('success');
        $l = $l->fresh();
        $this->assertSame('pending', $l->status);
        $this->assertSame('19:30:00', $l->jam_selesai);
        $this->assertSame('sendiri', LaporanKehadiran::where('laporan_id', $l->id)->where('user_id', '502')->value('sumber'));

        $this->masuk(1, 'superadmin', 'Super')->get('/laporan-admin/create')->assertOk()->assertSee('data-tunda', false)->assertSee('Jam kerja bersih per orang');
        // PIC: 7 kerja (70.000) + 3 lembur (60.000). Rekan: 14-17 = 3 kerja (60.000) + 17-21 dikurangi 1 = 3 lembur (120.000)
        $this->assertSame([130000.0, 180000.0], $this->accept($l));

        $jam = DashboardAnalitik::jamPerOrang([$l->fresh()]);
        $this->assertSame([(int) (9.5 * 3600), 6 * 3600], [$jam[501]['detik'], $jam[502]['detik']]);
    }

    public function test_centang_dilepas_rekan_kembali_ikut_jam_laporan(): void
    {
        $this->masuk(501, 'staff')->post('/laporan', $this->form(['teknisi_ids' => [502], 'jam_orang' => ['_' => 1, 502 => ['beda' => 1]]]));
        $l = $this->terakhir();
        $this->tunda($l, '10:00', '11:00', '502');
        $this->put('/laporan/' . $l->id, $this->form(['teknisi_ids' => [502]]))->assertSessionHas('success');
        $this->assertSame('pending', $l->fresh()->status);
        $this->assertSame(0, LaporanKehadiran::where('laporan_id', $l->id)->count());
        $this->assertSame(0, LaporanJeda::where('laporan_id', $l->id)->count(), 'tunda pribadi ikut dibuang');
    }

    public function test_halaman_jam_saya_hanya_untuk_rekan_yang_di_tag(): void
    {
        $l = $this->laporan(['status' => 'draft']);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502]);
        $isi = ['tanggal_datang' => '2026-12-01', 'jam_datang' => '10:00', 'jam_pulang' => '11:00'];
        $this->masuk(503, 'staff')->post('/laporan-jam-saya/' . $l->id, $isi)->assertSessionHas('error');
        $this->masuk(501, 'staff')->get('/laporan-jam-saya/' . $l->id)->assertRedirect(route('laporan.edit', $l->id));

        LaporanKehadiran::create(['laporan_id' => $l->id, 'user_id' => '502', 'mulai' => '2026-12-01 09:00', 'selesai' => '2026-12-01 19:30', 'sumber' => 'menunggu']);
        $l->update(['status' => 'selesai']);
        $this->masuk(502, 'staff')->post('/laporan-jam-saya/' . $l->id, $isi)->assertSessionHas('error');
        $this->assertSame('menunggu', LaporanKehadiran::where('laporan_id', $l->id)->value('sumber'));
    }

    public function test_tim_gabung_mengisi_tundanya_sendiri(): void
    {
        $l = $this->laporan(['status' => 'draft']);
        $this->tunda($l, '12:00', '13:00');
        $this->masuk(502, 'staff', 'Rekan B')->get('/laporan-gabung/' . $l->id)->assertOk()->assertSee('jeda-daftar', false);
        $this->post('/laporan-gabung/' . $l->id, ['tanggal_datang' => '2026-12-01', 'jam_datang' => '11:00', 'jam_pulang' => '17:00',
            'jeda' => [['mulai' => '15:00', 'selesai' => '17:00', 'alasan' => 'cuaca']]])->assertSessionHas('success');
        $jam = DashboardAnalitik::jamPerOrang([$l->fresh()]);
        $this->assertSame([(int) (9.5 * 3600), 4 * 3600], [$jam[501]['detik'], $jam[502]['detik']], 'tunda tim lain tidak ikut memotong');
    }

    public function test_form_lama_tanpa_bagian_tunda_tidak_menghapus_data(): void
    {
        $l = $this->laporan(['status' => 'draft']);
        $this->tunda($l, '12:00', '13:00');
        $isi = $this->form(['status' => 'draft']);
        unset($isi['jeda'], $isi['jam_orang']);
        $this->masuk(501, 'staff')->put('/laporan/' . $l->id, $isi)->assertSessionHas('success');
        $this->assertSame(1, LaporanJeda::where('laporan_id', $l->id)->count());
    }

    public function test_tampilan_detail_dan_mitra_tanpa_data_internal(): void
    {
        $l = $this->laporan();
        $this->tunda($l, '12:00', '13:00');
        $this->masuk(501, 'staff')->getJson('/laporan/' . $l->id)->assertOk()->assertJsonPath('jeda.daftar.0.jam', '12:00–13:00')->assertJsonPath('jeda.bersih', '9 jam 30 menit');
        $this->masuk(1, 'superadmin')->get('/laporan-admin/' . $l->id)->assertOk()->assertSee('rahasia tim');
        $this->assertStringNotContainsString('rahasia tim', json_encode(JedaLaporan::daftar($l->fresh(), false)));
        $this->masuk(501, 'staff')->get('/teknisi')->assertOk();
    }

    public function test_rekap_jam_bersih_per_orang_dan_nama_pencatat_barang(): void
    {
        $l = $this->laporan(['barang' => json_encode([['id' => 3, 'jumlah' => 5], ['id' => 3, 'jumlah' => 2, 'user_id' => '502']])]);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502]);
        $this->tunda($l, '12:00', '13:00');
        // rekan yang hanya di-tag tetap dirinci: ikut jam & tunda PIC
        $this->assertSame([['PIC A', 'PIC', '09:00–19:30', '1 jam', '9 jam 30 menit'], ['Rekan B', 'teknisi', '09:00–19:30', '1 jam', '9 jam 30 menit']],
            array_map(fn ($o) => [$o['nama'], $o['peran'], $o['jam'], $o['tunda'], $o['bersih']], \App\Services\KehadiranLaporan::rekapJam($l)['orang']));
        LaporanKehadiran::create(['laporan_id' => $l->id, 'user_id' => '502', 'mulai' => '2026-12-01 14:00', 'selesai' => '2026-12-01 19:00', 'sumber' => 'sendiri']);

        $this->masuk(1, 'superadmin')->get('/laporan-admin/create')->assertOk()->assertSee('Jam kerja bersih per orang')->assertSee('14 jam 30 menit');
        $l->update(['status' => 'selesai']);
        $this->get('/laporan-admin/' . $l->id)->assertOk()->assertSee('Rekan B')->assertSee('5 jam')->assertSee('14 jam 30 menit');
        $this->get('/laporan-admin')->assertOk()->assertSee('9 jam 30 menit');
        $this->getJson('/laporan-admin/' . $l->id)->assertOk()->assertJsonPath('rekapJam.orang.1.bersih', '5 jam')->assertJsonPath('rekapJam.total', '14 jam 30 menit')
            ->assertJsonPath('rekapJam.orang.0.lembur', 'lembur 2 jam 30 menit')->assertJsonPath('rekapJam.orang.1.lembur', 'lembur 2 jam')->assertJsonPath('rekapJam.total_lembur', '4 jam 30 menit');
        $this->get('/laporan-admin/' . $l->id)->assertSee('lembur 2 jam 30 menit')->assertSee('4 jam 30 menit');
        $this->masuk(501, 'staff')->getJson('/laporan/' . $l->id)->assertOk()->assertJsonPath('rekapJam.total', '14 jam 30 menit');

        // daftar dari Gudang tidak menyimpan nama: dicocokkan dengan catatan laporan
        $nama = fn ($daftar) => array_column(\App\Services\KehadiranLaporan::namaiBarang($daftar, $l->barang, 501), 'oleh_nama');
        $this->assertSame(['Rekan B', 'PIC A', null], $nama([['id' => 3, 'jumlah' => 2], ['id' => 3, 'jumlah' => 5], ['id' => 9, 'jumlah' => 1]]));
        $this->assertSame(['PIC A, Rekan B'], $nama([['id' => 3, 'jumlah' => 7]]));
    }

    /** Jam lembur di detail memakai batas yang sama dengan tagihan (dibulatkan ke atas per jam). */
    public function test_jam_lembur_di_detail_sama_dengan_tagihan(): void
    {
        $kasus = [
            'pulang di dalam shift' => [['jam_selesai' => '16:00:00'], [], 0],
            'tunda saat lembur' => [[], [['17:30', '18:15']], 1.75],
            'tunda di jam normal' => [[], [['12:00', '13:00']], 2.5],
            'datang sebelum shift' => [['jam_mulai' => '05:00:00', 'jam_selesai' => '12:00:00'], [['06:00', '07:00']], 2],
            'sesudah shift' => [['jam_mulai' => '18:00:00', 'jam_selesai' => '20:30:00'], [], 2.5],
            'hari liburnya' => [['tanggal_kegiatan' => '2026-12-02', 'jam_mulai' => '09:00:00', 'jam_selesai' => '12:00:00'], [], 3],
        ];
        foreach ($kasus as $nama => [$isi, $tunda, $jam]) {
            $l = $this->laporan($isi);
            foreach ($tunda as [$a, $b]) {
                $this->tunda($l, $a, $b);
            }
            $detik = \App\Services\ShiftOrang::lembur($l, 501);
            $this->assertSame((int) ($jam * 3600), $detik, $nama);
            $this->assertSame((int) ceil($detik / 3600), app(KalkulatorTagihan::class)->hitung($l->fresh())['ringkasan']['jam_lembur'], $nama);
        }
    }

    public function test_dashboard_menghitung_jam_bersih_dan_kegiatan_lebih_dari_sehari(): void
    {
        $tgl = now()->toDateString();
        $l = $this->laporan(['status' => 'selesai', 'tanggal_kegiatan' => $tgl, 'jam_mulai' => '08:00:00', 'jam_selesai' => '12:00:00', 'tanggal_selesai' => now()->addDay()->toDateString()]);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502]);
        $this->tunda($l, '20:00', '23:00', null, $tgl); // 28 jam - 3 jam
        $this->assertSame([25 * 3600, 25 * 3600], array_column(DashboardAnalitik::jamPerOrang([$l->fresh()]), 'detik'));
        // periode dashboard teknisi: tanggal 29 s/d 28
        $periode = now()->day >= 29 ? now()->startOfMonth()->addMonth() : now();
        foreach ([501, 502] as $id) {
            $this->masuk($id, 'staff')->get('/teknisi?bulan=' . $periode->month . '&tahun=' . $periode->year)->assertOk()->assertSee('25:00 Hours');
        }
    }

    public function test_form_ringkas_pilihan_rekan_tampil_bila_diperlukan(): void
    {
        $html = $this->masuk(501, 'staff')->get('/laporan/create')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="row mb-3 d-none" id="jam-per-orang"/', $html, 'jam per orang tersembunyi saat sendirian');
        $this->assertMatchesRegularExpression('/class="row g-2 d-none" id="pilihan-rekan"/', $html);

        // sudah ada rekan: pilihan teknisi & helper langsung terbuka
        $l = $this->laporan(['status' => 'draft']);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502, 'helper' => true]);
        $html = $this->get('/laporan/' . $l->id . '/edit')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/d-none" id="pilihan-rekan"/', $html);
    }

    public function test_rekan_tidak_bisa_mengubah_laporan_pic(): void
    {
        $l = $this->laporan(['status' => 'draft']);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502]);
        $this->masuk(502, 'staff', 'Rekan B')->get('/laporan')->assertOk()
            ->assertSee('/laporan-jam-saya/' . $l->id, false)->assertDontSee('/laporan/' . $l->id . '/edit', false);
        $this->get('/laporan/' . $l->id . '/edit')->assertRedirect(route('laporan-jam-saya.edit', $l->id));
        $this->put('/laporan/' . $l->id, $this->form(['status' => 'draft', 'jam_mulai' => '11:00', 'keterangan_kegiatan' => 'diubah rekan']))->assertSessionHas('error');
        $this->assertSame(['09:00:00', 'uji tunda'], [$l->fresh()->jam_mulai, $l->fresh()->keterangan_kegiatan]);
    }

    public function test_rekan_mengisi_jam_tunda_barang_sendiri_tanpa_dicentang_pic(): void
    {
        $l = $this->laporan(['status' => 'draft', 'barang' => json_encode([['id' => 3, 'jumlah' => 5], ['id' => 4, 'jumlah' => 1, 'user_id' => '503']])]);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502]);
        $this->tunda($l, '12:00', '13:00');
        $jam = fn () => DashboardAnalitik::jamPerOrang([$l->fresh()]);
        $this->assertSame([(int) (9.5 * 3600), (int) (9.5 * 3600)], [$jam()[501]['detik'], $jam()[502]['detik']], 'belum mengisi = ikut jam dan tunda PIC');

        $isi = ['tanggal_datang' => '2026-12-01', 'jam_datang' => '08:00', 'jam_pulang' => '20:00', 'jeda' => [['mulai' => '15:00', 'selesai' => '17:00', 'alasan' => 'cuaca']],
            'barang_saya' => 1, 'barang_ids' => ['7'], 'jumlah' => ['2']];
        $this->masuk(502, 'staff', 'Rekan B')->post('/laporan-jam-saya/' . $l->id, $isi)->assertSessionHas('success');
        $s = $l->fresh();
        $this->assertSame(['09:00:00', '19:30:00'], [$s->jam_mulai, $s->jam_selesai], 'jam laporan milik PIC tidak berubah');
        $this->assertSame([(int) (9.5 * 3600), 10 * 3600], [$jam()[501]['detik'], $jam()[502]['detik']]);
        $this->assertSame([['id' => 3, 'jumlah' => 5], ['id' => 4, 'jumlah' => 1, 'user_id' => '503'], ['id' => '7', 'jumlah' => 2, 'user_id' => '502']], json_decode($s->barang, true));
        $this->get('/laporan-jam-saya/' . $l->id)->assertOk()->assertSee('data-bs-target="#barangModal"', false)
            ->assertSee('name="barang_ids[]" value="7"', false)->assertDontSee('name="barang_ids[]" value="3"', false);

        // disimpan ulang: barangnya diganti, bukan ditambah; "sama dengan PIC" = kembali ikut jam & tunda PIC
        $this->post('/laporan-jam-saya/' . $l->id, ['sama_pic' => 1, 'barang_saya' => 1])->assertSessionHas('success');
        $this->assertCount(2, json_decode($l->fresh()->barang, true));
        $this->assertSame([0, 1], [LaporanKehadiran::where('laporan_id', $l->id)->count(), LaporanJeda::where('laporan_id', $l->id)->count()]);
    }

    public function test_isian_rekan_tidak_hilang_oleh_form_pic_yang_sudah_terbuka(): void
    {
        $l = $this->laporan(['status' => 'draft', 'barang' => json_encode([['id' => 3, 'jumlah' => 5]])]);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502]);
        $versi = \App\Services\KehadiranLaporan::versiBarangRekan($l); // PIC membuka form di sini
        $this->masuk(502, 'staff', 'Rekan B')->post('/laporan-jam-saya/' . $l->id, ['tanggal_datang' => '2026-12-01', 'jam_datang' => '10:00', 'jam_pulang' => '12:00',
            'barang_saya' => 1, 'barang_ids' => ['7'], 'jumlah' => ['2']])->assertSessionHas('success');

        $form = $this->form(['status' => 'draft', 'teknisi_ids' => [502], 'barang_ids' => ['3'], 'jumlah' => ['6'], 'barang_oleh' => [''], 'barang_rekan_versi' => $versi]);
        $this->masuk(501, 'staff', 'PIC A')->put('/laporan/' . $l->id, $form)->assertSessionHas('success');
        $this->assertSame([['id' => '3', 'jumlah' => '6'], ['id' => '7', 'jumlah' => 2, 'user_id' => '502']], json_decode($l->fresh()->barang, true));
        $this->assertSame('sendiri', LaporanKehadiran::where('laporan_id', $l->id)->where('user_id', '502')->value('sumber'));

        // form terbaru: PIC sengaja melepas centang = rekan kembali ikut PIC
        $this->get('/laporan/' . $l->id . '/edit')->assertOk()->assertSee('barang_rekan_versi', false);
        $this->put('/laporan/' . $l->id, $this->form(['status' => 'draft', 'teknisi_ids' => [502], 'jam_orang' => ['_' => 1, 502 => ['tahu' => 1]]]))->assertSessionHas('success');
        $this->assertSame(0, LaporanKehadiran::where('laporan_id', $l->id)->count());
    }

    public function test_jam_gabung_tetap_melebarkan_jam_laporan(): void
    {
        $l = $this->laporan(['status' => 'draft']);
        $this->masuk(503, 'staff', 'Luar C')->post('/laporan-gabung/' . $l->id, ['tanggal_datang' => '2026-12-01', 'jam_datang' => '18:00', 'jam_pulang' => '22:00'])->assertSessionHas('success');
        $this->assertSame('22:00:00', $l->fresh()->jam_selesai);
        $this->post('/laporan-jam-saya/' . $l->id, ['tanggal_datang' => '2026-12-01', 'jam_datang' => '18:00', 'jam_pulang' => '21:00'])->assertSessionHas('success');
        $this->assertSame('21:00:00', $l->fresh()->jam_selesai);
        $jam = DashboardAnalitik::jamPerOrang([$l->fresh()]);
        $this->assertSame([(int) (10.5 * 3600), 3 * 3600], [$jam[501]['detik'], $jam[503]['detik']]);
    }

    public function test_alasan_pulang_awal_hanya_bila_pulang_sebelum_pic(): void
    {
        $l = $this->laporan(['status' => 'draft']);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502]);
        $alasan = function (string $pulang) use ($l) {
            $this->masuk(502, 'staff', 'Rekan B')->post('/laporan-jam-saya/' . $l->id, ['tanggal_datang' => '2026-12-01', 'jam_datang' => '09:00',
                'jam_pulang' => $pulang, 'alasan' => 'digantikan tim B'])->assertSessionHas('success');

            return LaporanKehadiran::where('laporan_id', $l->id)->where('user_id', '502')->value('alasan_keluar');
        };
        $this->assertSame('digantikan tim B', $alasan('15:00'));
        $this->assertNull($alasan('19:30'), 'pulang bersamaan dengan PIC');
        $this->assertNull($alasan('21:00'), 'pulang setelah PIC');
        $this->assertNull($alasan('01:00'), 'lewat tengah malam');
    }
}

<?php

namespace Tests\Feature;

use App\Models\JenisPekerjaan;
use App\Models\LaporanKerja;
use App\Models\WorkOrder;
use App\Services\HakAkses;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** C6: Beranda Kerja — kartu per izin, hitungan sama dengan daftar tujuan, saklar halaman awal admin. */
class BerandaKerjaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        PengaturanTagihan::resetCache();
    }

    private function wo(string $status, bool $urgen = false): WorkOrder
    {
        return WorkOrder::create([
            'nomor' => 'WO-U' . random_int(100000, 999999),
            'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'uji C6', 'status' => $status, 'urgen' => $urgen,
        ]);
    }

    private function laporan(string $status): LaporanKerja
    {
        return LaporanKerja::create([
            'user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji C6', 'alamat_kegiatan' => 'Jl. Uji', 'status' => $status,
        ]);
    }

    private function tiket(string $status): void
    {
        DB::table('tiket')->insert([
            'nomor' => 'TK-U' . random_int(100000, 999999), 'kategori' => 'gangguan', 'keluhan' => 'uji C6', 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<string, int> kunci kartu => jumlah yang tampil */
    private function kartuTampil(string $html): array
    {
        preg_match_all('#data-kartu="([a-z_]+)".*?data-jumlah>(\d+)<#s', $html, $m);

        return array_map('intval', array_combine($m[1], $m[2]));
    }

    public function test_superadmin_melihat_semua_kartu(): void
    {
        $html = $this->masuk(1, 'superadmin', 'Super')->get('/beranda-kerja')->assertOk()->getContent();

        $this->assertSame(
            ['tiket_terbuka', 'gangguan', 'wo_baru', 'wo_berjalan', 'wo_tertunda', 'draf_wo', 'laporan_pending', 'laporan_revisi', 'aduan', 'reimburse', 'pembayaran'],
            array_keys($this->kartuTampil($html))
        );
        $this->assertStringContainsString('Ringkasan keuangan', $html);
        $this->assertStringContainsString('<title>Beranda Kerja |', $html);
    }

    public function test_kartu_disaring_sesuai_izin_role(): void
    {
        $qc = $this->kartuTampil($this->masuk(2, 'petugas_qc')->get('/beranda-kerja')->assertOk()->getContent());
        $this->assertSame(['laporan_revisi'], array_keys($qc));

        $op = $this->masuk(3, 'operator')->get('/beranda-kerja')->assertOk();
        $this->assertSame(['tiket_terbuka', 'gangguan', 'laporan_pending', 'laporan_revisi'], array_keys($this->kartuTampil($op->getContent())));
        $op->assertDontSee('Ringkasan keuangan'); // operator tidak punya izin dashboard
    }

    public function test_jumlah_kartu_sama_dengan_daftar_tujuan(): void
    {
        $this->wo('baru', true);
        $this->wo('baru');
        $this->wo('ditugaskan');
        $this->wo('dikerjakan');
        $this->wo('tertunda');
        $this->wo('selesai');
        $this->laporan('pending');
        $this->laporan('reject');
        $this->laporan('selesai');
        $this->tiket('terbuka');
        $this->tiket('ditutup');

        $res = $this->masuk(1, 'superadmin', 'Super')->get('/beranda-kerja')->assertOk();
        $k = $this->kartuTampil($res->getContent());

        $this->assertSame(1, $k['tiket_terbuka']);
        $this->assertSame(2, $k['wo_baru']);
        $this->assertSame(2, $k['wo_berjalan']);
        $this->assertSame(1, $k['wo_tertunda']);
        $this->assertSame(1, $k['laporan_pending']);
        $this->assertSame(1, $k['laporan_revisi']);
        $this->assertSame(0, $k['draf_wo']);
        $res->assertSee('1 urgen')->assertSee('Tidak ada');

        // filter tujuan kartu "ditugaskan / dikerjakan" menampilkan jumlah yang sama
        $daftar = $this->masuk(1, 'superadmin', 'Super')->get('/work-order?status=berjalan')->assertOk()->viewData('wo');
        $this->assertSame(2, $daftar->total());
        $this->assertEqualsCanonicalizing(['ditugaskan', 'dikerjakan'], collect($daftar->items())->pluck('status')->all());
    }

    public function test_draf_wo_lebih_dari_sehari_tampil_dengan_tautan_wo(): void
    {
        $l = $this->laporan('draft');
        LaporanKerja::whereKey($l->id)->update(['created_at' => now()->subDays(2)]);
        $wo = $this->wo('selesai');
        $wo->update(['laporan_kerja_id' => $l->id]);
        $baru = $this->laporan('draft'); // < 1 hari: belum dihitung
        $this->wo('selesai')->update(['laporan_kerja_id' => $baru->id]);

        $res = $this->masuk(1, 'superadmin', 'Super')->get('/beranda-kerja')->assertOk();
        $this->assertSame(1, $this->kartuTampil($res->getContent())['draf_wo']);
        $res->assertSee(route('work-order.show', $wo->id), false)->assertSee($wo->nomor);
    }

    public function test_saklar_halaman_awal(): void
    {
        $this->assertSame(route('beranda-kerja'), HakAkses::halamanAwal('superadmin'));
        $this->assertSame(route('beranda-kerja'), HakAkses::halamanAwal('petugas_qc'));
        $this->assertSame(route('teknisi.index'), HakAkses::halamanAwal('staff')); // portal teknisi tidak berubah

        PengaturanTagihan::simpan(['beranda_kerja_awal' => '0']);
        $this->assertSame(route('admin.index'), HakAkses::halamanAwal('superadmin'));
        $this->assertSame(route('laporan-admin.create'), HakAkses::halamanAwal('operator'));
        $this->assertSame(route('laporan-admin.index'), HakAkses::halamanAwal('petugas_qc'));
    }

    public function test_form_pengaturan_lama_tanpa_saklar_tidak_mengubah_nilai(): void
    {
        PengaturanTagihan::simpan(['beranda_kerja_awal' => '0']);
        $form = [
            'pembagi_jam' => 208, 'durasi_shift_jam' => 9, 'markup_persen' => 0, 'toleransi_jarak_persen' => 5,
            'menit_per_km_motor' => 1.56, 'menit_per_km_mobil' => 1.76, 'bbm_per_km_motor' => 232, 'bbm_per_km_mobil' => 667,
            'jam_normal_mulai' => '06:00', 'jam_normal_selesai' => '17:00',
            'lembur_tingkat' => [['mulai_jam' => 1, 'pengali' => 1.5]], 'libur_tingkat' => [['mulai_jam' => 1, 'pengali' => 2]],
        ];
        $this->masuk(1, 'superadmin', 'Super')->put(route('pengaturan-tagihan.update'), $form)->assertSessionHasNoErrors();
        PengaturanTagihan::resetCache();
        $this->assertSame('0', PengaturanTagihan::get('beranda_kerja_awal'));

        $this->masuk(1, 'superadmin', 'Super')->put(route('pengaturan-tagihan.update'), $form + ['beranda_kerja_awal' => '1'])->assertSessionHasNoErrors();
        PengaturanTagihan::resetCache();
        $this->assertSame('1', PengaturanTagihan::get('beranda_kerja_awal'));
    }

    public function test_dashboard_lama_tetap_bisa_dibuka_dan_menu_tampil(): void
    {
        $this->masuk(1, 'superadmin', 'Super')->get('/admin')->assertOk()
            ->assertSee(route('beranda-kerja'), false)->assertSee('Beranda Kerja');
    }

    public function test_portal_teknisi_tidak_bisa_membuka_beranda_kerja(): void
    {
        $this->masuk(501, 'staff')->get('/beranda-kerja')->assertRedirect();
    }
}

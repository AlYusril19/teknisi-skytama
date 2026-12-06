<?php

namespace Tests\Feature;

use App\Models\Biaya;
use App\Models\HariLibur;
use App\Models\JadwalKerjaPola;
use App\Models\JadwalKerjaTanggal;
use App\Models\LaporanKerja;
use App\Models\ShiftKerja;
use App\Models\Tagihan;
use App\Models\Teknisi;
use App\Services\JadwalKerja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Keputusan owner setelah C6: pilihan shift di card approval dihapus; jam normal tiap teknisi/helper diambil dari
 * jadwal shift-nya sendiri. Di luar shift = lembur, masuk saat hari liburnya = semua jam lembur.
 * Tarif uji: 501 = 10.000/jam (lembur 20.000), 502 = 20.000/jam (lembur 40.000). 2026-12-01 = Selasa (ISO 2).
 */
class ShiftPerOrangTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        $item = DB::table('item_gaji')->insertGetId(['nama' => 'Gaji pokok', 'jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1]);
        foreach ([501 => 2080000, 502 => 4160000] as $id => $gaji) {
            DB::table('gaji_detail_default')->insert(['teknisi_id' => $id, 'item_gaji_id' => $item, 'jenis' => 'tambah', 'jumlah' => $gaji, 'aktif' => 1]);
            DB::table('users')->insert(['id' => $id, 'name' => $id === 501 ? 'Teknisi A' : 'Helper B', 'role' => 'staff', 'email' => "u{$id}@uji.test", 'password' => 'x']);
        }
        $this->penggunaGudang[501] = ['name' => 'Teknisi A', 'role' => 'staff'];
        $this->penggunaGudang[502] = ['name' => 'Helper B', 'role' => 'staff'];
        JadwalKerja::reset();
    }

    private function laporan(array $isi = []): LaporanKerja
    {
        return LaporanKerja::create($isi + [
            'user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '19:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji shift', 'alamat_kegiatan' => 'Jl. Uji', 'status' => 'pending',
        ]);
    }

    private function polaSelasa(int $uid, string $mulai, string $selesai, string $nama = 'Shift Uji'): ShiftKerja
    {
        $s = ShiftKerja::create(['nama' => $nama, 'jam_mulai' => $mulai, 'jam_selesai' => $selesai, 'aktif' => true]);
        JadwalKerjaPola::create(['user_id' => $uid, 'hari' => 2, 'shift_kerja_id' => $s->id]);
        JadwalKerja::reset();

        return $s;
    }

    private function accept(LaporanKerja $l): array
    {
        $this->masuk(1, 'admin')->put('/laporan-admin/' . $l->id, ['status' => 'selesai'])->assertSessionHas('success');

        return Tagihan::where('laporan_id', $l->id)->whereIn('nama_biaya', ['Biaya Kerja', 'Biaya Lembur', 'Biaya Kerja 2x', 'Biaya Lembur 2x'])
            ->orderBy('id')->get()->map(fn ($t) => [$t->nama_biaya, (float) $t->total_biaya])->all();
    }

    public function test_dalam_shift_sendiri_sama_seperti_dulu(): void
    {
        $s = $this->polaSelasa(501, '08:00:00', '17:00:00');
        $l = $this->laporan();

        $html = $this->masuk(1, 'superadmin', 'Super')->get('/laporan-admin/create')->assertOk()->getContent();
        $this->assertStringNotContainsString('name="shift_id"', $html, 'pilihan shift tidak ada lagi');
        $this->assertStringNotContainsString('data-keterangan-shift', $html, 'semua di dalam shift: tidak ada keterangan');

        $this->assertSame([['Biaya Kerja', 90000.0], ['Biaya Lembur', 40000.0]], $this->accept($l));
        $this->assertSame($s->id, (int) $l->fresh()->shift_id, 'shift pembuat laporan tetap dicatat');
    }

    public function test_shift_siang_datang_pagi_jam_di_luar_shift_lembur(): void
    {
        $this->polaSelasa(501, '13:00:00', '21:00:00', 'Shift 3');
        $l = $this->laporan();

        $this->masuk(1, 'superadmin', 'Super')->get('/laporan-admin/create')->assertOk()
            ->assertSee('data-keterangan-shift', false)->assertSee('Teknisi A')->assertSee('bekerja di luar shift-nya (Shift 3 13:00–21:00)');

        // 13.00–19.00 di dalam shift = 6 jam kerja; 08.00–13.00 = 5 jam lembur
        $this->assertSame([['Biaya Kerja', 60000.0], ['Biaya Lembur', 100000.0]], $this->accept($l));
    }

    public function test_masuk_saat_libur_pribadi_semua_jam_lembur(): void
    {
        $this->polaSelasa(501, '08:00:00', '17:00:00');
        JadwalKerjaTanggal::create(['user_id' => 501, 'tanggal' => '2026-12-01', 'status' => 'libur', 'sumber' => 'admin']);
        JadwalKerja::reset();
        $l = $this->laporan();

        $this->masuk(1, 'superadmin', 'Super')->get('/laporan-admin/create')->assertOk()
            ->assertSee('masuk saat libur → semua jam dihitung lembur');

        $this->assertSame([['Biaya Lembur', 220000.0]], $this->accept($l)); // 11 jam x 20.000
    }

    public function test_tim_tiap_orang_memakai_jadwalnya_sendiri(): void
    {
        $this->polaSelasa(501, '08:00:00', '17:00:00');
        // 502 belum punya jadwal: jam normal bawaan 06–17 (sama dengan dulu)
        $l = $this->laporan();
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502, 'helper' => true]);

        $this->masuk(1, 'superadmin', 'Super')->get('/laporan-admin/create')->assertOk()
            ->assertSee('Helper B')->assertSee('belum punya jadwal shift')->assertDontSee('Teknisi A</strong>', false);

        $this->assertSame([['Biaya Kerja 2x', 270000.0], ['Biaya Lembur 2x', 120000.0]], $this->accept($l));
    }

    public function test_helper_libur_teknisi_masuk_shift(): void
    {
        $this->polaSelasa(501, '08:00:00', '17:00:00');
        $s = ShiftKerja::first();
        JadwalKerjaPola::create(['user_id' => 502, 'hari' => 3, 'shift_kerja_id' => $s->id]); // 502 hanya kerja Rabu: Selasa libur
        JadwalKerja::reset();
        $l = $this->laporan();
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502, 'helper' => true]);

        $this->masuk(1, 'superadmin', 'Super')->get('/laporan-admin/create')->assertOk()
            ->assertSee('Helper B')->assertSee('masuk saat libur');

        // 501: 9 jam x 10.000 + 2 jam x 20.000 ; 502: 11 jam lembur x 40.000
        $this->assertSame([['Biaya Kerja 2x', 90000.0], ['Biaya Lembur 2x', 40000.0 + 440000.0]], $this->accept($l));
    }

    public function test_hari_libur_nasional_tetap_aturan_lama(): void
    {
        $this->polaSelasa(501, '08:00:00', '17:00:00');
        HariLibur::create(['tanggal' => '2026-12-01', 'nama' => 'Libur Uji', 'jenis' => 'nasional']);
        JadwalKerja::reset();
        Biaya::create(['customer_id' => 7, 'jam_kerja' => 0, 'jam_lembur' => 0, 'kabel' => 0, 'transport' => 0, 'jarak_tempuh' => 0]);
        $l = $this->laporan(['jenis_kegiatan' => 'mitra', 'customer_id' => 7]);

        $this->masuk(1, 'superadmin', 'Super')->get('/laporan-admin/create')->assertOk()->assertDontSee('masuk saat libur');

        // libur nasional bukan libur pribadi: jam di dalam shift x2 (9 x 20.000), sesudah shift lembur (2 x 20.000)
        $this->assertSame([['Biaya Kerja', 180000.0], ['Biaya Lembur', 40000.0]], $this->accept($l));
    }

    public function test_tanggal_belum_diatur_bukan_libur(): void
    {
        // hanya punya isian per tanggal (tanpa jadwal tetap), tanggal laporan tidak diisi: dipakai jam normal bawaan seperti dulu
        $s = ShiftKerja::create(['nama' => 'Shift Uji', 'jam_mulai' => '08:00:00', 'jam_selesai' => '17:00:00', 'aktif' => true]);
        JadwalKerjaTanggal::create(['user_id' => 501, 'tanggal' => '2026-12-04', 'status' => 'kerja', 'shift_kerja_id' => $s->id, 'sumber' => 'admin']);
        JadwalKerja::reset();
        $l = $this->laporan();

        $this->masuk(1, 'superadmin', 'Super')->get('/laporan-admin/create')->assertOk()
            ->assertDontSee('masuk saat libur')->assertSee('jadwal tanggal 01-12-2026 belum diatur');

        // shift otomatis dari jam mulai (Shift Uji 08–17): 9 jam kerja, 2 jam lembur, sama dengan sebelum revisi
        $this->assertSame([['Biaya Kerja', 90000.0], ['Biaya Lembur', 40000.0]], $this->accept($l));
    }
}

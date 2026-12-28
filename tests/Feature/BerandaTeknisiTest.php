<?php

namespace Tests\Feature;

use App\Models\JadwalKerjaPola;
use App\Models\LaporanJeda;
use App\Models\LaporanKehadiran;
use App\Models\LaporanKerja;
use App\Models\Reimburse;
use App\Models\ShiftKerja;
use App\Models\Teknisi;
use App\Services\BerandaTeknisi;
use App\Services\JadwalKerja;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Beranda portal teknisi: kinerja per periode, tindak lanjut, tugas, jadwal. 2026-12-01 = Selasa. */
class BerandaTeknisiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        Carbon::setTestNow('2026-12-15 10:00:00'); // Selasa
        $shift = ShiftKerja::create(['nama' => 'Shift Uji', 'jam_mulai' => '08:00:00', 'jam_selesai' => '17:00:00', 'aktif' => true]);
        foreach ([501 => 'PIC A', 502 => 'Rekan B'] as $id => $nama) {
            DB::table('users')->insert(['id' => $id, 'name' => $nama, 'role' => 'staff', 'email' => "u{$id}@uji.test", 'password' => 'x']);
            $this->penggunaGudang[$id] = ['name' => $nama, 'role' => 'staff'];
            JadwalKerjaPola::create(['user_id' => $id, 'hari' => 2, 'shift_kerja_id' => $shift->id]);
        }
        JadwalKerja::reset();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        JadwalKerja::reset();
        parent::tearDown();
    }

    private function laporan(array $isi = []): LaporanKerja
    {
        return LaporanKerja::create($isi + ['user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '09:00:00', 'jam_selesai' => '19:30:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji beranda', 'alamat_kegiatan' => 'Jl. Uji', 'status' => 'selesai']);
    }

    /** Lembur = jadwal shift (bukan batas tetap 21.00), jam = bersih per orang, sama dengan detail laporan. */
    public function test_jam_dan_lembur_sama_dengan_detail_laporan(): void
    {
        $l = $this->laporan(); // shift 08-17, pulang 19.30
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502]);
        LaporanJeda::create(['laporan_id' => $l->id, 'user_id' => null, 'mulai' => '2026-12-01 18:00', 'selesai' => '2026-12-01 18:30', 'alasan' => 'cuaca']);
        LaporanKehadiran::create(['laporan_id' => $l->id, 'user_id' => '502', 'mulai' => '2026-12-01 14:00', 'selesai' => '2026-12-01 18:15', 'sumber' => 'sendiri']);
        $this->laporan(['tanggal_kegiatan' => '2026-12-02', 'jam_mulai' => '09:00:00', 'jam_selesai' => '12:00:00', 'jenis_kegiatan' => 'pemasangan']); // hari libur PIC
        $this->laporan(['tanggal_kegiatan' => '2026-11-24', 'jam_selesai' => '18:00:00']); // periode lalu: 9 jam, lembur 1 jam
        $this->laporan(['status' => 'pending']); // belum disetujui: tidak dihitung

        $k = BerandaTeknisi::kinerja(501, BerandaTeknisi::periode(12, 2026));
        $this->assertSame([2, 13 * 3600, 5 * 3600], [$k['laporan'], $k['kerja'], $k['lembur']]);
        $this->assertSame([1, 9 * 3600, 3600], [$k['lalu']['laporan'], $k['lalu']['kerja'], $k['lalu']['lembur']]);
        $this->assertSame([2, 12], [$k['aktif'], $k['puncak']]);
        $this->assertSame(['Perbaikan', 'Pemasangan'], array_keys($k['jenis']));
        $this->assertSame($k['kerja'], array_sum(array_column($k['hari'], 'kerja')));

        $this->masuk(501, 'staff')->get('/teknisi')->assertOk()->assertSee('13j')->assertSee('termasuk lembur 2 jam')->assertSee('periode lalu 9j');
        $this->get('/teknisi?bulan=11&tahun=2026')->assertOk()->assertSee('November 2026')->assertSee('29 Okt');
        $this->masuk(502, 'staff')->get('/teknisi')->assertOk()->assertSee('4j 15m')->assertSee('1j 15m');
    }

    public function test_periode_29_sampai_28(): void
    {
        $p = fn (...$x) => array_map(fn ($k) => BerandaTeknisi::periode(...$x)[$k]->toDateString(), ['dari', 'sampai']);
        $this->assertSame(['2026-11-29', '2026-12-28'], $p());
        Carbon::setTestNow('2026-12-29 08:00:00'); // sudah masuk periode Januari
        $this->assertSame(['2026-12-29', '2027-01-28'], $p());
        $this->assertNull(BerandaTeknisi::periode()['berikut']);
        $this->assertSame('2027-01-01', BerandaTeknisi::periode(12, 2026)['berikut']->toDateString());
        $this->assertSame(['2027-03-01', '2027-03-28'], $p(3, 2027)); // Februari 28 hari
        $this->assertSame(['2026-12-29', '2027-01-28'], $p('abc', '99')); // isian asal
        $this->masuk(501, 'staff')->get('/teknisi?bulan[]=1&tahun=x')->assertOk();
    }

    public function test_perlu_ditindaklanjuti_dan_tugas(): void
    {
        $this->masuk(501, 'staff')->get('/teknisi')->assertOk()->assertDontSee('Perlu ditindaklanjuti')->assertSee('Shift Uji 08:00–17:00')->assertSee('Jadwal 7 hari');

        $tolak = $this->laporan(['status' => 'reject']);
        $this->laporan(['status' => 'draft']);
        $minta = $this->laporan(['user_id' => 502, 'status' => 'draft']);
        Teknisi::create(['laporan_id' => $minta->id, 'teknisi_id' => 501]);
        LaporanKehadiran::create(['laporan_id' => $minta->id, 'user_id' => '501', 'mulai' => '2026-12-01 09:00', 'selesai' => '2026-12-01 10:00', 'sumber' => 'menunggu']);
        Reimburse::create(['user_id' => '501', 'jenis' => 'bbm', 'tanggal_beli' => '2026-12-01', 'nominal' => 50000, 'status' => 'diajukan', 'foto_nota' => 'x.jpg']);
        Reimburse::create(['user_id' => '502', 'jenis' => 'bbm', 'tanggal_beli' => '2026-12-01', 'nominal' => 70000, 'status' => 'ditolak', 'foto_nota' => 'x.jpg']);

        $this->get('/teknisi')->assertOk()->assertSee('1 laporan ditolak')->assertSee(route('laporan.edit', $tolak->id))
            ->assertSee('1 laporan menunggu jam Anda')->assertSee(route('laporan-jam-saya.edit', $minta->id))
            ->assertSee('1 laporan masih draft')->assertSee('Rp 50.000')->assertDontSee('reimburse ditolak');
        $this->masuk(502, 'staff')->get('/teknisi')->assertOk()->assertSee('1 reimburse ditolak')->assertDontSee('laporan ditolak')->assertDontSee('menunggu jam Anda');
    }

    /** Tabel fitur lain belum dimigrasi: beranda tetap terbuka. */
    public function test_tetap_terbuka_bila_satu_bagian_gagal(): void
    {
        $this->laporan();
        $this->assertSame('cadangan', BerandaTeknisi::aman('uji', fn () => DB::table('tidak_ada')->get(), 'cadangan'));
        $this->masuk(501, 'staff');
        foreach (['tugas', 'kinerja'] as $kosong) {
            view()->composer('teknisi.dashboard', fn ($v) => $v->with($kosong, null));
            $this->get('/teknisi')->assertOk()->assertSee('Laporan terakhir');
        }
    }
}

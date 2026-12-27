<?php

namespace Tests\Feature;

use App\Models\Kendaraan;
use App\Models\LaporanKendaraan;
use App\Models\LaporanKerja;
use App\Models\Reimburse;
use App\Models\Teknisi;
use App\Services\KendaraanLaporan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Bug: satu motor dipilih dua orang di laporan yang sama dihitung dua kendaraan (BBM 2x, reimburse 2x).
 * Aturan: kendaraan yang sama di satu laporan hanya berangkat sekali; pemakai berikutnya otomatis "Bersama".
 */
class KendaraanBersamaTest extends TestCase
{
    use RefreshDatabase;

    private Kendaraan $motor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        foreach ([7501 => 'Teknisi A', 7502 => 'Rekan B', 7503 => 'Tim C'] as $id => $nama) {
            DB::table('users')->insert(['id' => $id, 'name' => $nama, 'role' => 'staff', 'email' => "u{$id}@uji.test", 'password' => 'x']);
            $this->penggunaGudang[$id] = ['name' => $nama, 'role' => 'staff'];
        }
        $this->motor = Kendaraan::create(['nama' => 'Motor Kantor 1', 'jenis' => 'Motor', 'kepemilikan' => 'pribadi', 'konsumsi_bbm' => 40, 'harga_bbm' => 10000, 'aktif' => true]);
        DB::table('biaya')->insert(['customer_id' => 2, 'transport' => 20000, 'jarak_tempuh' => 10]);
    }

    private function formMitra(array $isi = []): array
    {
        return $isi + [
            'jenis_kegiatan' => 'mitra', 'jenis_pekerjaan_mitra' => 'perbaikan', 'customer_id' => 2, 'keterangan_kegiatan' => 'uji motor bersama', 'alamat_kegiatan' => 'Jl. Uji',
            'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00', 'jam_selesai' => '12:00', 'status' => 'pending',
        ];
    }

    public function test_rekan_memilih_motor_yang_sama_otomatis_bersama(): void
    {
        $this->masuk(7501, 'staff', 'Teknisi A')->post('/laporan', $this->formMitra([
            'kendaraan_id' => $this->motor->id,
            'teknisi_ids' => [7502],
            'kendaraan_rekan' => [7502 => $this->motor->id],
            'reimburse' => [7502 => ['nominal' => 25000]],
        ]))->assertSessionHas('success', fn ($p) => str_contains($p, 'dicatat Bersama'));

        $l = LaporanKerja::where('keterangan_kegiatan', 'uji motor bersama')->firstOrFail();
        $this->assertSame($this->motor->id, (int) LaporanKendaraan::where('laporan_id', $l->id)->where('user_id', '7501')->value('kendaraan_id'), 'pelapor tetap membawa motor');
        $this->assertNull(LaporanKendaraan::where('laporan_id', $l->id)->where('user_id', '7502')->value('kendaraan_id'), 'rekan jadi Bersama');
        $this->assertFalse(Reimburse::where('laporan_id', $l->id)->where('user_id', '7502')->exists(), 'yang bonceng tidak bisa reimburse BBM motor yang sama');

        $r = KendaraanLaporan::rumus($l->fresh(), \App\Models\Biaya::first(), false);
        $this->assertCount(1, $r['kendaraan_list'], 'motor dihitung sekali');
        $this->assertCount(2, $r['waktu_list'], 'waktu perjalanan tetap per orang');
        $this->assertStringStartsWith('bersama', $r['waktu_list'][1]['naik']);
    }

    public function test_data_lama_dengan_motor_ganda_dihitung_sekali(): void
    {
        $l = LaporanKerja::create(['user_id' => 7501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '12:00:00',
            'jenis_kegiatan' => 'mitra', 'customer_id' => 2, 'keterangan_kegiatan' => 'x', 'alamat_kegiatan' => 'x', 'status' => 'pending',
            'kendaraan_id' => $this->motor->id, 'kendaraan_per_orang' => true]);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 7502]);
        LaporanKendaraan::create(['laporan_id' => $l->id, 'user_id' => '7501', 'peran' => 'pelapor', 'kendaraan_id' => $this->motor->id]);
        LaporanKendaraan::create(['laporan_id' => $l->id, 'user_id' => '7502', 'peran' => 'teknisi', 'kendaraan_id' => $this->motor->id]);

        $r = KendaraanLaporan::rumus($l, \App\Models\Biaya::first(), false);
        $bbmSekali = round(10000 / 40 * (10 * 1.05 * 2));
        $this->assertCount(1, $r['kendaraan_list']);
        $this->assertEquals($bbmSekali, $r['total_kendaraan']);
        $this->assertContains('Rekan B', $r['bersama']);
        $this->assertTrue(collect($r['peringatan'])->contains(fn ($p) => str_contains($p, 'kendaraan yang sama')));
    }

    public function test_dua_motor_berbeda_tetap_dua(): void
    {
        $motor2 = Kendaraan::create(['nama' => 'Motor Kantor 2', 'jenis' => 'Motor', 'kepemilikan' => 'kantor', 'konsumsi_bbm' => 40, 'harga_bbm' => 10000, 'aktif' => true]);
        $this->masuk(7501, 'staff', 'Teknisi A')->post('/laporan', $this->formMitra([
            'kendaraan_id' => $this->motor->id, 'teknisi_ids' => [7502], 'kendaraan_rekan' => [7502 => $motor2->id],
        ]))->assertSessionHas('success');
        $l = LaporanKerja::where('keterangan_kegiatan', 'uji motor bersama')->firstOrFail();

        $this->assertCount(2, KendaraanLaporan::rumus($l, \App\Models\Biaya::first(), false)['kendaraan_list']);
    }

    public function test_tim_gabung_dengan_motor_yang_sama_jadi_bersama(): void
    {
        $this->masuk(7501, 'staff', 'Teknisi A')->post('/laporan', $this->formMitra(['kendaraan_id' => $this->motor->id, 'status' => 'draft']))->assertSessionHas('success');
        $l = LaporanKerja::where('keterangan_kegiatan', 'uji motor bersama')->firstOrFail();

        $this->masuk(7503, 'staff', 'Tim C')->post('/laporan-gabung/' . $l->id, [
            'tanggal_datang' => '2026-12-01', 'jam_datang' => '10:00', 'jam_pulang' => '12:00', 'kendaraan_id' => $this->motor->id,
        ])->assertSessionHas('success');

        $this->assertNull(LaporanKendaraan::where('laporan_id', $l->id)->where('user_id', '7503')->value('kendaraan_id'));
        $this->assertCount(1, KendaraanLaporan::rumus($l->fresh(), \App\Models\Biaya::first(), false)['kendaraan_list']);
    }
}

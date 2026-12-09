<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Biaya;
use App\Models\LaporanKerja;
use App\Models\Penagihan;
use App\Models\Penjualan;
use App\Models\Tagihan;
use App\Services\DiskonTagihan;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Integrasi finance tahap 1: tagihan sebelum diskon & potongan tercatat, total invoice dibekukan.
 * Nilai yang ditagihkan (total_biaya) harus SAMA dengan rumus sekarang (lihat TagihanLamaTest).
 */
class DiskonTagihanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        DiskonTagihan::reset();
        PengaturanTagihan::resetCache(); // saklar mesin baru dari tes lain tidak terbawa (cache statis)
        $item = DB::table('item_gaji')->insertGetId(['nama' => 'Gaji pokok', 'jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1]);
        // 2.080.000 / 26 / 8 = 10.000 per jam
        DB::table('gaji_detail_default')->insert(['teknisi_id' => 501, 'item_gaji_id' => $item, 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => 1]);
        $this->penggunaGudang[501] = ['name' => 'Teknisi A', 'role' => 'staff'];
        Biaya::create(['customer_id' => 7, 'jam_kerja' => 0, 'jam_lembur' => 0, 'kabel' => 0, 'transport' => 50000, 'jarak_tempuh' => 0]);
    }

    private function laporan(): LaporanKerja
    {
        return LaporanKerja::create([
            'user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '19:00:00',
            'jenis_kegiatan' => 'mitra', 'customer_id' => 7, 'keterangan_kegiatan' => 'uji', 'status' => 'pending',
        ]);
    }

    /** @return array<int, array{0:string,1:float,2:float|null,3:float|null}> */
    private function baris(LaporanKerja $l): array
    {
        return Tagihan::where('laporan_id', $l->id)->orderBy('id')->get()
            ->map(fn ($t) => [$t->nama_biaya, (float) $t->total_biaya, $t->total_sebelum_diskon === null ? null : (float) $t->total_sebelum_diskon, $t->potongan_diskon === null ? null : (float) $t->potongan_diskon])->all();
    }

    public function test_rumus_lama_mencatat_sebelum_diskon_tanpa_mengubah_tagihan(): void
    {
        $l = $this->laporan();
        $this->masuk(1, 'admin')->put('/laporan-admin/' . $l->id, ['status' => 'selesai', 'diskon' => 10])->assertSessionHas('success');

        // tanpa diskon: kerja 90.000, lembur 40.000, transport 50.000 → ditagih 90%
        $this->assertSame([
            ['Biaya Kerja (10% Off)', 81000.0, 90000.0, 9000.0],
            ['Biaya Lembur (10% Off)', 36000.0, 40000.0, 4000.0],
            ['Biaya Transport', 45000.0, 50000.0, 5000.0],
        ], $this->baris($l));
    }

    public function test_tanpa_diskon_sebelum_sama_dengan_tagihan(): void
    {
        $l = $this->laporan();
        $this->masuk(1, 'admin')->put('/laporan-admin/' . $l->id, ['status' => 'selesai'])->assertSessionHas('success');

        $this->assertSame([
            ['Biaya Kerja', 90000.0, 90000.0, 0.0],
            ['Biaya Lembur', 40000.0, 40000.0, 0.0],
            ['Biaya Transport', 50000.0, 50000.0, 0.0],
        ], $this->baris($l));
    }

    public function test_mesin_baru_mencatat_sebelum_diskon(): void
    {
        PengaturanTagihan::simpan(['tagihan_baru_aktif' => '1']);
        $tanpa = $this->laporan();
        $this->masuk(1, 'admin')->put('/laporan-admin/' . $tanpa->id, ['status' => 'selesai'])->assertSessionHas('success');
        $asli = collect($this->baris($tanpa))->mapWithKeys(fn ($b) => [preg_replace('/ \(.*$/', '', $b[0]) => $b[1]]);

        $l = LaporanKerja::create(['user_id' => 501, 'tanggal_kegiatan' => '2026-12-02', 'jam_mulai' => '08:00:00', 'jam_selesai' => '19:00:00',
            'jenis_kegiatan' => 'mitra', 'customer_id' => 7, 'keterangan_kegiatan' => 'uji', 'status' => 'pending']);
        $this->masuk(1, 'admin')->put('/laporan-admin/' . $l->id, ['status' => 'selesai', 'diskon' => 20])->assertSessionHas('success');

        foreach ($this->baris($l) as [$nama, $total, $sebelum, $potongan]) {
            $kunci = preg_replace('/ \(.*$/', '', $nama);
            $this->assertEquals($asli[$kunci], $sebelum, "$nama: sebelum diskon = nilai tanpa diskon");
            $this->assertEquals($sebelum - $total, $potongan);
            $this->assertEqualsWithDelta($sebelum * 0.8, $total, 1, "$nama: ditagih 80%");
        }
    }

    public function test_total_invoice_dibekukan_dan_perubahan_tercatat(): void
    {
        $l = $this->laporan();
        $this->masuk(1, 'admin')->put('/laporan-admin/' . $l->id, ['status' => 'selesai', 'diskon' => 10])->assertSessionHas('success');

        // sebelum masuk invoice, admin mengubah baris kerja (berdiskon 10%) jadi 72.000 → persen potongan baris tetap 10%
        $kerja = Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'like', 'Biaya Kerja%')->firstOrFail();
        $this->masuk(1, 'admin')->put(route('tagihan-laporan.update', $l->id), [
            'baris' => [['id' => $kerja->id, 'nama_biaya' => $kerja->nama_biaya, 'total_biaya' => 72000]],
        ])->assertSessionHas('success');
        $kerja->refresh();
        $this->assertSame([72000.0, 80000.0, 8000.0], [(float) $kerja->total_biaya, (float) $kerja->total_sebelum_diskon, (float) $kerja->potongan_diskon]);

        $p = Penagihan::create(['customer_id' => 7, 'user_id' => 1, 'tanggal_tagihan' => '2026-12-05', 'status' => 'baru']);
        $l->forceFill(['penagihan_id' => $p->id])->save();
        Penjualan::create(['penjualan_id' => 9001, 'penagihan_id' => $p->id, 'total_biaya' => 20000, 'tanggal_penjualan' => '2026-12-01']);

        $p->refresh();
        // laporan: 170.000 sebelum, 17.000 diskon; barang 20.000 tanpa diskon
        $this->assertSame([190000.0, 17000.0, 173000.0], [(float) $p->total_sebelum_diskon, (float) $p->total_diskon, (float) $p->total_tagihan]);
        $this->assertEquals($p->totalNominal(), (float) $p->total_tagihan, 'sama dengan rumus invoice sekarang');
        $this->assertNotNull($p->total_dibekukan_at);
        $this->assertSame(0, AuditLog::where('aksi', 'penagihan.total_berubah')->count(), 'pembuatan invoice bukan perubahan');

        // baris berubah setelah invoice terbit (jalur mitra tidak terdaftar yang belum dibayar): dibekukan ulang + audit
        $lembur = Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'like', 'Biaya Lembur%')->firstOrFail();
        $lembur->update(['total_biaya' => 27000] + DiskonTagihan::kolomUbahManual($lembur, 27000));
        $p->refresh();
        $this->assertSame([180000.0, 16000.0, 164000.0], [(float) $p->total_sebelum_diskon, (float) $p->total_diskon, (float) $p->total_tagihan]);
        $log = AuditLog::where('aksi', 'penagihan.total_berubah')->latest('id')->firstOrFail();
        $this->assertSame(173000.0, (float) $log->sebelum['total_tagihan']);
        $this->assertSame(164000.0, (float) $log->sesudah['total_tagihan']);
    }

    public function test_perintah_isi_data_lama(): void
    {
        $l = $this->laporan();
        $isi = fn (array $kolom) => DB::table('tagihan')->insertGetId($kolom + ['laporan_id' => $l->id, 'created_at' => now(), 'updated_at' => now()]);
        $tanpa = $isi(['nama_biaya' => 'Biaya Barang', 'total_biaya' => 55000]);
        $v2 = $isi(['nama_biaya' => 'Biaya Kerja (20% Off)', 'total_biaya' => 80000, 'rincian' => json_encode(['mesin' => 'v2', 'diskon_persen' => 20])]);
        $transport = $isi(['nama_biaya' => 'Biaya Transport', 'total_biaya' => 70000, 'rincian' => json_encode(['jenis' => 'transport', 'diskon_persen' => 20, 'perjalanan' => ['total' => 30000]])]);
        $manual = $isi(['nama_biaya' => 'Biaya Lembur (50% Off)', 'total_biaya' => 20000, 'rincian' => json_encode(['manual' => ['sebelum' => ['nama' => 'Biaya Lembur', 'total' => 40000]]])]);
        $ragu = $isi(['nama_biaya' => 'Biaya Kerja (100% Off)', 'total_biaya' => 0]);
        $p = Penagihan::create(['customer_id' => 7, 'user_id' => 1, 'tanggal_tagihan' => '2026-12-05', 'status' => 'baru']);
        DB::table('penagihan')->where('id', $p->id)->update(['total_tagihan' => null, 'total_dibekukan_at' => null]);
        $l->forceFill(['penagihan_id' => $p->id])->saveQuietly();

        $this->artisan('finance:isi-diskon-tagihan --coba')->assertSuccessful();
        $this->assertNull(DB::table('tagihan')->where('id', $v2)->value('total_sebelum_diskon'), '--coba tidak menyimpan');

        $this->artisan('finance:isi-diskon-tagihan')->assertSuccessful();
        $nilai = fn ($id) => array_map(fn ($v) => $v === null ? null : (float) $v, (array) DB::table('tagihan')->where('id', $id)->first(['total_sebelum_diskon', 'potongan_diskon']));
        $this->assertSame(['total_sebelum_diskon' => 55000.0, 'potongan_diskon' => 0.0], $nilai($tanpa));
        $this->assertSame(['total_sebelum_diskon' => 100000.0, 'potongan_diskon' => 20000.0], $nilai($v2));
        $this->assertSame(['total_sebelum_diskon' => 80000.0, 'potongan_diskon' => 10000.0], $nilai($transport), 'perjalanan 30.000 tidak didiskon');
        $this->assertSame(['total_sebelum_diskon' => 40000.0, 'potongan_diskon' => 20000.0], $nilai($manual));
        $this->assertSame(['total_sebelum_diskon' => null, 'potongan_diskon' => null], $nilai($ragu), 'tidak ditebak');
        $this->assertSame(['55000', '80000', '70000', '20000', '0'], DB::table('tagihan')->orderBy('id')->pluck('total_biaya')->map(fn ($v) => (string) (int) $v)->all(), 'nilai ditagih tidak berubah');

        // invoice dibekukan: total tagihan pasti, sebelum diskon kosong karena ada baris yang tidak pasti
        $p->refresh();
        $this->assertSame(225000.0, (float) $p->total_tagihan);
        $this->assertNull($p->total_sebelum_diskon);
    }
}

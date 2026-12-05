<?php

namespace Tests\Feature;

use App\Models\Biaya;
use App\Models\LaporanKerja;
use App\Models\Tagihan;
use App\Models\Teknisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pengunci rumus tagihan LAMA (saklar tagihan_baru_aktif = 0, kondisi production).
 * Angka di sini adalah hasil rumus sekarang: bila tes ini gagal setelah perubahan kode,
 * berarti tagihan mitra ikut berubah. Jangan "membetulkan" angkanya tanpa persetujuan owner.
 *
 * Rumus: tarif/jam = gaji / 26 / 8; jam normal 06:00–17:00; lembur = 2 x tarif, dibulatkan ke atas per jam.
 */
class TagihanLamaTest extends TestCase
{
    use RefreshDatabase;

    private int $itemGaji;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        $this->itemGaji = DB::table('item_gaji')->insertGetId(['nama' => 'Gaji pokok', 'jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1]);
        // 2.080.000 / 26 / 8 = 10.000 per jam (staff 501); 4.160.000 = 20.000 per jam (staff 502)
        $this->gaji(501, 2080000);
        $this->gaji(502, 4160000);
        $this->penggunaGudang[501] = ['name' => 'Teknisi A', 'role' => 'staff'];
        $this->penggunaGudang[502] = ['name' => 'Teknisi B', 'role' => 'staff'];
    }

    private function gaji(int $userId, int $jumlah): void
    {
        DB::table('gaji_detail_default')->insert(['teknisi_id' => $userId, 'item_gaji_id' => $this->itemGaji, 'jenis' => 'tambah', 'jumlah' => $jumlah, 'aktif' => 1]);
    }

    private function laporan(array $isi = []): LaporanKerja
    {
        return LaporanKerja::create($isi + [
            'user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '19:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji tagihan', 'status' => 'pending',
        ]);
    }

    private function accept(LaporanKerja $l, array $data = [])
    {
        return $this->masuk(1, 'admin')->put('/laporan-admin/' . $l->id, $data + ['status' => 'selesai']);
    }

    private function tagihan(LaporanKerja $l): array
    {
        return Tagihan::where('laporan_id', $l->id)->orderBy('id')->get()
            ->map(fn ($t) => [$t->nama_biaya, (float) $t->total_biaya])->all();
    }

    public function test_satu_teknisi_kerja_dan_lembur(): void
    {
        $l = $this->laporan();
        $this->accept($l)->assertSessionHas('success');

        $this->assertSame('selesai', $l->fresh()->status);
        $this->assertSame([['Biaya Kerja', 90000.0], ['Biaya Lembur', 40000.0]], $this->tagihan($l));
    }

    public function test_tim_dua_teknisi_dijumlahkan(): void
    {
        $l = $this->laporan();
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 502, 'helper' => false]);
        $this->accept($l)->assertSessionHas('success');

        // (10.000 + 20.000) x 9 jam ; (20.000 + 40.000) x 2 jam lembur
        $this->assertSame([['Biaya Kerja 2x', 270000.0], ['Biaya Lembur 2x', 120000.0]], $this->tagihan($l));
    }

    public function test_diskon_dan_tanpa_lembur(): void
    {
        $l = $this->laporan(['jam_selesai' => '12:00:00']);
        $this->accept($l, ['diskon' => 10])->assertSessionHas('success');

        $this->assertSame([['Biaya Kerja (10% Off)', 36000.0]], $this->tagihan($l));
    }

    public function test_mitra_transport_hanya_laporan_pertama_hari_itu(): void
    {
        Biaya::create(['customer_id' => 7, 'jam_kerja' => 0, 'jam_lembur' => 0, 'kabel' => 0, 'transport' => 50000, 'jarak_tempuh' => 0]);
        $pertama = $this->laporan(['jenis_kegiatan' => 'mitra', 'customer_id' => 7, 'jam_selesai' => '12:00:00']);
        $this->accept($pertama)->assertSessionHas('success');
        $this->assertSame([['Biaya Kerja', 40000.0], ['Biaya Transport', 50000.0]], $this->tagihan($pertama));

        $kedua = $this->laporan(['jenis_kegiatan' => 'mitra', 'customer_id' => 7, 'jam_mulai' => '13:00:00', 'jam_selesai' => '15:00:00']);
        $this->accept($kedua)->assertSessionHas('success');
        $this->assertSame([['Biaya Kerja', 20000.0]], $this->tagihan($kedua), 'transport kedua hanya jika admin mencentang');
    }

    public function test_mitra_tanpa_biaya_customer_ditolak(): void
    {
        $l = $this->laporan(['jenis_kegiatan' => 'mitra', 'customer_id' => 8]);
        $this->accept($l)->assertSessionHas('error');

        $this->assertSame('pending', $l->fresh()->status);
        $this->assertSame([], $this->tagihan($l));
    }

    public function test_barang_keluar_dikirim_ke_gudang_sekali(): void
    {
        $l = $this->laporan(['barang' => json_encode([['id' => 101, 'jumlah' => 2]])]);
        $this->palsukanApi(['/api/get-barang-global' => \Illuminate\Support\Facades\Http::response([['id' => 101, 'nama_barang' => 'Kabel', 'stok' => 50]])]);
        $this->accept($l)->assertSessionHas('success');

        $penjualan = array_values(array_filter($this->kirimanGudang, fn ($k) => $k[0] === 'POST' && str_ends_with($k[1], '/api/penjualan')));
        $this->assertCount(1, $penjualan);
        $this->assertSame($l->id, $penjualan[0][2]['laporan_id']);
    }

    public function test_reject_tidak_membuat_tagihan(): void
    {
        $l = $this->laporan();
        // sejak C5 (K-5) "Minta revisi" wajib disertai catatan; tagihan tetap tidak dibuat
        $this->masuk(1, 'admin')->put('/laporan-admin/' . $l->id, ['status' => 'reject', 'catatan_revisi' => 'foto belum ada']);

        $this->assertSame('reject', $l->fresh()->status);
        $this->assertSame([], $this->tagihan($l));
    }
}

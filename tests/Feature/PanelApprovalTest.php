<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramNotification;
use App\Models\AuditLog;
use App\Models\ChatLaporan;
use App\Models\JenisPekerjaan;
use App\Models\LaporanKerja;
use App\Models\Tagihan;
use App\Models\WorkOrder;
use App\Models\WorkOrderPelanggan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** C5: panel approval — label Setujui / Minta revisi, catatan revisi wajib, kartu data pekerjaan dari WO. */
class PanelApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        $item = DB::table('item_gaji')->insertGetId(['nama' => 'Gaji pokok', 'jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1]);
        DB::table('gaji_detail_default')->insert(['teknisi_id' => 501, 'item_gaji_id' => $item, 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => 1]);
        $this->penggunaGudang[501] = ['name' => 'Teknisi A', 'role' => 'staff'];
    }

    private function laporan(): LaporanKerja
    {
        return LaporanKerja::create([
            'user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '19:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji panel', 'alamat_kegiatan' => 'Jl. Uji', 'status' => 'pending',
        ]);
    }

    private function kirim(LaporanKerja $l, array $data)
    {
        return $this->masuk(1, 'admin', 'Admin Uji')->put('/laporan-admin/' . $l->id, $data);
    }

    public function test_minta_revisi_tanpa_catatan_ditolak(): void
    {
        $l = $this->laporan();
        $this->kirim($l, ['status' => 'reject', 'catatan_revisi' => '  '])->assertSessionHasErrors('catatan_revisi');

        $this->assertSame('pending', $l->fresh()->status);
        $this->assertSame(0, ChatLaporan::count());
        Bus::assertNotDispatched(SendTelegramNotification::class);
    }

    public function test_minta_revisi_menyimpan_catatan_ke_komentar_audit_dan_telegram(): void
    {
        $l = $this->laporan();
        $this->kirim($l, ['status' => 'reject', 'catatan_revisi' => 'Foto ODP belum ada'])->assertSessionHasNoErrors();

        $this->assertSame('reject', $l->fresh()->status);
        $this->assertSame([], Tagihan::where('laporan_id', $l->id)->pluck('id')->all());

        $c = ChatLaporan::where('laporan_id', $l->id)->sole();
        $this->assertSame('Minta revisi: Foto ODP belum ada', $c->isi);
        $this->assertSame(1, (int) $c->user_id);

        $a = AuditLog::where('aksi', 'laporan.reject')->sole();
        $this->assertSame(501, (int) $a->sesudah['user_id'], 'KPI revisi tetap terbaca');
        $this->assertSame('Foto ODP belum ada', $a->sesudah['catatan']);

        Bus::assertDispatched(SendTelegramNotification::class, function ($job) {
            $isi = json_encode((array) $job);

            return str_contains($isi, 'Catatan revisi: Foto ODP belum ada') && str_contains($isi, 'tg501');
        });
    }

    public function test_setujui_tetap_sama_dan_catatan_diabaikan(): void
    {
        $l = $this->laporan();
        $this->kirim($l, ['status' => 'selesai', 'catatan_revisi' => 'tidak dipakai'])->assertSessionHas('success');

        $this->assertSame('selesai', $l->fresh()->status);
        $this->assertSame([['Biaya Kerja', 90000.0], ['Biaya Lembur', 40000.0]],
            Tagihan::where('laporan_id', $l->id)->orderBy('id')->get()->map(fn ($t) => [$t->nama_biaya, (float) $t->total_biaya])->all());
        $this->assertSame(0, ChatLaporan::count());
        $this->assertSame(0, AuditLog::where('aksi', 'laporan.reject')->count());
    }

    public function test_halaman_antrean_label_baru_dan_kartu_wo(): void
    {
        $l = $this->laporan();
        $wo = WorkOrder::create([
            'nomor' => 'WO-PANEL01', 'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'tinggi', 'cakupan' => 'pelanggan', 'deskripsi' => 'x', 'status' => 'selesai', 'catatan_teknisi' => 'konektor diganti', 'laporan_kerja_id' => $l->id,
        ]);
        WorkOrderPelanggan::create(['work_order_id' => $wo->id, 'billing_customer_id' => 55,
            'snapshot' => ['kode' => 'PLG001', 'nama' => 'Budi Uji', 'alamat' => 'Jl. Melati 3', 'layanan' => ['paket' => 'Home 20M']], 'manual' => false]);

        $this->masuk(1, 'admin')->get('/laporan-admin/create')->assertOk()
            ->assertSee('Setujui')->assertSee('Minta revisi')->assertSee('Kirim permintaan revisi')
            ->assertSee('name="status" value="selesai"', false)->assertSee('name="status" value="reject"', false)
            ->assertSee('WO-PANEL01')->assertSee('Budi Uji')->assertSee('Home 20M')->assertSee('konektor diganti')
            ->assertDontSee('Detail lengkap')->assertDontSee('href="' . route('laporan-admin.show', $l->id) . '"', false)
            ->assertSee('d-flex flex-wrap gap-1', false);
    }

    public function test_antrean_memisahkan_laporan_mitra_dan_biasa(): void
    {
        $buat = fn (string $ket, array $isi = []) => tap($this->laporan(), fn ($l) => $l->update($isi + ['keterangan_kegiatan' => $ket]));
        $buat('biasa-satu');
        $this->masuk(1, 'admin')->get('/laporan-admin/create')->assertOk()->assertSee('biasa-satu'); // belum ada mitra: langsung tab biasa

        $buat('mitra-jenis', ['jenis_kegiatan' => 'mitra']);
        $buat('mitra-customer', ['customer_id' => 77]);
        $luar = DB::table('mitra_luar')->insertGetId(['nama' => 'Toko Luar', 'created_at' => now(), 'updated_at' => now()]);
        $buat('mitra-tak-terdaftar', ['jenis_kegiatan' => 'mitra', 'mitra_luar_id' => $luar]);

        foreach (['/laporan-admin/create', '/laporan-admin/create?kelompok=mitra', '/laporan-admin/create?kelompok[]=x'] as $url) {
            $this->get($url)->assertOk()->assertSee('mitra-jenis')->assertSee('mitra-customer')->assertSee('mitra-tak-terdaftar')->assertDontSee('biasa-satu')
                ->assertViewHas('jumlahKelompok', ['mitra' => 3, 'biasa' => 1]);
        }
        $this->get('/laporan-admin/create?kelompok=biasa')->assertOk()->assertSee('biasa-satu')->assertDontSee('mitra-jenis')->assertDontSee('mitra-customer');

        LaporanKerja::where('keterangan_kegiatan', 'biasa-satu')->update(['status' => 'reject']);
        $this->get('/laporan-admin/create?kelompok=biasa')->assertOk()->assertSee('Tidak ada laporan biasa')->assertSee('Lihat 3 laporan mitra');
    }

    public function test_halaman_antrean_membawa_kelompok_dan_mundur_bila_kosong(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->laporan();
        }
        $this->masuk(1, 'admin')->get('/laporan-admin/create?kelompok=biasa')->assertOk()->assertSee('kelompok=biasa&amp;page=2', false);
        LaporanKerja::latest('id')->first()->update(['status' => 'selesai']);
        $this->withSession(['success' => 'berhasil', '_flash' => ['old' => [], 'new' => ['success']]])->get('/laporan-admin/create?kelompok=biasa&page=2')
            ->assertRedirect('/laporan-admin/create?kelompok=biasa&page=1')->assertSessionHas('success');
    }
}

<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisPekerjaan;
use App\Models\Pengaturan;
use App\Models\Tiket;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use App\Models\WorkOrderPelanggan;
use App\Models\WorkOrderTeknisi;
use App\Services\PengaturanTagihan;
use App\Services\WajibPelangganBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Close WO / tiket dari daftar, tutup tiket terlewat lewat WO yang sudah selesai,
 * dan saklar "Wajib pelanggan Billing" (pelanggan isi manual ditolak untuk data baru).
 */
class CloseDariDaftarTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 901;
    private const TEKNISI = 701;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi([
            'customers/PLG001' => Http::response(['data' => [
                'id' => 55, 'customer_code' => 'PLG001', 'name' => 'Budi Uji', 'phone' => '0812', 'address' => 'Jl. Uji 1', 'village' => 'Sukamaju', 'services' => [],
            ]]),
        ]);
    }

    private function admin(string $role = 'superadmin'): static
    {
        return $this->masuk(self::ADMIN, $role, 'Admin Uji');
    }

    private function wo(string $status = 'dikerjakan', string $cakupan = 'pelanggan', bool $teknisi = true): WorkOrder
    {
        $wo = WorkOrder::create([
            'nomor' => 'WO-U' . random_int(100000, 999999),
            'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => $cakupan, 'deskripsi' => 'uji close', 'status' => $status,
            'selesai_at' => $status === 'selesai' ? now()->subHour() : null,
            'catatan_teknisi' => $status === 'selesai' ? 'ODP diperbaiki' : null,
        ]);
        if ($cakupan === 'pelanggan') {
            WorkOrderPelanggan::create(['work_order_id' => $wo->id, 'billing_customer_id' => 55, 'snapshot' => ['kode' => 'PLG001', 'nama' => 'Budi Uji'], 'manual' => false]);
        }
        if ($teknisi) {
            WorkOrderTeknisi::create(['work_order_id' => $wo->id, 'user_id' => self::TEKNISI, 'utama' => true, 'ditugaskan_oleh' => self::TEKNISI]);
        }

        return $wo;
    }

    private function tiket(array $isi = []): Tiket
    {
        return Tiket::create($isi + [
            'nomor' => 'TKT-U' . random_int(100000, 999999), 'kanal' => 'telepon', 'kategori' => 'mati', 'keluhan' => 'internet mati',
            'status' => 'terbuka', 'billing_customer_id' => 77, 'pelanggan' => ['kode' => 'PLG077', 'nama' => 'Siti Terlewat'], 'pelanggan_manual' => false,
        ]);
    }

    private function saklar(string $nilai): void
    {
        Pengaturan::updateOrCreate(['kunci' => WajibPelangganBilling::SAKLAR], ['nilai' => $nilai]);
        $this->resetPengaturan();
    }

    private function resetPengaturan(): void
    {
        $r = new \ReflectionProperty(PengaturanTagihan::class, 'cache');
        $r->setAccessible(true);
        $r->setValue(null, null);
    }

    // ---------- 1. Close dari daftar ----------

    public function test_daftar_wo_menampilkan_close_hanya_untuk_wo_berjalan(): void
    {
        $jalan = $this->wo('dikerjakan');
        $baru = $this->wo('baru', 'pelanggan', false);
        $selesai = $this->wo('selesai');

        $html = $this->admin()->get('/work-order?status=semua')->assertOk()->getContent();
        $this->assertStringContainsString(route('work-order.selesaikan', $jalan->id), $html);
        $this->assertStringNotContainsString(route('work-order.selesaikan', $baru->id), $html);
        $this->assertStringNotContainsString(route('work-order.selesaikan', $selesai->id), $html);
        $this->assertStringContainsString('id="modalSelesaiWo"', $html);
    }

    public function test_close_wo_dari_daftar_sama_dengan_selesai_teknisi(): void
    {
        $wo = $this->wo('tertunda');
        $tiket = $this->tiket(['status' => 'diproses', 'work_order_id' => $wo->id]);

        $this->admin()->from('/work-order')->post(route('work-order.selesaikan', $wo->id), ['catatan' => 'sudah normal, teknisi lupa tekan selesai'])
            ->assertRedirect('/work-order')->assertSessionHas('success');

        $wo->refresh();
        $this->assertSame('selesai', $wo->status);
        $this->assertNotNull($wo->selesai_at);
        $this->assertSame('sudah normal, teknisi lupa tekan selesai', $wo->catatan_teknisi);
        $this->assertSame('selesai', $tiket->fresh()->status, 'tiket tertaut ikut selesai');
        $log = WorkOrderLog::where('work_order_id', $wo->id)->where('aksi', 'selesai')->latest('id')->first();
        $this->assertSame(['selesai', 'tertunda', 'selesai'], [$log->aksi, $log->dari_status, $log->ke_status]);
        $this->assertStringContainsString('Diselesaikan admin', $log->catatan);
        $this->assertTrue(AuditLog::where('aksi', 'work_order.selesai_admin')->exists());
        $this->assertNotNull($wo->laporan_kerja_id, 'draf laporan otomatis tetap dibuat seperti Selesai oleh teknisi');
    }

    public function test_close_wo_ditolak_tanpa_catatan_status_salah_atau_tanpa_izin(): void
    {
        $wo = $this->wo('dikerjakan');
        $this->admin()->post(route('work-order.selesaikan', $wo->id), ['catatan' => ''])->assertSessionHasErrors('catatan');

        $baru = $this->wo('baru', 'pelanggan', false);
        $this->admin()->post(route('work-order.selesaikan', $baru->id), ['catatan' => 'beres'])->assertSessionHas('error');
        $this->assertSame('baru', $baru->fresh()->status);

        $batal = $this->wo('dibatalkan');
        $this->admin()->post(route('work-order.selesaikan', $batal->id), ['catatan' => 'beres'])->assertSessionHas('error');
        $this->assertSame('dibatalkan', $batal->fresh()->status);

        // operator punya izin tiket tetapi tidak punya izin work_order
        $this->admin('operator')->post(route('work-order.selesaikan', $wo->id), ['catatan' => 'beres'])->assertForbidden();
        $this->assertSame('dikerjakan', $wo->fresh()->status);
    }

    public function test_close_tiket_dari_daftar_memakai_alur_tutup_yang_sama(): void
    {
        $t = $this->tiket();
        $selesai = $this->tiket(['status' => 'selesai']);

        $html = $this->admin()->get('/tiket?status=semua')->assertOk()->getContent();
        $this->assertStringContainsString(route('tiket.tutup', $t->id), $html);
        $this->assertStringNotContainsString(route('tiket.tutup', $selesai->id), $html);

        $this->admin()->from('/tiket')->post(route('tiket.tutup', $t->id), ['catatan_tutup' => 'beres lewat telepon'])
            ->assertRedirect('/tiket')->assertSessionHas('success');
        $t->refresh();
        $this->assertSame(['ditutup', 'beres lewat telepon'], [$t->status, $t->catatan_tutup]);
        $this->assertTrue(AuditLog::where('aksi', 'tiket.tutup')->exists());

        // role tanpa izin tiket
        $lain = $this->tiket();
        $this->admin('admin')->post(route('tiket.tutup', $lain->id), ['catatan_tutup' => 'x'])->assertForbidden();
        $this->assertSame('terbuka', $lain->fresh()->status);
    }

    // ---------- 2. Tutup tiket terlewat lewat WO selesai ----------

    public function test_tutup_tiket_terlewat_lewat_wo_selesai(): void
    {
        $wo = $this->wo('selesai');
        $t1 = $this->tiket();
        $t2 = $this->tiket(['billing_customer_id' => 55, 'pelanggan' => ['kode' => 'PLG001', 'nama' => 'Budi Uji']]); // sudah ada di WO
        $diproses = $this->tiket(['status' => 'diproses']);

        $this->admin('operator')->from('/tiket')->post(route('tiket.tutup-lewat-wo'), [
            'tiket_ids' => [$t1->id, $t2->id, $diproses->id], 'work_order_id' => $wo->id,
        ])->assertRedirect('/tiket')->assertSessionHas('success');

        foreach ([$t1, $t2] as $t) {
            $t->refresh();
            $this->assertSame(['selesai', $wo->id], [$t->status, (int) $t->work_order_id]);
            $this->assertSame('Selesai lewat ' . $wo->nomor . ': ODP diperbaiki', $t->catatan_tutup);
            $this->assertNotNull($t->ditutup_at);
        }
        $this->assertSame('diproses', $diproses->fresh()->status, 'hanya tiket terbuka');
        // pelanggan terlewat masuk daftar WO (garansi tercatat), pelanggan yang sudah ada tidak dobel
        $this->assertEqualsCanonicalizing([55, 77], WorkOrderPelanggan::where('work_order_id', $wo->id)->pluck('billing_customer_id')->map(fn ($v) => (int) $v)->all());
        $this->assertTrue(WorkOrderLog::where('work_order_id', $wo->id)->where('aksi', 'tutup_tiket')->exists());
        $this->assertSame(2, AuditLog::where('aksi', 'tiket.tutup_lewat_wo')->count());
    }

    public function test_tutup_lewat_wo_ditolak_bila_wo_belum_selesai(): void
    {
        $wo = $this->wo('dikerjakan');
        $t = $this->tiket();
        $this->admin()->post(route('tiket.tutup-lewat-wo'), ['tiket_ids' => [$t->id], 'work_order_id' => $wo->id, 'catatan' => 'x'])->assertSessionHas('error');
        $this->assertSame('terbuka', $t->fresh()->status);

        $this->admin('admin')->post(route('tiket.tutup-lewat-wo'), ['tiket_ids' => [$t->id], 'work_order_id' => $wo->id])->assertForbidden();
    }

    // ---------- 3. Wajib pelanggan Billing ----------

    private function tiketManual(): array
    {
        return ['sumber' => 'manual', 'nama' => 'Tanpa Billing', 'alamat' => 'Jl. Manual', 'kanal' => 'telepon', 'kategori' => 'mati', 'keluhan' => 'uji manual'];
    }

    private function woManual(): array
    {
        return ['jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'), 'prioritas' => 'normal', 'cakupan' => 'pelanggan',
            'deskripsi' => 'uji manual', 'manual' => [['nama' => 'Tanpa Billing', 'alamat' => 'Jl. Manual']]];
    }

    public function test_saklar_bawaan_aktif_menolak_pelanggan_manual(): void
    {
        $this->resetPengaturan();
        $this->assertTrue(WajibPelangganBilling::berlaku());

        $this->admin()->post('/tiket', $this->tiketManual())->assertSessionHas('error');
        $this->admin()->post('/work-order', $this->woManual())->assertSessionHas('error');
        $this->assertSame(0, Tiket::count());
        $this->assertSame(0, WorkOrder::count());

        $this->assertStringNotContainsString('id="sumberManual"', $this->admin()->get('/tiket/create')->assertOk()->getContent());
        $this->assertStringNotContainsString('id="tambahManual"', $this->admin()->get('/work-order/create')->assertOk()->getContent());

        // pelanggan Billing tetap bisa
        $this->admin()->post('/tiket', ['sumber' => 'billing', 'pelanggan_kode' => 'PLG001', 'kanal' => 'telepon', 'kategori' => 'mati', 'keluhan' => 'mati'])
            ->assertSessionHas('success');
        $this->assertSame(1, Tiket::count());
    }

    public function test_saklar_dimatikan_isi_manual_seperti_dulu(): void
    {
        $this->saklar('0');
        $this->assertStringContainsString('id="sumberManual"', $this->admin()->get('/tiket/create')->getContent());
        $this->assertStringContainsString('id="tambahManual"', $this->admin()->get('/work-order/create')->getContent());

        $this->admin()->post('/tiket', $this->tiketManual())->assertSessionHas('success');
        $this->assertTrue((bool) Tiket::first()->pelanggan_manual);
        $this->admin()->post('/work-order', $this->woManual())->assertRedirect();
        $this->assertTrue((bool) WorkOrderPelanggan::first()->manual);
    }

    public function test_data_lama_pelanggan_manual_tetap_tampil_dan_bisa_diproses(): void
    {
        $this->resetPengaturan();
        $lama = $this->tiket(['billing_customer_id' => null, 'pelanggan' => ['kode' => null, 'nama' => 'Pelanggan Lama Manual'], 'pelanggan_manual' => true]);
        $woLama = $this->wo('dikerjakan', 'tanpa');
        WorkOrderPelanggan::create(['work_order_id' => $woLama->id, 'billing_customer_id' => null, 'snapshot' => ['nama' => 'WO Lama Manual'], 'manual' => true]);

        $this->admin()->get('/tiket')->assertOk()->assertSee('Pelanggan Lama Manual')->assertSee(route('tiket.tutup', $lama->id), false);
        $this->admin()->get(route('tiket.show', $lama->id))->assertOk()->assertSee('Pelanggan Lama Manual');
        $this->admin()->get(route('work-order.show', $woLama->id))->assertOk();

        // tiket lama manual tetap bisa dibuatkan WO dan diselesaikan
        $this->admin()->post('/work-order', ['jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'), 'prioritas' => 'normal',
            'cakupan' => 'pelanggan', 'deskripsi' => 'dari tiket lama', 'tiket_ids' => [$lama->id]])->assertRedirect();
        $this->assertSame('diproses', $lama->fresh()->status);
        $this->admin()->post(route('work-order.selesaikan', $woLama->id), ['catatan' => 'beres'])->assertSessionHas('success');
    }
}

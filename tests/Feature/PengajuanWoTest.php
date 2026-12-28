<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisPekerjaan;
use App\Models\LaporanKerja;
use App\Models\MitraLuar;
use App\Models\Reimburse;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderCatatan;
use App\Models\WorkOrderPelanggan;
use App\Models\WorkOrderTeknisi;
use App\Services\AlurWorkOrder;
use App\Services\Audit;
use App\Services\DisiplinWorkOrder;
use App\Services\Kpi\HitungKpi;
use App\Services\Kpi\PengaturanKpi;
use App\Services\PengajuanWo;
use App\Services\PengaturanTagihan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** WO yang diajukan teknisi sendiri: laporan wajib dari WO, disetujui bersama laporan, KPI tanpa celah. */
class PengajuanWoTest extends TestCase
{
    use RefreshDatabase;

    private const TEK = 501;
    private const REKAN = 502;
    private const MAGANG = 503;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.billing.url' => 'http://billing.uji', 'services.billing.key' => 'k']);
        $this->palsukanApi([
            '/customers/PLG001' => fn () => Http::response(['data' => $this->pelangganBilling()]),
            '/customers/PLG404' => fn () => Http::response([], 404),
            '/customers?' => fn () => Http::response(['data' => [$this->pelangganBilling()], 'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1]]),
            '/api/get-customer' => fn () => Http::response([['id' => 77, 'nama' => 'Mitra Jaya', 'status' => 'aktif'], ['id' => 78, 'nama' => 'Mitra Lama', 'status' => 'arsip']]),
        ]);
        foreach ([self::TEK => 'staff', self::REKAN => 'staff', self::MAGANG => 'magang'] as $id => $role) {
            User::forceCreate(['id' => $id, 'name' => "U{$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role]);
            $this->penggunaGudang[$id] = ['name' => "U{$id}", 'role' => $role];
        }
        $item = DB::table('item_gaji')->insertGetId(['nama' => 'Gaji pokok', 'jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1]);
        DB::table('gaji_detail_default')->insert(['teknisi_id' => self::TEK, 'item_gaji_id' => $item, 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => 1]);
        PengaturanTagihan::resetCache();
        PengaturanTagihan::simpan([PengajuanWo::SAKLAR => '1']);
        Carbon::setTestNow('2026-12-03 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        PengaturanTagihan::resetCache();
        parent::tearDown();
    }

    private function pelangganBilling(): array
    {
        return ['id' => 55, 'customer_code' => 'PLG001', 'name' => 'Budi Uji', 'phone' => '0812999', 'address' => 'Jl. Melati 3', 'village' => 'Sukamaju', 'status' => 'active'];
    }

    private function jenis(string $kode): int
    {
        return (int) JenisPekerjaan::where('kode', $kode)->value('id');
    }

    private function tek(int $id = self::TEK, string $role = 'staff')
    {
        return $this->masuk($id, $role, "U{$id}");
    }

    private function admin()
    {
        return $this->masuk(1, 'admin', 'Admin Uji');
    }

    /** Peran admin bawaan tidak memegang izin work_order. */
    private function pengelola()
    {
        return $this->masuk(2, 'superadmin', 'Pengelola Uji');
    }

    private function isian(array $ubah = []): array
    {
        return $ubah + ['jenis_pekerjaan_id' => $this->jenis('perbaikan'), 'sasaran' => 'billing', 'pelanggan_kode' => 'PLG001',
            'deskripsi' => 'ditelepon pelanggan, internet mati', 'mulai' => now()->format('Y-m-d\TH:i')];
    }

    private function ajukan(array $ubah = [], int $id = self::TEK): WorkOrder
    {
        $this->tek($id, $id === self::MAGANG ? 'magang' : 'staff')->post('/tugas-ajukan', $this->isian($ubah))->assertSessionMissing('error')->assertSessionHasNoErrors();

        return WorkOrder::latest('id')->firstOrFail();
    }

    /** Selesaikan WO, kirim drafnya. */
    private function laporkan(WorkOrder $wo, array $ubah = [], int $menit = 60): LaporanKerja
    {
        Carbon::setTestNow(now()->addMinutes($menit));
        $this->tek()->post("/tugas/{$wo->id}/aksi", ['aksi' => 'selesai', 'catatan' => 'konektor diganti'])->assertSessionMissing('error');
        $l = LaporanKerja::findOrFail($wo->fresh()->laporan_kerja_id);
        $this->tek()->put("/laporan/{$l->id}", $this->formLaporan($l, $ubah))->assertSessionHasNoErrors();

        return $l->fresh();
    }

    private function formLaporan(LaporanKerja $l, array $ubah = []): array
    {
        return $ubah + ['jenis_kegiatan' => $l->jenis_kegiatan, 'keterangan_kegiatan' => $l->keterangan_kegiatan, 'alamat_kegiatan' => $l->alamat_kegiatan ?: 'Jl. Uji',
            'tanggal_kegiatan' => Carbon::parse($l->tanggal_kegiatan)->toDateString(), 'jam_mulai' => substr($l->jam_mulai, 0, 5), 'jam_selesai' => substr($l->jam_selesai, 0, 5),
            'customer_id' => $l->customer_id, 'jenis_pekerjaan_mitra' => $l->jenis_pekerjaan_mitra, 'status' => 'pending'];
    }

    private function kpi(string $dari = '2026-12-01', string $sampai = '2026-12-31'): array
    {
        $m = new \ReflectionMethod(HitungKpi::class, 'kumpulkan');
        $m->setAccessible(true);
        $p = PengaturanKpi::semua();

        return $m->invoke(null, Carbon::parse($dari)->startOfDay(), Carbon::parse($sampai)->endOfDay(), $p, fn () => $p);
    }

    // ---------------------------------------------------------------- saklar

    public function test_bawaan_mati_laporan_bebas_seperti_dulu(): void
    {
        $this->assertSame('0', PengaturanTagihan::DEFAULTS[PengajuanWo::SAKLAR]);
        PengaturanTagihan::simpan([PengajuanWo::SAKLAR => '0']);
        $this->tek()->get('/laporan/create')->assertOk();
        $this->tek()->get('/laporan')->assertOk()->assertSee('Buat Laporan')->assertDontSee('Ajukan WO');
        $this->tek()->get('/tugas')->assertOk()->assertDontSee('Ajukan WO');
        $this->tek()->get('/tugas-ajukan')->assertRedirect('/tugas');
        $this->tek()->post('/tugas-ajukan', $this->isian())->assertRedirect('/tugas');
        $this->tek()->get('/tugas-ajukan/pelanggan?q=budi')->assertNotFound();
        $this->assertSame(0, WorkOrder::count());
        $this->tek()->post('/laporan', ['jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'bebas', 'alamat_kegiatan' => 'Jl', 'tanggal_kegiatan' => '2026-12-03', 'jam_mulai' => '08:00', 'jam_selesai' => '09:00', 'status' => 'pending']);
        $this->assertSame(1, LaporanKerja::count());
    }

    public function test_saklar_nyala_semua_pintu_laporan_tanpa_wo_tertutup(): void
    {
        foreach ([[self::TEK, 'staff'], [self::MAGANG, 'magang']] as [$id, $role]) {
            $this->tek($id, $role)->get('/laporan/create')->assertRedirect('/tugas-ajukan');
            $this->tek($id, $role)->post('/laporan', ['jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'tanpa wo', 'alamat_kegiatan' => 'Jl', 'tanggal_kegiatan' => '2026-12-03',
                'jam_mulai' => '08:00', 'jam_selesai' => '09:00', 'status' => 'pending'])->assertRedirect('/tugas-ajukan')->assertSessionHasInput('deskripsi', 'tanpa wo');
            $this->tek($id, $role)->get('/laporan')->assertOk()->assertSee('Ajukan WO')->assertDontSee('/laporan/create');
            $this->tek($id, $role)->get('/teknisi')->assertOk()->assertSee('Ajukan WO')->assertDontSee('/laporan/create');
            $this->tek($id, $role)->get('/laporan-gabung')->assertOk()->assertSee('Ajukan WO')->assertDontSee('/laporan/create');
            $this->tek($id, $role)->get('/tugas-ajukan')->assertOk()->assertSee('Mitra Jaya')->assertDontSee('Mitra Lama');
        }
        // WO orang lain / belum selesai bukan jalan pintas
        $wo = $this->ajukan([], self::REKAN);
        $this->tek()->post('/laporan', ['work_order_id' => $wo->id, 'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'x', 'alamat_kegiatan' => 'Jl', 'tanggal_kegiatan' => '2026-12-03', 'jam_mulai' => '08:00', 'jam_selesai' => '09:00', 'status' => 'pending'])
            ->assertRedirect('/laporan')->assertSessionHas('error');
        $this->assertSame(0, LaporanKerja::count());
    }

    public function test_laporan_dan_draf_lama_tetap_bisa_diselesaikan(): void
    {
        $l = LaporanKerja::create(['user_id' => self::TEK, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '09:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'draf lama', 'alamat_kegiatan' => 'Jl', 'status' => 'draft']);
        $this->tek()->get("/laporan/{$l->id}/edit")->assertOk();
        $this->tek()->put("/laporan/{$l->id}", $this->formLaporan($l))->assertSessionHas('success');
        $this->assertSame('pending', $l->fresh()->status);
        // sudah dikirim: tidak bisa ditimpa lewat form lama yang masih terbuka
        $this->tek()->put("/laporan/{$l->id}", $this->formLaporan($l, ['keterangan_kegiatan' => 'ditimpa']))->assertSessionHas('error');
        $this->assertSame('draf lama', $l->fresh()->keterangan_kegiatan);
        $this->admin()->put("/laporan-admin/{$l->id}", ['status' => 'selesai'])->assertSessionHas('success');
        $this->assertSame('selesai', $l->fresh()->status);
    }

    // ---------------------------------------------------------------- mengajukan

    public function test_ajukan_langsung_dikerjakan_lalu_disetujui_sekali_klik(): void
    {
        $wo = $this->ajukan(['rekan' => [self::REKAN], 'mulai' => '2026-12-03T09:30']);
        $this->assertSame(['dikerjakan', 'menunggu', self::TEK], [$wo->status, $wo->pengajuan, (int) $wo->dibuat_oleh]);
        $this->assertSame([self::TEK, self::REKAN], $wo->penugasan->pluck('user_id')->all());
        $this->assertSame(55, (int) $wo->pelanggan->first()->billing_customer_id);
        $this->assertFalse((bool) $wo->pelanggan->first()->manual);
        $this->tek()->get("/tugas/{$wo->id}")->assertOk()->assertSee('menunggu persetujuan admin');
        $this->pengelola()->get("/work-order/{$wo->id}")->assertOk()->assertSee('Diajukan teknisi')->assertSee('Setujui WO');
        $this->pengelola()->get('/work-order?status=ajuan')->assertOk()->assertSee($wo->nomor);

        $l = $this->laporkan($wo);
        $this->assertSame(['pending', '09:30', '11:00', 'perbaikan'], [$l->status, substr($l->jam_mulai, 0, 5), substr($l->jam_selesai, 0, 5), $l->jenis_kegiatan]);
        $this->assertSame(0, \App\Models\LaporanKehadiran::where('laporan_id', $l->id)->count(), 'rekan ikut sejak awal: jam sama dengan laporan');
        $this->admin()->get('/laporan-admin/create')->assertOk()->assertSee('Setujui laporan')->assertSee('Diajukan teknisi')->assertSee('Tolak WO')->assertSee('diisi sendiri');

        $this->admin()->put("/laporan-admin/{$l->id}", ['status' => 'selesai', 'jenis_wo' => $wo->jenis_pekerjaan_id])->assertSessionHas('success');
        $wo->refresh();
        $this->assertSame(['selesai', 'disetujui', 1], [$wo->status, $wo->pengajuan, (int) $wo->pengajuan_diputus_oleh]);
        $this->assertSame('selesai', $l->fresh()->status);
        $this->assertSame(1, AuditLog::where('aksi', 'work_order.ajuan_setuju')->count());
    }

    public function test_magang_boleh_mengajukan_dan_klik_ganda_tidak_dobel(): void
    {
        $data = $this->isian(['jenis_pekerjaan_id' => $this->jenis('pemeliharaan'), 'sasaran' => 'tanpa', 'alamat' => 'POP Utara']);
        $this->tek(self::MAGANG, 'magang')->post('/tugas-ajukan', $data)->assertSessionHas('success');
        $this->tek(self::MAGANG, 'magang')->post('/tugas-ajukan', $data)->assertRedirect('/tugas/' . WorkOrder::sole()->id);
        $this->assertSame(1, WorkOrder::count());
        $this->assertStringContainsString('tanpa pelanggan', implode(' ', PengajuanWo::tanda(WorkOrder::sole())));
    }

    public function test_pelanggan_tidak_bisa_diketik_dan_diverifikasi_server(): void
    {
        $kirim = fn ($ubah) => $this->tek()->post('/tugas-ajukan', $this->isian($ubah));
        $kirim(['pelanggan_kode' => null, 'pelanggan_nama' => 'Budi Ujii'])->assertSessionHasErrors('pelanggan_kode');
        $kirim(['pelanggan_kode' => 'PLG404'])->assertSessionHas('error');
        $kirim(['sasaran' => 'mitra', 'mitra' => 'Mitra Karangan', 'alamat' => 'Jl'])->assertSessionHasErrors('mitra');
        $kirim(['sasaran' => 'mitra', 'mitra' => 'c999', 'alamat' => 'Jl'])->assertSessionHas('error');
        $kirim(['sasaran' => 'mitra', 'mitra' => 'c78', 'alamat' => 'Jl'])->assertSessionHas('error'); // arsip
        $kirim(['sasaran' => 'tanpa', 'alamat' => 'Jl'])->assertSessionHas('error'); // perbaikan wajib pelanggan
        $kirim(['mulai' => '2026-12-02T09:00'])->assertSessionHas('error'); // > 24 jam lalu
        $kirim(['jenis_pekerjaan_id' => 99999])->assertSessionHasErrors('jenis_pekerjaan_id');
        $this->assertSame(0, WorkOrder::count());
        // Billing mati: tidak ada jalan pintas
        Cache::flush();
        $this->palsukanApi(['/customers/PLG001' => fn () => Http::response([], 500)]);
        $kirim([])->assertSessionHas('error');
        $this->assertSame(0, WorkOrder::count());
    }

    public function test_pencarian_pelanggan_minimal_tiga_huruf_tanpa_telepon(): void
    {
        $this->tek()->get('/tugas-ajukan/pelanggan?q=bu')->assertOk()->assertJsonCount(0, 'data');
        $r = $this->tek()->get('/tugas-ajukan/pelanggan?q=budi')->assertOk()->assertJsonPath('data.0.kode', 'PLG001');
        $this->assertStringNotContainsString('0812999', $r->getContent());
    }

    public function test_lokasi_mengikuti_alamat_pelanggan_dan_mitra_tanpa_diketik(): void
    {
        $this->tek()->getJson('/tugas-ajukan/cek?kode=PLG001')->assertOk()->assertJson(['alamat' => 'Jl. Melati 3, Sukamaju', 'desa' => 'Sukamaju']);
        $wo = $this->ajukan();
        $this->assertNull($wo->alamat);
        $this->assertSame('Jl. Melati 3, Sukamaju', $wo->alamatTampil());
        $this->assertSame('Jl. Melati 3, Sukamaju', $wo->alamatBawaan());

        // mitra tanpa akun: alamat tersimpan dipakai, alamat ketikan menang; tanpa alamat tetap wajib diisi
        $ada = MitraLuar::create(['nama' => 'Toko Berkah', 'alamat' => 'Jl. Pasar 9']);
        $kosong = MitraLuar::create(['nama' => 'Toko Baru']);
        $m = ['sasaran' => 'mitra', 'pelanggan_kode' => null];
        $this->tek()->get('/tugas-ajukan')->assertOk()->assertSee('data-alamat="Jl. Pasar 9"', false);
        $this->assertSame('Jl. Pasar 9', $this->ajukan($m + ['mitra' => 'l' . $ada->id, 'deskripsi' => 'pasang kabel di toko'], self::REKAN)->alamatTampil());
        $this->assertSame('Gudang 2', $this->ajukan($m + ['mitra' => 'l' . $ada->id, 'alamat' => 'Gudang 2', 'deskripsi' => 'pasang kabel di gudang'], self::MAGANG)->alamatTampil());
        $n = WorkOrder::count();
        $this->tek()->post('/tugas-ajukan', $this->isian($m + ['mitra' => 'l' . $kosong->id]))->assertSessionHasErrors('alamat');
        $this->tek()->post('/tugas-ajukan', $this->isian($m + ['mitra' => 'c77']))->assertSessionHasErrors('alamat');
        $this->tek()->post('/tugas-ajukan', $this->isian(['sasaran' => 'tanpa', 'pelanggan_kode' => null]))->assertSessionHasErrors('alamat');
        $this->assertSame($n, WorkOrder::count());
    }

    public function test_cek_lokasi_pelanggan_tanpa_alamat_atau_billing_mati(): void
    {
        $this->palsukanApi([
            '/customers/PLG002' => fn () => Http::response(['data' => ['id' => 56, 'customer_code' => 'PLG002', 'name' => 'Ani', 'address' => null, 'village' => 'Sukamaju']]),
            '/customers/PLG003' => fn () => Http::response([], 500),
        ]);
        $this->tek()->getJson('/tugas-ajukan/cek?kode=PLG002')->assertOk()->assertJson(['alamat' => '', 'desa' => 'Sukamaju']);
        $this->tek()->getJson('/tugas-ajukan/cek?kode=PLG003')->assertOk()->assertJson(['alamat' => null]);
    }

    public function test_lokasi_wo_admin_otomatis_dan_bisa_diubah(): void
    {
        $this->pengelola()->get('/pelanggan-billing-cari?q=budi')->assertOk()->assertJsonPath('data.0.alamat', 'Jl. Melati 3');
        $this->pengelola()->get('/work-order/create')->assertOk()->assertSee('data-lokasi-ubah', false);
        $kirim = ['jenis_pekerjaan_id' => $this->jenis('perbaikan'), 'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'internet mati', 'pelanggan_kode' => ['PLG001'], 'pelanggan_alamat' => ['diabaikan server']];
        $this->pengelola()->post('/work-order', $kirim)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $wo = WorkOrder::latest('id')->firstOrFail();
        $this->assertSame('Jl. Melati 3, Sukamaju', $wo->alamatTampil());
        $this->pengelola()->get("/work-order/{$wo->id}")->assertOk()->assertSee('Sesuai alamat pelanggan');

        $ubah = ['prioritas' => 'normal', 'deskripsi' => 'internet mati'];
        $this->pengelola()->put("/work-order/{$wo->id}", $ubah + ['alamat' => 'Tiang ODP 7'])->assertSessionMissing('error');
        $this->assertSame('Tiang ODP 7', $wo->fresh()->alamatTampil());
        $this->assertSame('Jl. Melati 3, Sukamaju', $wo->fresh()->alamatBawaan());
        $this->pengelola()->put("/work-order/{$wo->id}", $ubah)->assertSessionMissing('error'); // kembali mengikuti pelanggan
        $this->assertSame('Jl. Melati 3, Sukamaju', $wo->fresh()->alamatTampil());
    }

    public function test_pelanggan_dengan_wo_berjalan_diarahkan_ke_wo_itu(): void
    {
        $lama = WorkOrder::create(['nomor' => 'WO-LAMA', 'jenis_pekerjaan_id' => $this->jenis('perbaikan'), 'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'x', 'status' => 'baru']);
        WorkOrderPelanggan::create(['work_order_id' => $lama->id, 'billing_customer_id' => 55, 'snapshot' => ['kode' => 'PLG001', 'nama' => 'Budi Uji'], 'manual' => false]);
        $this->tek()->get('/tugas-ajukan/cek?id=55&kode=PLG001')->assertOk()->assertJsonPath('wo.0.nomor', 'WO-LAMA');
        $this->tek()->post('/tugas-ajukan', $this->isian())->assertRedirect("/tugas/{$lama->id}")->assertSessionHas('error');
        $this->assertSame(1, WorkOrder::count());
    }

    // ---------------------------------------------------------------- mitra

    public function test_wo_mitra_laporannya_terkunci_ke_mitra_yang_sama(): void
    {
        $wo = $this->ajukan(['sasaran' => 'mitra', 'mitra' => 'c77', 'alamat' => 'Jl. Mitra 1']);
        $l = $this->laporkan($wo, ['jenis_kegiatan' => 'perbaikan', 'customer_id' => 99]);
        $this->assertSame(['mitra', 77, 'perbaikan'], [$l->jenis_kegiatan, (int) $l->customer_id, $l->jenis_pekerjaan_mitra]);
        $this->admin()->get('/laporan-admin/create?kelompok=mitra')->assertOk()->assertSee('Setujui laporan')->assertSee('Mitra Jaya');
    }

    public function test_wo_mitra_tanpa_akun_dan_wo_bukan_mitra(): void
    {
        $m = MitraLuar::create(['nama' => 'Pak Harun', 'telepon' => '0811']);
        $l = $this->laporkan($this->ajukan(['sasaran' => 'mitra', 'mitra' => 'l' . $m->id, 'alamat' => 'Jl. H']));
        $this->assertSame([$m->id, null], [(int) $l->mitra_luar_id, $l->customer_id]);
        $this->assertSame(1, MitraLuar::count());

        $wo = $this->ajukan();
        Carbon::setTestNow(now()->addHour());
        $this->tek()->post("/tugas/{$wo->id}/aksi", ['aksi' => 'selesai', 'catatan' => 'beres']);
        $l2 = LaporanKerja::findOrFail($wo->fresh()->laporan_kerja_id);
        $this->tek()->put("/laporan/{$l2->id}", $this->formLaporan($l2, ['jenis_kegiatan' => 'mitra', 'customer_id' => 77, 'jenis_pekerjaan_mitra' => 'perbaikan']))->assertSessionHasErrors('jenis_kegiatan');
        $this->assertSame('draft', $l2->fresh()->status);
    }

    // ---------------------------------------------------------------- penolakan

    public function test_tolak_menutup_laporan_permanen_dan_tidak_masuk_kpi(): void
    {
        $wo = $this->ajukan();
        $l = $this->laporkan($wo);
        $r = Reimburse::create(['laporan_id' => $l->id, 'user_id' => (string) self::TEK, 'jenis' => 'bbm', 'nominal' => 20000, 'status' => 'diajukan']);
        $url = "/work-order/{$wo->id}/ajuan/tolak";
        $this->admin()->post($url, ['alasan_tolak' => ''])->assertSessionHasErrors('alasan_tolak');
        $this->admin()->post($url, ['alasan_tolak' => 'pelanggan tidak meminta'])->assertSessionHas('success');

        $wo->refresh();
        $this->assertSame(['dibatalkan', 'ditolak', 'pelanggan tidak meminta'], [$wo->status, $wo->pengajuan, $wo->pengajuan_catatan]);
        $this->assertSame('ditutup', $l->fresh()->status);
        $this->assertSame('ditolak', $r->fresh()->status);
        $this->assertSame([], $this->kpi());
        $this->assertSame(0, AuditLog::where('aksi', 'laporan.reject')->count(), 'bukan revisi');
        $this->assertSame([], array_values(array_filter($this->kirimanGudang, fn ($k) => $k[0] === 'POST')), 'stok tidak disentuh');

        // terkunci di semua pintu
        $this->tek()->get("/laporan/{$l->id}/edit")->assertSessionHas('error');
        $this->tek()->put("/laporan/{$l->id}", $this->formLaporan($l))->assertSessionHas('error');
        $this->tek()->delete("/laporan/{$l->id}")->assertSessionHas('error');
        $this->admin()->put("/laporan-admin/{$l->id}", ['status' => 'selesai'])->assertSessionHas('error');
        $this->assertSame('ditutup', $l->fresh()->status);
        $this->tek()->get('/laporan')->assertOk()->assertSee('pelanggan tidak meminta');
        $this->tek()->get("/tugas/{$wo->id}")->assertOk()->assertSee('ditolak admin');
        $this->tek()->get('/teknisi')->assertOk();
        $this->admin()->post($url, ['alasan_tolak' => 'dua kali tolak'])->assertSessionHas('error');
    }

    public function test_batalkan_wo_ajuan_sama_dengan_menolak(): void
    {
        $wo = $this->ajukan();
        $this->pengelola()->post("/work-order/{$wo->id}/batalkan", ['alasan' => 'tidak sah'])->assertSessionHas('success');
        $this->assertSame(['dibatalkan', 'ditolak'], [$wo->fresh()->status, $wo->fresh()->pengajuan]);
    }

    public function test_teknisi_dan_admin_tanpa_izin_tidak_bisa_memutuskan(): void
    {
        $wo = $this->ajukan();
        $this->tek()->post("/work-order/{$wo->id}/ajuan/setujui");
        \App\Models\Peran::create(['kode' => 'uji_dash', 'nama' => 'Uji', 'portal' => 'admin', 'izin' => ['dashboard']]);
        $this->masuk(9, 'uji_dash')->post("/work-order/{$wo->id}/ajuan/setujui")->assertForbidden();
        $this->masuk(9, 'uji_dash')->post("/work-order/{$wo->id}/ajuan/tolak", ['alasan_tolak' => 'coba-coba'])->assertForbidden();
        $this->assertSame('menunggu', $wo->fresh()->pengajuan);
    }

    public function test_hapus_draf_melepas_wo_agar_bisa_dibuat_lagi(): void
    {
        $wo = $this->ajukan();
        Carbon::setTestNow(now()->addHour());
        $this->tek()->post("/tugas/{$wo->id}/aksi", ['aksi' => 'selesai', 'catatan' => 'beres']);
        $l = LaporanKerja::sole();
        $this->tek()->delete("/laporan/{$l->id}")->assertSessionHas('success');
        $this->assertNull($wo->fresh()->laporan_kerja_id);
        $this->tek()->get("/laporan/create?wo={$wo->id}")->assertOk();
        $form = $this->formLaporan($l, ['work_order_id' => $wo->id]);
        $this->tek()->post('/laporan', $form)->assertSessionHas('success');
        $this->tek()->post('/laporan', $form)->assertSessionHas('error');
        $this->assertSame(1, LaporanKerja::count());
        $this->assertSame(LaporanKerja::sole()->id, (int) $wo->fresh()->laporan_kerja_id);
    }

    // ---------------------------------------------------------------- KPI

    public function test_kpi_dihitung_hanya_setelah_disetujui_dan_ditahan_lagi_bila_dibatalkan(): void
    {
        $wo = $this->ajukan();
        $l = $this->laporkan($wo);
        $this->admin()->put("/laporan-admin/{$l->id}", ['status' => 'reject', 'catatan_revisi' => 'foto kurang']);
        $this->assertSame([], $this->kpi(), 'menunggu: tidak dihitung, termasuk revisinya');
        $this->assertSame(1, PengajuanWo::menungguPeriode('2026-12'));

        $this->tek()->put("/laporan/{$l->id}", $this->formLaporan($l->fresh()));
        $this->admin()->put("/laporan-admin/{$l->id}", ['status' => 'selesai'])->assertSessionHas('success');
        $k = $this->kpi()[self::TEK];
        $this->assertSame([1, 0, 0, 1], [$k['wo_selesai'], $k['diambil'], $k['tepat'], $k['revisi']], 'WO & revisi dihitung, kecepatan ambil tidak');

        $this->admin()->put("/laporan-admin/{$l->id}", ['status' => 'cancel']);
        $this->assertSame('menunggu', $wo->fresh()->pengajuan);
        $this->assertSame([], $this->kpi());
    }

    public function test_wo_biasa_tidak_berubah_di_kpi(): void
    {
        $wo = WorkOrder::create(['nomor' => 'WO-A', 'jenis_pekerjaan_id' => $this->jenis('pemeliharaan'), 'prioritas' => 'normal', 'cakupan' => 'tanpa', 'deskripsi' => 'x', 'status' => 'baru']);
        session(['user_id' => self::TEK, 'user_name' => 'U']);
        AlurWorkOrder::ambil($wo, self::TEK);
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'selesai', 'ok');
        $k = $this->kpi()[self::TEK];
        $this->assertSame([1, 1], [$k['wo_selesai'], $k['diambil']]);
    }

    public function test_garansi_tercatat_dan_teknisi_lama_tidak_kena_sebelum_disetujui(): void
    {
        Carbon::setTestNow('2026-11-28 09:00:00');
        $lama = WorkOrder::create(['nomor' => 'WO-LAMA', 'jenis_pekerjaan_id' => $this->jenis('perbaikan'), 'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'x',
            'status' => 'selesai', 'selesai_at' => '2026-11-28 10:00:00', 'mulai_at' => '2026-11-28 09:00:00']);
        WorkOrderPelanggan::create(['work_order_id' => $lama->id, 'billing_customer_id' => 55, 'snapshot' => ['kode' => 'PLG001', 'nama' => 'Budi Uji'], 'manual' => false]);
        WorkOrderTeknisi::create(['work_order_id' => $lama->id, 'user_id' => self::REKAN, 'utama' => true]);
        Carbon::setTestNow('2026-12-03 10:00:00');

        // jenis yang tidak kena garansi: admin melihat tandanya, koreksi jenis memunculkan garansi
        JenisPekerjaan::where('kode', 'instalasi')->update(['garansi' => false]);
        $wo = $this->ajukan(['jenis_pekerjaan_id' => $this->jenis('instalasi')]);
        $this->assertNull($wo->garansi_dari_id);
        $this->assertStringContainsString('masa garansi WO-LAMA', implode(' ', PengajuanWo::tanda($wo)));
        $l = $this->laporkan($wo);
        $this->admin()->put("/laporan-admin/{$l->id}", ['status' => 'selesai', 'jenis_wo' => $this->jenis('perbaikan')])->assertSessionHas('success');
        $wo->refresh();
        $this->assertSame([$this->jenis('perbaikan'), $lama->id], [(int) $wo->jenis_pekerjaan_id, (int) $wo->garansi_dari_id]);
        $this->assertSame('perbaikan', $l->fresh()->jenis_kegiatan);
        $this->assertEquals(1, $this->kpi()[self::REKAN]['disiplin']['garansi']);

        // belum disetujui: teknisi lama belum dikurangi; ditolak: catatannya gugur
        WorkOrderCatatan::query()->delete();
        $wo->update(['status' => 'dibatalkan']);
        $baru = $this->ajukan();
        $this->assertSame($lama->id, (int) $baru->garansi_dari_id);
        $this->assertArrayNotHasKey(self::REKAN, $this->kpi());
        PengajuanWo::tolak($baru, 'tidak sah');
        $this->assertSame('dikecualikan', WorkOrderCatatan::where('jenis', 'garansi')->sole()->status);
    }

    public function test_jam_mulai_mundur_tidak_menutupi_status_sekaligus(): void
    {
        $wo = $this->ajukan(['mulai' => '2026-12-03T07:00']);
        $this->assertStringContainsString('diisi sendiri', implode(' ', PengajuanWo::tanda($wo)));
        Carbon::setTestNow(now()->addMinute());
        $this->tek()->post("/tugas/{$wo->id}/aksi", ['aksi' => 'selesai', 'catatan' => 'beres']);
        $this->assertSame(1, WorkOrderCatatan::where('work_order_id', $wo->id)->where('jenis', 'sekaligus')->count());
    }

    public function test_bonus_luar_jam_perlu_bekerja_dan_mengajukan_di_luar_jam(): void
    {
        \App\Models\ShiftKerja::query()->delete();
        \App\Models\ShiftKerja::create(['nama' => 'Pagi', 'jam_mulai' => '08:00:00', 'jam_selesai' => '17:00:00', 'aktif' => 1]);
        $flag = fn (WorkOrder $wo) => (bool) $wo->penugasan->first()->luar_jam_kerja;
        $this->assertFalse($flag($this->ajukan(['mulai' => '2026-12-02T20:00'])), 'jam mulai mundur ke malam, diajukan jam kerja');
        WorkOrder::query()->update(['status' => 'dibatalkan']);
        Carbon::setTestNow('2026-12-03 21:00:00');
        $this->assertTrue($flag($this->ajukan(['mulai' => '2026-12-03T20:30'])));
    }

    public function test_halaman_kpi_memperingatkan_ajuan_belum_diputuskan(): void
    {
        $this->laporkan($this->ajukan());
        $kp = \App\Models\KpiPeriode::create(['periode' => '2026-12', 'status' => 'draf', 'rupiah_per_poin' => 0]);
        $this->masuk(1, 'superadmin')->get("/kpi/{$kp->id}")->assertOk()->assertSee('1 WO ajuan teknisi di periode ini belum disetujui');
    }

    public function test_kartu_beranda_kerja_dan_kolom_belum_dimigrasi(): void
    {
        $this->ajukan();
        $this->admin();
        session(['user_id' => 1, 'user_role' => 'superadmin']);
        $this->assertSame(1, collect(\App\Services\AntreanKerja::kartu(['wo_ajuan']))->first()['jumlah']);

        $siap = new \ReflectionProperty(PengajuanWo::class, 'siap');
        $siap->setAccessible(true);
        $siap->setValue(null, false);
        try {
            $this->assertFalse(PengajuanWo::aktif(), 'saklar nyala tetapi belum migrate = aturan lama');
            $this->tek()->get('/laporan/create')->assertOk();
            $this->assertIsArray($this->kpi());
        } finally {
            $siap->setValue(null, null);
        }
    }
}

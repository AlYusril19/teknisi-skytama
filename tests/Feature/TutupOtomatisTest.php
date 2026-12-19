<?php

namespace Tests\Feature;

use App\Models\JenisPekerjaan;
use App\Models\Notifikasi;
use App\Models\Pengaturan;
use App\Models\Tiket;
use App\Models\WorkOrder;
use App\Models\WorkOrderCatatan;
use App\Models\WorkOrderLog;
use App\Models\WorkOrderTeknisi;
use App\Services\Kpi\HitungKpiOperator;
use App\Services\Kpi\PengaturanKpi;
use App\Services\PushWeb;
use App\Services\TutupOtomatis;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Tutup otomatis WO & tiket terbengkalai: dikerjakan 12 jam, tertunda 24 jam (teknisi dikurangi KPI), belum diambil 36 jam
 * dan tiket terbuka 36 jam (admin pembuat dikurangi KPI), dengan peringatan berkala sebelumnya.
 */
class TutupOtomatisTest extends TestCase
{
    use RefreshDatabase;

    private const SUPER = 801;
    private const ADMIN = 803;
    private const TEKNISI = 804;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        Bus::fake();
        Cache::flush();
        PushWeb::palsukan();
        TutupOtomatis::reset();
        $this->travelTo(Carbon::parse('2026-12-20 10:00:00'));
        foreach ([self::SUPER => 'superadmin', self::ADMIN => 'admin', self::TEKNISI => 'staff'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x',
                'role' => $role, 'status' => 'aktif', 'id_telegram' => 'tg' . $id]);
        }
        PengaturanKpi::simpan(['kpi_tutup_otomatis_aktif' => '1']);
        Pengaturan::updateOrCreate(['kunci' => TutupOtomatis::KUNCI_MULAI], ['nilai' => '2026-12-01 00:00:00']);
    }

    protected function tearDown(): void
    {
        PengaturanKpi::resetCache();
        TutupOtomatis::reset();
        parent::tearDown();
    }

    private function wo(string $status, array $isi = []): WorkOrder
    {
        $wo = WorkOrder::create($isi + [
            'nomor' => 'WO-T' . random_int(100000, 999999),
            'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'uji tutup otomatis', 'status' => $status,
            'dibuat_oleh' => self::ADMIN,
        ]);
        if ($status !== 'baru') {
            WorkOrderTeknisi::create(['work_order_id' => $wo->id, 'user_id' => self::TEKNISI, 'utama' => true]);
        }

        return $wo;
    }

    private function log(WorkOrder $wo, string $ke, Carbon $pada): void
    {
        WorkOrderLog::create(['work_order_id' => $wo->id, 'aksi' => 'mulai', 'dari_status' => 'ditugaskan', 'ke_status' => $ke, 'created_at' => $pada]);
    }

    private function tiket(array $isi = []): Tiket
    {
        return Tiket::create($isi + ['nomor' => 'TKT-T' . random_int(100000, 999999), 'kategori' => 'mati', 'keluhan' => 'internet mati',
            'status' => 'terbuka', 'dibuat_oleh' => self::ADMIN, 'desa' => 'Sukamaju']);
    }

    private function peringatan(int $uid): int
    {
        return Notifikasi::where('user_id', $uid)->where('judul', 'like', '%Akan ditutup otomatis%')->count();
    }

    public function test_saklar_mati_tidak_ada_yang_ditutup(): void
    {
        PengaturanKpi::simpan(['kpi_tutup_otomatis_aktif' => '0']);
        $wo = $this->wo('dikerjakan');
        $this->log($wo, 'dikerjakan', now()->subDays(3));
        $t = $this->tiket();
        $t->forceFill(['created_at' => now()->subDays(3)])->save();

        $this->assertSame(['ingat' => 0, 'tutup_wo' => 0, 'tutup_tiket' => 0], TutupOtomatis::jalankan('tok'));
        $this->assertSame('dikerjakan', $wo->fresh()->status);
        $this->assertSame('terbuka', $t->fresh()->status);
    }

    public function test_wo_dikerjakan_diperingatkan_berkala_lalu_ditutup_dan_kurangi_kpi_teknisi(): void
    {
        $wo = $this->wo('dikerjakan');
        $this->log($wo, 'dikerjakan', now()->subHours(7)); // batas 12 jam: sisa 5 jam
        $tk = $this->tiket(['status' => 'diproses', 'work_order_id' => $wo->id]);

        $h = TutupOtomatis::jalankan('tok');
        $this->assertSame([1, 0], [$h['ingat'], $h['tutup_wo']]);
        $this->assertSame(1, $this->peringatan(self::TEKNISI));
        $this->assertStringContainsString('MENGURANGI KPI', Notifikasi::where('user_id', self::TEKNISI)->value('isi'));
        $this->assertSame(0, TutupOtomatis::jalankan('tok')['ingat'], 'peringatan yang sama tidak diulang');

        $this->travel(3)->hours(); // sisa 2 jam: lewat ambang 3 jam
        $this->assertSame(1, TutupOtomatis::jalankan('tok')['ingat']);
        $this->travel(1)->hours(); // sisa 1 jam
        $this->assertSame(1, TutupOtomatis::jalankan('tok')['ingat']);
        $this->assertSame(3, $this->peringatan(self::TEKNISI));

        $this->travel(61)->minutes();
        $this->assertSame(1, TutupOtomatis::jalankan('tok')['tutup_wo']);
        $wo->refresh();
        $this->assertSame(['selesai', 'kerja'], [$wo->status, $wo->tutup_otomatis]);
        $this->assertStringContainsString('Ditutup otomatis', $wo->catatan_teknisi);
        $this->assertSame('selesai', $tk->fresh()->status);
        $c = WorkOrderCatatan::where('work_order_id', $wo->id)->first();
        $this->assertSame([self::TEKNISI, 'tutup_kerja', 'aktif'], [(int) $c->user_id, $c->jenis, $c->status]);
        $this->assertTrue(WorkOrderLog::where('work_order_id', $wo->id)->where('aksi', 'tutup_otomatis')->exists());
    }

    public function test_tertunda_24_jam_ditutup_kecuali_dijadwal_ulang(): void
    {
        $lama = $this->wo('tertunda');
        $this->log($lama, 'tertunda', now()->subHours(25));
        $dijadwal = $this->wo('tertunda', ['jadwal' => now()->addDays(2)]);
        $this->log($dijadwal, 'tertunda', now()->subHours(30));
        $dikerjakanBaru = $this->wo('dikerjakan');
        $this->log($dikerjakanBaru, 'tertunda', now()->subHours(30));
        $this->log($dikerjakanBaru, 'dikerjakan', now()->subHours(2)); // dilanjutkan: hitungan 12 jam mulai ulang

        $this->assertSame(1, TutupOtomatis::jalankan('tok')['tutup_wo']);
        $this->assertSame(['selesai', 'tunda'], [$lama->fresh()->status, $lama->fresh()->tutup_otomatis]);
        $this->assertSame('tertunda', $dijadwal->fresh()->status);
        $this->assertSame('dikerjakan', $dikerjakanBaru->fresh()->status);
        $this->assertTrue(WorkOrderCatatan::where('work_order_id', $lama->id)->where('jenis', 'tutup_tunda')->exists());
    }

    public function test_wo_belum_diambil_dan_tiket_terbuka_36_jam_kurangi_kpi_admin(): void
    {
        $wo = $this->wo('baru');
        $wo->forceFill(['created_at' => now()->subHours(37), 'antre_at' => now()->subHours(37)])->save();
        $ikut = $this->tiket(['status' => 'diproses', 'work_order_id' => $wo->id]);
        $dijeda = $this->wo('baru', ['pengingat_jeda_sampai' => now()->addHours(5)]);
        $dijeda->forceFill(['created_at' => now()->subHours(40), 'antre_at' => now()->subHours(40)])->save();
        $t = $this->tiket();
        $t->forceFill(['created_at' => now()->subHours(37)])->save();
        $dijadwal = $this->tiket(['batas_tutup_at' => now()->addHours(10), 'batas_tutup_alasan' => 'teknisi baru ada besok']);
        $dijadwal->forceFill(['created_at' => now()->subHours(40)])->save();

        $h = TutupOtomatis::jalankan('tok');
        $this->assertSame([1, 1], [$h['tutup_wo'], $h['tutup_tiket']]);
        $wo->refresh();
        $this->assertSame(['dibatalkan', 'baru'], [$wo->status, $wo->tutup_otomatis]);
        $this->assertSame('ditutup', $ikut->fresh()->status, 'tiket tertaut ikut ditutup, tidak dibuka kembali');
        $this->assertNull($ikut->fresh()->tutup_otomatis_at, 'tidak dihitung dua kali');
        $this->assertSame('baru', $dijeda->fresh()->status);
        $this->assertSame('ditutup', $t->fresh()->status);
        $this->assertNotNull($t->fresh()->tutup_otomatis_at);
        $this->assertSame('terbuka', $dijadwal->fresh()->status);
        $this->assertSame(0, WorkOrderCatatan::count(), 'tidak ada catatan teknisi');

        $op = HitungKpiOperator::kumpulkan(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31 23:59:59'), PengaturanKpi::semua());
        $this->assertSame(1, $op['data'][self::ADMIN]['wo_terlantar']);
        $this->assertSame(1, $op['data'][self::ADMIN]['tiket_terlantar']);
    }

    public function test_hitungan_dimulai_sejak_saklar_dinyalakan(): void
    {
        Pengaturan::where('kunci', TutupOtomatis::KUNCI_MULAI)->delete();
        $wo = $this->wo('dikerjakan');
        $this->log($wo, 'dikerjakan', now()->subDays(5));

        $this->assertSame(0, TutupOtomatis::jalankan('tok')['tutup_wo'], 'WO lama tidak langsung ditutup saat saklar baru nyala');
        $this->travel(12)->hours();
        $this->travel(2)->minutes();
        $this->assertSame(1, TutupOtomatis::jalankan('tok')['tutup_wo']);
    }

    public function test_admin_melihat_batas_dan_jadwalkan_ulang_tiket(): void
    {
        $t = $this->tiket();
        $wo = $this->wo('dikerjakan');
        $this->log($wo, 'dikerjakan', now()->subHours(2));

        $this->masuk(self::SUPER, 'superadmin')->get(route('tiket.show', $t->id))->assertOk()->assertSee('id="batasTutupTiket"', false);
        $this->masuk(self::SUPER, 'superadmin')->get(route('work-order.show', $wo->id))->assertOk()->assertSee('id="batasTutupWo"', false);

        $batas = now()->addDays(3)->format('Y-m-d\TH:i');
        $this->masuk(self::SUPER, 'superadmin')->post(route('tiket.jadwal-tutup', $t->id), ['batas' => $batas, 'alasan' => 'Teknisi cuti, baru ada Rabu'])
            ->assertSessionHas('success');
        $this->assertSame(now()->addDays(3)->format('Y-m-d H:i'), $t->fresh()->batas_tutup_at->format('Y-m-d H:i'));
        $this->masuk(self::SUPER, 'superadmin')->post(route('tiket.jadwal-tutup', $t->id), ['batas' => now()->addDays(20)->format('Y-m-d\TH:i'), 'alasan' => 'terlalu lama'])
            ->assertSessionHasErrors('batas');

        // pengaturan bisa disimpan dari halaman Pengaturan KPI; mematikan saklar menghapus waktu mulai
        $this->masuk(self::SUPER, 'superadmin')->get(route('kpi.pengaturan'))->assertOk()->assertSee('Tutup otomatis WO &amp; tiket terbengkalai', false);
        $this->masuk(self::SUPER, 'superadmin')->post(route('kpi.pengaturan.simpan'), array_merge(PengaturanKpi::semua(), ['kpi_tutup_otomatis_aktif' => '0']))
            ->assertSessionHas('success');
        $this->assertFalse(Pengaturan::where('kunci', TutupOtomatis::KUNCI_MULAI)->exists());
    }
}

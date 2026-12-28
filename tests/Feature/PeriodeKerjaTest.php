<?php

namespace Tests\Feature;

use App\Models\AturanPeriode;
use App\Models\AuditLog;
use App\Services\BerandaTeknisi;
use App\Services\DashboardAnalitik;
use App\Services\PeriodeKerja;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Periode kerja dashboard: diajukan admin, diputus superadmin / owner. */
class PeriodeKerjaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        Carbon::setTestNow('2026-12-15 10:00:00');
        foreach ([1 => 'superadmin', 2 => 'admin', 3 => 'owner', 4 => 'gm', 501 => 'staff'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => ucfirst($role), 'role' => $role, 'email' => "u{$id}@uji.test", 'password' => 'x']);
            $this->penggunaGudang[$id] = ['name' => ucfirst($role), 'role' => $role];
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function aturan(int $mulai, string $berlaku): void
    {
        AturanPeriode::create(['tanggal_mulai' => $mulai, 'berlaku' => $berlaku, 'status' => 'disetujui', 'diputus_at' => now()]);
        PeriodeKerja::reset();
    }

    private function rentang(string $bulan, int $bawaan = PeriodeKerja::ADMIN): array
    {
        return array_map(fn ($d) => $d->toDateString(), array_values(PeriodeKerja::rentang(Carbon::parse($bulan . '-01'), $bawaan)));
    }

    public function test_tanpa_aturan_sama_dengan_periode_lama(): void
    {
        for ($b = Carbon::parse('2026-01-01'); $b->year < 2029; $b->addMonth()) {
            // rumus lama kedua dashboard
            $this->assertSame([$b->copy()->day(27)->subMonthNoOverflow()->toDateString(), $b->copy()->day(26)->toDateString()], $this->rentang($b->format('Y-m')));
            // rumus lama melewatkan 29-31 Januari di periode Februari; sekarang ikut terhitung
            $awal = $b->month === 2 ? $b->year . '-01-29' : Carbon::createFromDate($b->year, $b->month, 29)->subMonth()->toDateString();
            $this->assertSame([$awal, $b->copy()->day(28)->toDateString()],
                $this->rentang($b->format('Y-m'), PeriodeKerja::TEKNISI));
        }
        $this->assertSame('2026-11-27', DashboardAnalitik::periode([])['dari']->toDateString());
    }

    public function test_peralihan_bersambung_dan_riwayat_tidak_berubah(): void
    {
        $this->aturan(5, '2026-12-01');
        $this->assertSame(['2026-10-27', '2026-11-26'], $this->rentang('2026-11'));
        $this->assertSame(['2026-11-27', '2027-01-04'], $this->rentang('2026-12')); // peralihan
        $this->assertSame(['2027-01-05', '2027-02-04'], $this->rentang('2027-01'));
        $this->aturan(1, '2027-03-01');
        $this->aturan(31, '2027-06-01');
        foreach ([PeriodeKerja::ADMIN, PeriodeKerja::TEKNISI] as $bawaan) {
            for ($b = Carbon::parse('2026-06-01'), $lalu = null; $b->lt('2028-06-01'); $b->addMonth()) {
                [$dari, $sampai] = $this->rentang($b->format('Y-m'), $bawaan);
                if ($lalu) {
                    $this->assertSame(Carbon::parse($lalu)->addDay()->toDateString(), $dari); // tanpa celah, tanpa hari ganda
                }
                foreach ([$dari, $sampai] as $hari) {
                    $this->assertSame($b->toDateString(), PeriodeKerja::memuat(Carbon::parse($hari . ' 23:00'), $bawaan)->toDateString());
                }
                $lalu = $sampai;
            }
        }
        $this->assertSame(['2027-04-01', '2027-04-30'], $this->rentang('2027-04'));
    }

    public function test_admin_mengajukan_owner_menyetujui(): void
    {
        $isi = ['tanggal_mulai' => 1, 'berlaku' => '2026-12', 'alasan' => 'Ikut bulan kalender'];
        $this->masuk(2, 'admin')->get('/periode-kerja')->assertOk()->assertSee('27–26')->assertSee('29–28')->assertSee('Ajukan ke superadmin');
        $this->getJson('/periode-kerja/contoh?tanggal_mulai=1&berlaku=2026-12')->assertOk()->assertJsonPath('0.rentang', '27 Nov – 31 Des 2026')->assertJsonPath('1.hari', 31);
        $this->post('/periode-kerja', $isi)->assertSessionHas('success');
        $a = AturanPeriode::firstOrFail();
        $this->assertSame('menunggu', $a->status);
        $this->assertSame(['2026-11-27', '2026-12-26'], $this->rentang('2026-12')); // belum berlaku

        $this->post('/periode-kerja', $isi)->assertSessionHas('error'); // satu pengajuan pada satu waktu
        $this->post("/periode-kerja/{$a->id}/setujui")->assertForbidden(); // pengaju tidak bisa menyetujui sendiri
        $this->masuk(3, 'owner')->get('/periode-kerja')->assertOk()->assertSee('Ikut bulan kalender')->assertSee('Setujui');
        $this->get('/beranda-kerja')->assertOk()->assertSee('Perubahan periode kerja perlu persetujuan');
        $this->post("/periode-kerja/{$a->id}/setujui")->assertSessionHas('success');
        $this->post("/periode-kerja/{$a->id}/tolak", ['catatan' => 'x'])->assertSessionHas('error'); // sudah diputus

        // dipakai kedua dashboard
        PeriodeKerja::reset();
        $this->assertSame('2026-12-31', DashboardAnalitik::periode([])['sampai']->toDateString());
        $this->assertSame('2026-12-31', BerandaTeknisi::periode()['sampai']->toDateString());
        $this->get('/admin')->assertOk()->assertSee('Periode 1–akhir bulan');
        $this->masuk(501, 'staff')->get('/teknisi')->assertOk()->assertSee('31 Des 2026');
        $this->assertSame(2, AuditLog::where('aksi', 'like', 'periode_kerja.%')->count());
    }

    public function test_superadmin_langsung_tolak_dan_tarik(): void
    {
        $this->masuk(1, 'superadmin')->post('/periode-kerja', ['tanggal_mulai' => 27, 'berlaku' => '2026-12', 'alasan' => 'Samakan'])->assertSessionHas('success');
        PeriodeKerja::reset();
        $this->assertSame(['2026-11-29', '2026-12-26'], $this->rentang('2026-12', PeriodeKerja::TEKNISI));
        $this->post('/periode-kerja', ['tanggal_mulai' => 27, 'berlaku' => '2027-01', 'alasan' => 'sama saja'])->assertSessionHas('error');

        $this->masuk(2, 'admin')->post('/periode-kerja', ['tanggal_mulai' => 10, 'berlaku' => '2027-02', 'alasan' => 'coba'])->assertSessionHas('success');
        $id = AturanPeriode::where('status', 'menunggu')->value('id');
        $this->masuk(1, 'superadmin')->post("/periode-kerja/{$id}/tolak", ['catatan' => ''])->assertSessionHasErrors('catatan');
        $this->post("/periode-kerja/{$id}/tarik")->assertSessionHas('error'); // bukan pengaju
        $this->post("/periode-kerja/{$id}/tolak", ['catatan' => 'Tidak perlu'])->assertSessionHas('success');
        $this->masuk(2, 'admin')->get('/periode-kerja')->assertOk()->assertSee('Tidak perlu');
        $this->post('/periode-kerja', ['tanggal_mulai' => 10, 'berlaku' => '2027-02', 'alasan' => 'coba lagi'])->assertSessionHas('success');
        $id = AturanPeriode::where('status', 'menunggu')->value('id');
        $this->post("/periode-kerja/{$id}/tarik")->assertSessionHas('success');
        PeriodeKerja::reset();
        $this->assertSame(['2027-01-27', '2027-02-26'], $this->rentang('2027-02'));
    }

    public function test_batas_isian_dan_izin(): void
    {
        $this->masuk(1, 'superadmin');
        foreach ([['tanggal_mulai' => 32], ['tanggal_mulai' => 0], ['berlaku' => '2020-01'], ['berlaku' => 'abc'], ['alasan' => '']] as $salah) {
            $this->post('/periode-kerja', $salah + ['tanggal_mulai' => 5, 'berlaku' => '2026-12', 'alasan' => 'x'])->assertSessionHasErrors();
        }
        $this->aturan(16, '2026-12-01');
        // 16 -> 15 menamai bulan dengan cara lain: periode peralihan jadi hampir dua bulan
        $this->post('/periode-kerja', ['tanggal_mulai' => 15, 'berlaku' => '2027-02', 'alasan' => 'x'])->assertSessionHas('error');
        $this->assertSame(1, AturanPeriode::count());
        $this->masuk(4, 'gm')->get('/periode-kerja')->assertRedirect(); // tanpa izin shift
        $this->masuk(501, 'staff')->post('/periode-kerja', ['tanggal_mulai' => 5, 'berlaku' => '2026-12', 'alasan' => 'x']);
        $this->assertSame(1, AturanPeriode::count());
    }
}

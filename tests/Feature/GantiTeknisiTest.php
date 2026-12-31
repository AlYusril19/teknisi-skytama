<?php

namespace Tests\Feature;

use App\Models\JenisPekerjaan;
use App\Models\KpiPeriode;
use App\Models\LaporanKehadiran;
use App\Models\LaporanKerja;
use App\Models\Pengaturan;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderCatatan;
use App\Models\WorkOrderTeknisi;
use App\Services\AlurWorkOrder;
use App\Services\DisiplinWorkOrder;
use App\Services\GantiTeknisi;
use App\Services\Kpi\HitungKpi;
use App\Services\LaporanDariWorkOrder;
use App\Services\PengaturanTagihan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

/** WO diambil A tetapi dikerjakan B: admin mengganti teknisinya, juga setelah WO selesai. */
class GantiTeknisiTest extends TestCase
{
    use RefreshDatabase;

    private const A = 721;
    private const B = 722;
    private const C = 723;
    private const ADMIN = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi([
            '/api/get-teknisi/0' => fn () => Http::response([['id' => self::A, 'name' => 'Andi'], ['id' => self::B, 'name' => 'Budi'], ['id' => self::C, 'name' => 'Cici']]),
        ]);
        PengaturanTagihan::resetCache();
        foreach ([self::A => 'Andi', self::B => 'Budi', self::C => 'Cici'] as $id => $nama) {
            User::forceCreate(['id' => $id, 'name' => $nama, 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => 'staff']);
        }
        Pengaturan::updateOrCreate(['kunci' => LaporanDariWorkOrder::SAKLAR], ['nilai' => '1']);
        PengaturanTagihan::resetCache();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        PengaturanTagihan::resetCache();
        parent::tearDown();
    }

    private function saatnya(string $waktu): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 ' . $waktu));
    }

    private function sebagai(int $id, string $role = 'staff'): void
    {
        session(['user_id' => $id, 'user_name' => "U{$id}", 'user_role' => $role]);
    }

    /** A mengambil 08:00 dan menekan Mulai 08:10. */
    private function dikerjakanA(bool $mulai = true): WorkOrder
    {
        $wo = WorkOrder::create(['nomor' => 'WO-U' . random_int(100000, 999999), 'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'tanpa', 'deskripsi' => 'internet mati', 'status' => 'baru']);
        $this->saatnya('08:00');
        $this->sebagai(self::A);
        AlurWorkOrder::ambil($wo, self::A);
        if ($mulai) {
            $this->saatnya('08:10');
            AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');
        }

        return $wo->fresh();
    }

    private function selesai(WorkOrder $wo, int $oleh, string $jam = '11:00'): WorkOrder
    {
        $this->saatnya($jam);
        $this->sebagai($oleh);
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'selesai', 'kabel diganti');

        return $wo->fresh();
    }

    private function ganti(WorkOrder $wo, int $dari = self::A, int $ke = self::B): array
    {
        $this->sebagai(self::ADMIN, 'superadmin');

        return GantiTeknisi::ganti($wo->fresh(), $dari, $ke, 'salah ambil, dikerjakan orang lain');
    }

    private function tim(WorkOrder $wo): array
    {
        return WorkOrderTeknisi::where('work_order_id', $wo->id)->orderByDesc('utama')->orderBy('id')->pluck('utama', 'user_id')->map(fn ($u) => (bool) $u)->all();
    }

    public function test_sedang_dikerjakan_status_tetap_dan_jam_pengganti_sejak_pergantian(): void
    {
        $wo = $this->dikerjakanA();
        $this->saatnya('09:30');
        $this->ganti($wo);
        $this->assertSame('dikerjakan', $wo->fresh()->status);
        $this->assertSame([self::B => true], $this->tim($wo));
        $this->assertFalse($wo->fresh()->load('penugasan')->ditugaskanKe(self::A));

        $wo = $this->selesai($wo, self::B);
        $l = LaporanKerja::findOrFail($wo->laporan_kerja_id);
        $this->assertEquals(self::B, $l->user_id);
        $this->assertSame('09:30', substr($l->jam_mulai, 0, 5));
        $this->assertSame('11:00', substr($l->jam_selesai, 0, 5));
        $this->assertSame(0, Teknisi::where('laporan_id', $l->id)->count());
        $this->assertStringNotContainsString('salah ambil', $l->keterangan_kegiatan);
    }

    public function test_rekan_yang_sudah_bekerja_tidak_kehilangan_jamnya(): void
    {
        $wo = $this->dikerjakanA(false);
        $this->sebagai(self::C);
        AlurWorkOrder::gabung($wo, self::C);
        $this->saatnya('08:10');
        AlurWorkOrder::aksiTeknisi($wo->fresh(), 'mulai');
        $this->saatnya('09:30');
        $this->ganti($wo);
        $wo = $this->selesai($wo, self::B);

        $l = LaporanKerja::findOrFail($wo->laporan_kerja_id);
        $this->assertEquals(self::B, $l->user_id);
        $this->assertSame('08:10', substr($l->jam_mulai, 0, 5), 'C bekerja sejak awal');
        $jam = LaporanKehadiran::where('laporan_id', $l->id)->get();
        $this->assertCount(1, $jam);
        $this->assertEquals(self::B, $jam[0]->user_id);
        $this->assertSame('09:30', $jam[0]->mulai->format('H:i'));
    }

    public function test_pengganti_yang_sudah_gabung_menjadi_utama(): void
    {
        $wo = $this->dikerjakanA(false);
        $this->sebagai(self::B);
        AlurWorkOrder::gabung($wo, self::B);
        $this->ganti($wo);
        $this->assertSame([self::B => true], $this->tim($wo));
        $this->assertSame('ditugaskan', $wo->fresh()->status);
    }

    public function test_setelah_selesai_wo_laporan_dan_kpi_pindah(): void
    {
        $wo = $this->selesai($this->dikerjakanA(), self::A);
        $l = LaporanKerja::findOrFail($wo->laporan_kerja_id);
        $l->update(['status' => 'pending', 'barang' => json_encode([['id' => 5, 'jumlah' => 2], ['id' => 5, 'jumlah' => 1, 'user_id' => (string) self::B], ['id' => 7, 'jumlah' => 1, 'user_id' => (string) self::C]])]);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => self::B, 'helper' => false]);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => self::C, 'helper' => false]);
        DisiplinWorkOrder::catat($wo, self::A, 'garansi', 'mengeluh lagi');

        $this->saatnya('15:00');
        $periksa = $this->ganti($wo);
        $this->assertStringContainsString('laporan #' . $l->id, implode(' ', $periksa));

        $l->refresh();
        $this->assertEquals(self::B, $l->user_id);
        $this->assertSame('pending', $l->status);
        $this->assertSame('08:10', substr($l->jam_mulai, 0, 5), 'jam laporan tidak berubah');
        $this->assertSame([['id' => 5, 'jumlah' => 3], ['id' => 7, 'jumlah' => 1, 'user_id' => (string) self::C]], json_decode($l->barang, true));
        $this->assertEquals([self::C], Teknisi::where('laporan_id', $l->id)->pluck('teknisi_id')->all());
        $this->assertSame([self::B], WorkOrderCatatan::where('work_order_id', $wo->id)->where('jenis', 'garansi')->pluck('user_id')->map(fn ($v) => (int) $v)->all());

        $t = WorkOrderTeknisi::where('work_order_id', $wo->id)->sole();
        $this->assertSame('08:00', $t->created_at->format('H:i'), 'tetap di waktu pengerjaannya');
        $this->assertNotEquals($t->ditugaskan_oleh, $t->user_id, 'tidak dinilai sebagai yang mengambil');
        $this->assertSame(100.0, HitungKpi::porsi($wo->fresh()->penugasan)[self::B]['persen']);
    }

    public function test_ditolak_bila_laporan_disetujui_atau_kpi_dikunci(): void
    {
        $wo = $this->selesai($this->dikerjakanA(), self::A);
        $l = LaporanKerja::findOrFail($wo->laporan_kerja_id);
        $l->update(['status' => 'selesai']);
        $this->tolak($wo, 'sudah disetujui');
        $l->update(['status' => 'pending']);
        KpiPeriode::create(['periode' => '2026-12', 'status' => 'terkunci', 'rupiah_per_poin' => 0]);
        $this->tolak($wo, 'sudah dikunci');
        $this->assertSame([self::A => true], $this->tim($wo));
        $this->assertEquals(self::A, $l->fresh()->user_id);
    }

    private function tolak(WorkOrder $wo, string $pesan): void
    {
        try {
            $this->ganti($wo);
            $this->fail('seharusnya ditolak');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString($pesan, $e->getMessage());
        }
    }

    public function test_pengganti_tidak_menanggung_waktu_teknisi_lama(): void
    {
        $hitung = function (bool $ganti) {
            $wo = $this->dikerjakanA();
            WorkOrder::whereKey($wo->id)->update(['mulai_at' => '2026-12-01 08:00:00']);
            \Illuminate\Support\Facades\Cache::forever('disiplin:berlaku', Carbon::parse('2026-11-01'));
            $this->saatnya('10:00');
            if ($ganti) {
                $this->ganti($wo);
            }
            $this->saatnya('10:05');
            DisiplinWorkOrder::jalankan();

            return WorkOrderCatatan::where('work_order_id', $wo->id)->where('jenis', 'lama_kerja')->count();
        };
        $this->assertSame(1, $hitung(false), 'pembanding: tanpa pergantian memang tercatat');
        $this->assertSame(0, $hitung(true));
    }

    public function test_batas_kirim_laporan_pengganti_dihitung_sejak_pergantian(): void
    {
        $hitung = function (bool $ganti) {
            $wo = $this->selesai($this->dikerjakanA(), self::A);
            \Illuminate\Support\Facades\Cache::forever('disiplin:berlaku', Carbon::parse('2026-11-01'));
            Carbon::setTestNow('2026-12-10 10:00');
            if ($ganti) {
                $this->ganti($wo);
            }
            Carbon::setTestNow('2026-12-10 10:05');
            DisiplinWorkOrder::jalankan();

            return WorkOrderCatatan::where('work_order_id', $wo->id)->where('jenis', 'laporan')->count();
        };
        $this->assertSame(1, $hitung(false), 'pembanding: tanpa pergantian memang tercatat');
        $this->assertSame(0, $hitung(true));
    }

    public function test_tombol_admin_dan_izin(): void
    {
        $wo = $this->dikerjakanA();
        $this->withSession(['user_id' => self::A, 'user_name' => 'Andi', 'user_role' => 'staff', 'api_token' => 'uji'])
            ->post(route('work-order.ganti-teknisi', $wo->id), ['dari' => self::A, 'ke' => self::B, 'alasan' => 'coba sendiri']);
        $this->assertSame([self::A => true], $this->tim($wo));

        $admin = ['user_id' => self::ADMIN, 'user_name' => 'Admin', 'user_role' => 'superadmin', 'api_token' => 'uji'];
        $this->withSession($admin)->get(route('work-order.show', $wo->id))->assertOk()->assertSee('Ganti teknisi (yang mengerjakan beda orang)');
        $this->withSession($admin)->post(route('work-order.ganti-teknisi', $wo->id), ['dari' => self::A, 'ke' => self::B, 'alasan' => ''])->assertSessionHasErrors('alasan');
        $this->withSession($admin)->post(route('work-order.ganti-teknisi', $wo->id), ['dari' => self::A, 'ke' => self::B, 'alasan' => 'salah ambil'])->assertSessionHas('success');
        $this->assertSame([self::B => true], $this->tim($wo));
        $this->assertDatabaseHas('work_order_log', ['work_order_id' => $wo->id, 'aksi' => 'ganti_teknisi', 'catatan' => 'Andi digantikan Budi. salah ambil']);
    }
}

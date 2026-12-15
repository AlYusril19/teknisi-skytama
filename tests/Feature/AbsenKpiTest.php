<?php

namespace Tests\Feature;

use App\Models\AbsenArea;
use App\Models\AbsenCatatan;
use App\Models\Absensi as AbsensiModel;
use App\Models\JadwalKerjaPola;
use App\Models\KpiNilai;
use App\Models\KpiSkema;
use App\Models\KpiSkemaUser;
use App\Services\Absensi;
use App\Services\CatatanAbsen;
use App\Services\DivisiMagang;
use App\Services\JadwalKerja;
use App\Services\Kpi\HitungKpi;
use App\Services\Kpi\SkemaKpi;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Absensi tahap A5 (docs/RANCANGAN-ABSENSI.md §4): komponen KPI kehadiran & ketepatan, pengurangan & bonus absensi.
 */
class AbsenKpiTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 900;
    private const STAF = 501;
    private const STAF2 = 502;
    private const TEKNISI = 601;

    private const LAT = -7.2575;
    private const LNG = 112.7521;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        $this->palsukanApi();
        $this->travelTo(Carbon::parse('2026-12-14 07:00:00')); // Senin
        foreach ([self::ADMIN => 'admin', self::STAF => 'staff', self::STAF2 => 'staff', self::TEKNISI => 'staff'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role,
                'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([self::STAF, self::STAF2, self::TEKNISI] as $id) {
            foreach ([1, 2] as $hari) { // Senin & Selasa 08:00-16:00
                JadwalKerjaPola::create(['user_id' => $id, 'hari' => $hari, 'jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00']);
            }
        }
        AbsenArea::create(['nama' => 'Kantor', 'lat' => self::LAT, 'lng' => self::LNG, 'radius_m' => 100]);
        // role staff memakai skema bawaan "teknisi" (lapangan, tanpa kehadiran); STAF & STAF2 dipindah ke skema kehadiran
        $s = KpiSkema::create(['kode' => 'staf', 'nama' => 'Staf kantor', 'komponen' => ['kehadiran' => 60, 'ketepatan' => 40], 'peran' => [], 'aktif' => true]);
        foreach ([self::STAF, self::STAF2] as $id) {
            KpiSkemaUser::create(['user_id' => $id, 'kpi_skema_id' => $s->id, 'alasan' => 'uji']);
        }
        JadwalKerja::reset();
        DivisiMagang::reset();
        SkemaKpi::reset();
        Absensi::reset();
        Absensi::simpan(['absen_aktif' => '1']); // absen_mulai = 2026-12-14

        // Senin: STAF datang 20 menit lebih awal (urgensi), STAF2 tidak datang
        $this->absen(self::STAF, '2026-12-14 07:40:00');
        $this->absen(self::STAF, '2026-12-14 16:05:00', 'pulang');
        // Selasa: STAF telat 25 menit, STAF2 tepat tapi lupa absen pulang
        $this->absen(self::STAF, '2026-12-15 08:25:00');
        $this->absen(self::STAF, '2026-12-15 16:02:00', 'pulang');
        $this->absen(self::STAF2, '2026-12-15 08:05:00');
        $this->absen(self::TEKNISI, '2026-12-15 08:00:00');
        $a = AbsensiModel::where('user_id', self::STAF)->whereDate('tanggal', '2026-12-14')->first();
        CatatanAbsen::urgensi($a, true, 'Gangguan massal', self::ADMIN);
        $this->travelTo(Carbon::parse('2026-12-16 20:00:00'));
    }

    protected function tearDown(): void
    {
        JadwalKerja::reset();
        DivisiMagang::reset();
        SkemaKpi::reset();
        Absensi::reset();
        parent::tearDown();
    }

    private function absen(int $uid, string $waktu, string $jenis = 'masuk'): void
    {
        $this->travelTo(Carbon::parse($waktu));
        $this->masuk($uid, 'staff', "User {$uid}")->post(route('absen-saya.kirim', $jenis), [
            'foto' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
            'lat' => self::LAT, 'lng' => self::LNG, 'akurasi' => 10, 'cara' => 'kamera',
        ])->assertSessionHas('success');
    }

    private function nilai(int $uid): ?KpiNilai
    {
        return KpiNilai::where('user_id', $uid)->first();
    }

    public function test_nilai_kehadiran_ketepatan_bonus_dan_pengurangan(): void
    {
        HitungKpi::hitung('2026-12', self::ADMIN);

        $n = $this->nilai(self::STAF);
        $r = $n->rincian;
        $this->assertEquals(['kehadiran' => 60.0, 'ketepatan' => 20.0], $r['komponen']); // telat 1 dari 2 hari hadir
        $this->assertEquals(0.5, $r['bonus']); // 1 hari datang 20 menit lebih awal
        $this->assertEquals(3, $r['bonus_luar_batas']); // urgensi
        $this->assertEquals(['absen_telat' => 1.0, 'absen_telat_menit' => 1.5, 'aduan' => 0.0], $r['pengurangan']); // 25 - 10 menit toleransi KPI
        $this->assertEquals(81.0, (float) $n->nilai_sistem);
        $this->assertEquals(113.0, HitungKpi::maks($n)); // 100 + bonus maks 10 + urgensi 3

        $n2 = $this->nilai(self::STAF2);
        $this->assertEquals(['kehadiran' => 30.0, 'ketepatan' => 40.0], $n2->rincian['komponen']);
        $this->assertEquals(['absen_alpa' => 5.0, 'absen_lupa_pulang' => 0.5, 'aduan' => 0.0], $n2->rincian['pengurangan']);
        $this->assertEquals(64.5, (float) $n2->nilai_sistem);

        // skema tanpa komponen kehadiran: absensi tidak ikut dinilai (teknisi tanpa WO tidak dinilai sama sekali)
        $this->assertNull($this->nilai(self::TEKNISI));

        // rincian tampil di halaman KPI admin
        $this->masuk(self::ADMIN, 'superadmin')->get(route('kpi.show', $n->kpi_periode_id))->assertOk()->assertSee('Kehadiran');
    }

    public function test_catatan_dikecualikan_tidak_mengurangi(): void
    {
        CatatanAbsen::sinkronSemua(3);
        $alpa = AbsenCatatan::where('user_id', self::STAF2)->where('jenis', 'tidak_hadir')->firstOrFail();
        CatatanAbsen::ajukan($alpa, self::STAF2, 'Sakit mendadak');
        CatatanAbsen::putuskan($alpa->fresh(), 'dikecualikan', 'Surat menyusul', self::ADMIN);
        $telat = AbsenCatatan::where('user_id', self::STAF)->where('jenis', 'telat')->firstOrFail();
        CatatanAbsen::ajukan($telat, self::STAF, 'Ban bocor');
        CatatanAbsen::putuskan($telat->fresh(), 'dikecualikan', null, self::ADMIN);

        HitungKpi::hitung('2026-12', self::ADMIN);
        $this->assertEquals(['kehadiran' => 60.0, 'ketepatan' => 40.0], $this->nilai(self::STAF2)->rincian['komponen']);
        $this->assertArrayNotHasKey('absen_alpa', $this->nilai(self::STAF2)->rincian['pengurangan']);
        $this->assertEquals(['kehadiran' => 60.0, 'ketepatan' => 40.0], $this->nilai(self::STAF)->rincian['komponen']);
        $this->assertArrayNotHasKey('absen_telat', $this->nilai(self::STAF)->rincian['pengurangan']);
    }

    public function test_aturan_skema_menimpa_dan_absensi_belum_dinyalakan(): void
    {
        KpiSkema::where('kode', 'staf')->update(['nilai' => json_encode(['kpi_absen_kurang_alpa' => 10, 'kpi_absen_toleransi_menit' => 30])]);
        SkemaKpi::reset();
        HitungKpi::hitung('2026-12', self::ADMIN);
        $this->assertEquals(10.0, $this->nilai(self::STAF2)->rincian['pengurangan']['absen_alpa']);
        $this->assertEquals(40, $this->nilai(self::STAF)->rincian['komponen']['ketepatan']); // 25 menit < toleransi 30

        // absensi belum pernah dinyalakan: tidak ada data kehadiran, staf tidak dinilai
        DB::table('pengaturan')->where('kunci', 'absen_mulai')->delete();
        Absensi::reset();
        HitungKpi::hitung('2026-12', self::ADMIN);
        $this->assertNull($this->nilai(self::STAF));
    }
}

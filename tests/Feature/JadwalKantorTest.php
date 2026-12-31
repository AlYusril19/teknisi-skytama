<?php

namespace Tests\Feature;

use App\Models\AbsenArea;
use App\Models\Absensi as AbsensiModel;
use App\Models\JadwalKantor as KantorModel;
use App\Models\JadwalKantorIzin;
use App\Models\JadwalKerjaPola;
use App\Models\JadwalKerjaTanggal;
use App\Models\KantorTetap;
use App\Models\MagangPengelola;
use App\Models\Notifikasi;
use App\Models\PicMagang as PicModel;
use App\Models\ShiftKerja;
use App\Services\Absensi;
use App\Services\DivisiMagang;
use App\Services\IzinAbsen;
use App\Services\JadwalKantor;
use App\Services\JadwalKerja;
use App\Services\PicMagang;
use App\Services\RosterJadwal;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Jadwal anak magang per kantor: pusat mengambil alih, cabang minta izin, keterangan di kalender, dan absensi ikut kantor jadwalnya. */
class JadwalKantorTest extends TestCase
{
    use RefreshDatabase;

    private const PIC_PUSAT = 601;
    private const PIC_CABANG = 602;
    private const ANAK_PUSAT = 603;
    private const ANAK_CABANG = 604;
    private const STAF = 501;
    private const ADMIN_MAGANG = 611;
    private const TGL = '2026-12-15'; // Selasa

    private AbsenArea $pusat;

    private AbsenArea $cabang;

    private ShiftKerja $pagi;

    private ShiftKerja $siang;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->palsukanApi();
        $this->travelTo(Carbon::parse('2026-12-14 10:00:00')); // Senin
        ShiftKerja::query()->delete();
        $this->pagi = ShiftKerja::create(['nama' => 'Pagi', 'jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00', 'aktif' => true, 'urutan' => 1]);
        $this->siang = ShiftKerja::create(['nama' => 'Siang', 'jam_mulai' => '12:00:00', 'jam_selesai' => '20:00:00', 'aktif' => true, 'urutan' => 2]);
        $area = fn ($nama, $kantor, $lat) => AbsenArea::create(['nama' => $nama, 'lat' => $lat, 'lng' => 112.5, 'radius_m' => 100, 'aktif' => true, 'kantor' => $kantor]);
        $this->pusat = $area('Kantor Pusat', 'pusat', -7.5);
        $this->cabang = $area('Kantor Cabang', 'cabang', -7.9);
        foreach ([self::PIC_PUSAT => 'magang', self::PIC_CABANG => 'magang', self::ANAK_PUSAT => 'magang', self::ANAK_CABANG => 'magang', self::STAF => 'staff', self::ADMIN_MAGANG => 'magang_admin'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role, 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
            foreach (range(1, 5) as $h) { // Senin-Jumat pagi
                JadwalKerjaPola::create(['user_id' => $id, 'hari' => $h, 'shift_kerja_id' => $this->pagi->id]);
            }
        }
        foreach ([self::PIC_PUSAT => $this->pusat, self::ANAK_PUSAT => $this->pusat, self::PIC_CABANG => $this->cabang, self::ANAK_CABANG => $this->cabang] as $id => $a) {
            KantorTetap::create(['user_id' => $id, 'area_id' => $a->id]);
        }
        MagangPengelola::create(['user_id' => self::ADMIN_MAGANG, 'status' => 'disetujui']);
        $this->segar();
        PicModel::create(['user_id' => self::PIC_PUSAT, 'area_id' => $this->pusat->id]);
        PicModel::create(['user_id' => self::PIC_CABANG, 'area_id' => $this->cabang->id]);
    }

    protected function tearDown(): void
    {
        $this->segar();
        parent::tearDown();
    }

    private function segar(): void
    {
        JadwalKerja::reset();
        DivisiMagang::reset();
        Absensi::reset();
        RosterJadwal::resetShift();
    }

    private function sebagai(int $id)
    {
        return $this->masuk($id, $id === self::ADMIN_MAGANG ? 'magang_admin' : ($id === self::STAF ? 'staff' : 'magang'), 'User ' . $id);
    }

    private function jadwalkan(int $oleh, int $anak, array $isi = [])
    {
        return $this->sebagai($oleh)->post(route($oleh === self::ADMIN_MAGANG ? 'magang-jadwal.kantor.simpan' : 'pic-jadwal.simpan'),
            $isi + ['user_id' => [$anak], 'dari' => self::TGL, 'nilai' => 'shift:' . $this->siang->id]);
    }

    /** [nama shift, id kantor] pada satu tanggal */
    private function keadaan(int $uid, string $tgl = self::TGL): array
    {
        JadwalKerja::reset();
        $k = JadwalKantor::keadaan($uid, Carbon::parse($tgl));

        return [$k['label'], $k['area']?->id];
    }

    private function kabarUntuk(int $uid): array
    {
        return Notifikasi::where('user_id', $uid)->orderBy('id')->pluck('judul')->all();
    }

    public function test_pic_menjadwalkan_anak_di_kantornya(): void
    {
        $this->sebagai(self::PIC_CABANG)->get(route('pic-jadwal.index', ['tanggal' => self::TGL]))->assertOk()->assertSee('Jadwal Magang Kantor Cabang')
            ->assertSee('User ' . self::ANAK_CABANG)->assertSee('Perlu izin Kantor Pusat')->assertDontSee('User ' . self::STAF);
        $this->jadwalkan(self::PIC_CABANG, self::ANAK_CABANG, ['sampai' => '2026-12-20', 'hari' => [2, 6]])->assertSessionHas('success');
        $this->assertSame(['Siang', $this->cabang->id], $this->keadaan(self::ANAK_CABANG));
        $this->assertSame(['Siang', $this->cabang->id], $this->keadaan(self::ANAK_CABANG, '2026-12-19')); // Sabtu, tadinya libur
        $this->assertSame('Pagi', $this->keadaan(self::ANAK_CABANG, '2026-12-16')[0]);
        $this->assertSame(['Anda dijadwalkan di Kantor Cabang'], $this->kabarUntuk(self::ANAK_CABANG));

        // tidak masuk: catatan kantornya dilepas
        $this->jadwalkan(self::PIC_CABANG, self::ANAK_CABANG, ['nilai' => 'libur'])->assertSessionHas('success');
        $this->assertSame(['Libur', null], $this->keadaan(self::ANAK_CABANG));

        // bukan dirinya sendiri, bukan staf, bukan tanggal lewat
        $this->jadwalkan(self::PIC_CABANG, self::PIC_CABANG)->assertSessionHas('error');
        $this->jadwalkan(self::PIC_CABANG, self::STAF)->assertSessionHas('error');
        $this->jadwalkan(self::PIC_CABANG, self::ANAK_CABANG, ['dari' => '2026-12-13'])->assertSessionHasErrors('dari');
        $this->assertSame(1, KantorModel::count());
    }

    public function test_cabang_harus_minta_izin_untuk_anak_yang_dijadwalkan_di_pusat(): void
    {
        $this->jadwalkan(self::PIC_CABANG, self::ANAK_PUSAT, ['alasan' => 'kurang orang'])->assertSessionHas('success');
        $this->assertSame(['Pagi', $this->pusat->id], $this->keadaan(self::ANAK_PUSAT));
        $m = JadwalKantorIzin::sole();
        $this->assertSame([[self::TGL], 'menunggu', $this->pusat->id, $this->cabang->id], [$m->tanggal, $m->status, $m->dari_area_id, $m->ke_area_id]);
        $this->assertSame(['Kantor Cabang meminta User ' . self::ANAK_PUSAT], $this->kabarUntuk(self::PIC_PUSAT));
        $this->jadwalkan(self::PIC_CABANG, self::ANAK_PUSAT)->assertSessionHas('error'); // tidak dobel
        $this->assertSame(1, JadwalKantorIzin::count());

        // peminta tidak bisa mengizinkan sendiri
        $this->sebagai(self::PIC_CABANG)->post(route('pic-jadwal.putuskan', $m->id), ['keputusan' => 'setujui'])->assertNotFound();
        $this->sebagai(self::PIC_PUSAT)->get(route('pic-jadwal.index'))->assertOk()->assertSee('Meminta izin Anda')->assertSee('kurang orang');
        $this->sebagai(self::PIC_PUSAT)->post(route('pic-jadwal.putuskan', $m->id), ['keputusan' => 'setujui'])->assertSessionHas('success');
        $this->assertSame(['Siang', $this->cabang->id], $this->keadaan(self::ANAK_PUSAT));
        $this->assertContains('Permintaan User ' . self::ANAK_PUSAT . ' disetujui', $this->kabarUntuk(self::PIC_CABANG));
        $this->sebagai(self::PIC_PUSAT)->post(route('pic-jadwal.putuskan', $m->id), ['keputusan' => 'tolak', 'catatan' => 'x'])->assertSessionHas('error');
    }

    public function test_izin_ditolak_dibatalkan_atau_jadwalnya_sudah_berubah(): void
    {
        $this->jadwalkan(self::PIC_CABANG, self::ANAK_PUSAT);
        $m = JadwalKantorIzin::sole();
        $this->sebagai(self::PIC_PUSAT)->post(route('pic-jadwal.putuskan', $m->id), ['keputusan' => 'tolak'])->assertSessionHasErrors('catatan');
        $this->sebagai(self::PIC_PUSAT)->post(route('pic-jadwal.putuskan', $m->id), ['keputusan' => 'tolak', 'catatan' => 'dipakai pusat'])->assertSessionHas('success');
        $this->assertSame(['Pagi', $this->pusat->id], $this->keadaan(self::ANAK_PUSAT));

        $this->jadwalkan(self::PIC_CABANG, self::ANAK_PUSAT);
        $m = JadwalKantorIzin::where('status', 'menunggu')->sole();
        $this->sebagai(self::PIC_PUSAT)->post(route('pic-jadwal.batal', $m->id))->assertNotFound();
        $this->sebagai(self::PIC_CABANG)->post(route('pic-jadwal.batal', $m->id))->assertSessionHas('success');
        $this->assertSame('dibatalkan', $m->fresh()->status);

        // selama menunggu, anaknya cuti: tidak ditimpa
        $this->jadwalkan(self::PIC_CABANG, self::ANAK_PUSAT);
        $m = JadwalKantorIzin::where('status', 'menunggu')->sole();
        JadwalKerjaTanggal::create(['user_id' => self::ANAK_PUSAT, 'tanggal' => self::TGL, 'status' => 'cuti', 'sumber' => 'pengajuan']);
        JadwalKerja::reset();
        $this->sebagai(self::PIC_PUSAT)->post(route('pic-jadwal.putuskan', $m->id), ['keputusan' => 'setujui'])->assertSessionHas('error');
        $this->assertSame(['Cuti', null], $this->keadaan(self::ANAK_PUSAT));
        $this->assertSame('menunggu', $m->fresh()->status);
    }

    public function test_pusat_langsung_mengambil_alih_dan_pic_cabang_dikabari(): void
    {
        $this->jadwalkan(self::PIC_CABANG, self::ANAK_CABANG);
        $this->sebagai(self::PIC_PUSAT)->get(route('pic-jadwal.index', ['tanggal' => self::TGL]))->assertOk()
            ->assertSee('dijadwalkan PIC User ' . self::PIC_CABANG)->assertSee('Bisa langsung diambil alih');
        $this->jadwalkan(self::PIC_PUSAT, self::ANAK_CABANG, ['nilai' => 'shift:' . $this->pagi->id])->assertSessionHas('success');
        $this->assertSame(['Pagi', $this->pusat->id], $this->keadaan(self::ANAK_CABANG));
        $this->assertSame(['Jadwal magang diambil alih Kantor Pusat'], $this->kabarUntuk(self::PIC_CABANG));
        $this->assertSame(0, JadwalKantorIzin::count());

        // setelah diambil alih, cabang harus minta izin untuk mengambilnya kembali
        $this->jadwalkan(self::PIC_CABANG, self::ANAK_CABANG);
        $this->assertSame(['Pagi', $this->pusat->id], $this->keadaan(self::ANAK_CABANG));
        $this->assertSame(1, JadwalKantorIzin::count());
    }

    public function test_hari_tidak_masuk_bebas_dijadwalkan(): void
    {
        $this->jadwalkan(self::PIC_CABANG, self::ANAK_PUSAT, ['dari' => '2026-12-19'])->assertSessionHas('success'); // Sabtu
        $this->assertSame(['Siang', $this->cabang->id], $this->keadaan(self::ANAK_PUSAT, '2026-12-19'));
        $this->assertSame(0, JadwalKantorIzin::count());
    }

    public function test_cuti_dan_yang_sudah_absen_tidak_bisa_diubah(): void
    {
        JadwalKerjaTanggal::create(['user_id' => self::ANAK_CABANG, 'tanggal' => self::TGL, 'status' => 'sakit', 'sumber' => 'admin']);
        JadwalKerja::reset();
        (new AbsensiModel())->forceFill(['user_id' => self::ANAK_CABANG, 'tanggal' => '2026-12-14', 'divisi' => 'magang', 'masuk_at' => '2026-12-14 07:55:00', 'masuk_sah' => 'sah', 'status' => 'tepat'])->save();
        $this->jadwalkan(self::PIC_PUSAT, self::ANAK_CABANG)->assertSessionHas('error');
        $this->jadwalkan(self::PIC_PUSAT, self::ANAK_CABANG, ['dari' => '2026-12-14'])->assertSessionHas('error');
        $this->assertSame(0, KantorModel::count());
    }

    public function test_admin_magang_semua_kantor_dan_keterangan_di_kalender(): void
    {
        $this->jadwalkan(self::PIC_CABANG, self::ANAK_CABANG);
        $ket = 'Kantor Cabang, oleh PIC User ' . self::PIC_CABANG;
        $this->sebagai(self::ADMIN_MAGANG)->get(route('magang-jadwal.index', ['bulan' => '2026-12']))->assertOk()->assertSee($ket)->assertSee('Jadwal per kantor');
        $this->sebagai(self::ANAK_CABANG)->get(route('jadwal-saya.index', ['bulan' => '2026-12']))->assertOk()->assertSee($ket);
        $this->sebagai(self::ADMIN_MAGANG)->get(route('magang-jadwal.kantor'))->assertOk()->assertSee('Jadwal Magang per Kantor');

        // menyimpan kalender tanpa mengubah orang ini: PIC tidak dikabari; diubah: dikabari
        $hari = fn ($nilai) => $this->sebagai(self::ADMIN_MAGANG)->post(route('magang-jadwal.hari'), ['tanggal' => self::TGL, 'nilai' => [self::ANAK_CABANG => $nilai]]);
        $hari('shift:' . $this->siang->id);
        $this->assertSame([], $this->kabarUntuk(self::PIC_CABANG));
        $hari('shift:' . $this->pagi->id);
        $this->assertSame(['Jadwal yang Anda buat diubah admin magang'], $this->kabarUntuk(self::PIC_CABANG));
        $this->assertSame(['Pagi', $this->cabang->id], $this->keadaan(self::ANAK_CABANG));
        $hari('libur');
        $this->assertSame(0, KantorModel::count());

        // admin magang memindahkan ke kantor mana pun tanpa izin, dan bisa memutuskan permintaan
        $this->jadwalkan(self::ADMIN_MAGANG, self::ANAK_PUSAT, ['kantor_id' => $this->cabang->id])->assertSessionHas('success');
        $this->assertSame(['Siang', $this->cabang->id], $this->keadaan(self::ANAK_PUSAT));
        $this->jadwalkan(self::PIC_CABANG, self::ANAK_PUSAT, ['dari' => '2026-12-16']);
        $this->sebagai(self::ADMIN_MAGANG)->post(route('magang-jadwal.kantor.putuskan', JadwalKantorIzin::sole()->id), ['keputusan' => 'setujui'])->assertSessionHas('success');
        $this->assertSame(['Siang', $this->cabang->id], $this->keadaan(self::ANAK_PUSAT, '2026-12-16'));
    }

    public function test_absensi_tanggal_itu_diurus_pic_kantor_jadwalnya(): void
    {
        KantorModel::create(['user_id' => self::ANAK_PUSAT, 'tanggal' => '2026-12-14', 'area_id' => $this->cabang->id, 'oleh' => self::PIC_CABANG, 'oleh_pic' => true]);
        $a = new AbsensiModel();
        $a->forceFill(['user_id' => self::ANAK_PUSAT, 'tanggal' => '2026-12-14', 'divisi' => 'magang', 'masuk_at' => '2026-12-14 07:55:00', 'masuk_sah' => 'menunggu', 'status' => 'tepat'])->save();
        $this->assertSame([[self::PIC_CABANG], [self::PIC_PUSAT]], [PicMagang::untuk(self::ANAK_PUSAT, '2026-12-14'), PicMagang::untuk(self::ANAK_PUSAT, self::TGL)]);
        $this->assertSame([1, 0], [PicMagang::menunggu(self::PIC_CABANG), PicMagang::menunggu(self::PIC_PUSAT)]);
        IzinAbsen::kabariAdmin('magang', 'Uji', null, 'izin', self::ANAK_PUSAT, '2026-12-14');
        $this->assertSame(['Uji'], $this->kabarUntuk(self::PIC_CABANG));

        $this->sebagai(self::PIC_CABANG)->get(route('pic-absensi.index'))->assertOk()->assertSee('User ' . self::ANAK_PUSAT);
        $this->sebagai(self::PIC_PUSAT)->get(route('pic-absensi.index'))->assertOk()->assertDontSee('User ' . self::ANAK_PUSAT);
        $this->sebagai(self::PIC_PUSAT)->post(route('pic-absensi.putuskan', [$a->id, 'masuk']), ['keputusan' => 'disetujui'])->assertNotFound();
        $this->sebagai(self::PIC_CABANG)->post(route('pic-absensi.putuskan', [$a->id, 'masuk']), ['keputusan' => 'disetujui'])->assertSessionHas('success');
    }

    public function test_bukan_pic_dan_tanpa_migrasi_ditutup(): void
    {
        foreach ([self::ANAK_CABANG, self::STAF] as $id) {
            $this->sebagai($id)->get(route('pic-jadwal.index'))->assertNotFound();
            $this->jadwalkan($id, self::ANAK_CABANG)->assertNotFound();
        }
        $this->sebagai(self::PIC_CABANG)->post(route('magang-jadwal.kantor.simpan'), ['user_id' => [self::ANAK_PUSAT], 'dari' => self::TGL, 'nilai' => 'shift:' . $this->siang->id, 'kantor_id' => $this->cabang->id]);
        $this->assertSame(0, KantorModel::count());

        app()->instance('jadwal_kantor.tersedia', false); // sama dengan tabel belum ada
        $this->sebagai(self::PIC_CABANG)->get(route('pic-jadwal.index'))->assertNotFound();
        $this->sebagai(self::PIC_CABANG)->get(route('teknisi.index'))->assertOk()->assertDontSee('Jadwal Magang Kantor');
        $this->sebagai(self::ADMIN_MAGANG)->get(route('magang-jadwal.index'))->assertOk()->assertDontSee('Jadwal per kantor');
    }
}

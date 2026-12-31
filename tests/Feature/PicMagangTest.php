<?php

namespace Tests\Feature;

use App\Models\AbsenArea;
use App\Models\AbsenIzin;
use App\Models\Absensi as AbsensiModel;
use App\Models\AbsenWajah;
use App\Models\JadwalKerjaPola;
use App\Models\KantorTetap;
use App\Models\MagangPengelola;
use App\Models\Notifikasi;
use App\Models\PicMagang as PicModel;
use App\Services\Absensi;
use App\Services\DivisiMagang;
use App\Services\IzinAbsen;
use App\Services\JadwalKerja;
use App\Services\PicMagang;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** PIC magang kantor cabang: mengurus absensi anak magang di kantornya saja, bukan absennya sendiri. */
class PicMagangTest extends TestCase
{
    use RefreshDatabase;

    private const STAF = 501;
    private const PIC = 601;
    private const ANAK = 602;       // absen di cabang
    private const ANAK_PUSAT = 603; // absen di pusat
    private const ANAK_BARU = 604;  // belum pernah absen
    private const PIC2 = 605;
    private const ADMIN_MAGANG = 611;

    private AbsenArea $pusat;

    private AbsenArea $cabang;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        $this->palsukanApi();
        $this->travelTo(Carbon::parse('2026-12-14 10:00:00')); // Senin
        foreach ([self::STAF => 'staff', self::PIC => 'magang', self::ANAK => 'magang', self::ANAK_PUSAT => 'magang', self::ANAK_BARU => 'magang', self::PIC2 => 'magang', self::ADMIN_MAGANG => 'magang_admin'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role, 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
            JadwalKerjaPola::create(['user_id' => $id, 'hari' => 1, 'jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00']);
        }
        MagangPengelola::create(['user_id' => self::ADMIN_MAGANG, 'status' => 'disetujui']);
        JadwalKerja::reset();
        DivisiMagang::reset();
        Absensi::reset();
        $area = fn ($nama, $kantor, $lat) => AbsenArea::create(['nama' => $nama, 'lat' => $lat, 'lng' => 112.5, 'radius_m' => 100, 'aktif' => true, 'kantor' => $kantor]);
        $this->pusat = $area('Kantor Pusat', 'pusat', -7.5);
        $this->cabang = $area('Kantor Cabang', 'cabang', -7.9);
        foreach ([self::PIC => $this->cabang, self::ANAK => $this->cabang, self::PIC2 => $this->cabang, self::ANAK_PUSAT => $this->pusat, self::STAF => $this->cabang] as $id => $a) {
            $this->absen($id, '2026-12-07', $a->id);
        }
    }

    protected function tearDown(): void
    {
        JadwalKerja::reset();
        DivisiMagang::reset();
        Absensi::reset();
        parent::tearDown();
    }

    private function absen(int $uid, string $tanggal, int $area, string $sah = 'sah'): AbsensiModel
    {
        $a = new AbsensiModel();
        $a->forceFill(['user_id' => $uid, 'tanggal' => $tanggal, 'divisi' => $uid > 600 ? 'magang' : 'skytama', 'masuk_at' => $tanggal . ' 07:55:00', 'masuk_area_id' => $area,
            'masuk_sah' => $sah, 'masuk_alasan' => $sah === 'sah' ? null : 'di luar area', 'masuk_foto' => 'absen/x.jpg', 'status' => 'tepat',
            'jadwal_mulai' => $tanggal . ' 08:00:00', 'jadwal_selesai' => $tanggal . ' 16:00:00'])->save();

        return $a;
    }

    private function tunjuk(array $pic)
    {
        return $this->masuk(self::ADMIN_MAGANG, 'magang_admin')->post(route('magang-absensi.pic'), ['pic' => $pic]);
    }

    private function pic(int $id = self::PIC)
    {
        return $this->masuk($id, 'magang', 'User ' . $id);
    }

    public function test_admin_magang_menunjuk_dan_melepas_pic(): void
    {
        $this->masuk(self::ADMIN_MAGANG, 'magang_admin')->get(route('magang-absensi.index', ['tab' => 'pic']))->assertOk()
            ->assertSee('PIC magang per kantor')->assertSee('User ' . self::PIC)->assertSee('Belum diketahui, diurus admin magang')->assertDontSee('User ' . self::STAF);
        $this->pic()->get(route('pic-absensi.index'))->assertNotFound();
        $this->pic()->get(route('teknisi.index'))->assertOk()->assertDontSee('Absensi Magang Kantor');

        $this->tunjuk([self::PIC => $this->cabang->id, self::ANAK => ''])->assertSessionHas('success');
        $this->assertSame([self::PIC => $this->cabang->id], PicMagang::daftar()->all());
        $this->assertSame(1, Notifikasi::where('user_id', self::PIC)->where('judul', 'like', '%PIC magang Kantor Cabang%')->count());
        $this->assertDatabaseHas('audit_log', ['aksi' => 'magang.pic']);
        $this->pic()->get(route('teknisi.index'))->assertOk()->assertSee('Absensi Magang Kantor');

        // kantor yang tidak ada & staf Skytama tidak bisa dipilih; kantor pusat boleh
        $this->tunjuk([self::ANAK => 9999])->assertSessionHasErrors('pic.' . self::ANAK);
        $this->tunjuk([self::ANAK => $this->pusat->id])->assertSessionHas('success');
        $this->tunjuk([self::ANAK => ''])->assertSessionHas('success');
        $this->tunjuk([self::STAF => $this->cabang->id])->assertSessionHas('success', 'Tidak ada PIC yang berubah.');

        $this->tunjuk([self::PIC => ''])->assertSessionHas('success');
        $this->assertSame(0, PicModel::count());
        $this->pic()->get(route('pic-absensi.index'))->assertNotFound();
    }

    public function test_hanya_admin_magang_yang_bisa_menunjuk(): void
    {
        $isi = ['pic' => [self::PIC => $this->cabang->id]];
        $this->pic()->post(route('magang-absensi.pic'), $isi);
        $this->masuk(self::STAF, 'staff')->post(route('magang-absensi.pic'), $isi);
        $this->masuk(700, 'admin')->post(route('magang-absensi.pic'), $isi);
        $this->assertSame(0, PicModel::count());
    }

    public function test_pic_hanya_mengurus_anak_magang_kantornya(): void
    {
        $this->tunjuk([self::PIC => $this->cabang->id, self::PIC2 => $this->cabang->id]);
        $anak = $this->absen(self::ANAK, '2026-12-14', $this->cabang->id, 'menunggu');
        $lain = [];
        foreach ([self::PIC, self::PIC2, self::ANAK_PUSAT, self::ANAK_BARU, self::STAF] as $id) {
            $lain[$id] = $this->absen($id, '2026-12-14', $this->cabang->id, 'menunggu');
        }
        $this->assertSame([self::ANAK], PicMagang::anggota(self::PIC));
        $this->assertSame(1, PicMagang::menunggu(self::PIC));

        foreach (['hari', 'bulan', 'menunggu', 'izin', 'catatan', 'wajah', 'area', 'pic', 'pengaturan'] as $tab) {
            $r = $this->pic()->get(route('pic-absensi.index', ['tab' => $tab]))->assertOk()->assertSee('Absensi Magang Kantor Cabang')
                ->assertDontSee('User ' . self::ANAK_PUSAT)->assertDontSee('User ' . self::STAF)->assertDontSee('Tambah area')->assertDontSee('Simpan PIC');
            in_array($tab, ['hari', 'bulan', 'menunggu'], true) && $r->assertSee('User ' . self::ANAK);
        }
        $this->pic()->get(route('pic-absensi.index', ['tab' => 'menunggu']))->assertDontSee('User ' . self::PIC2);

        foreach ($lain as $a) { // termasuk absennya sendiri
            $this->pic()->post(route('pic-absensi.putuskan', [$a->id, 'masuk']), ['keputusan' => 'disetujui'])->assertNotFound();
            $this->pic()->post(route('pic-absensi.urgensi', $a->id), ['nyala' => 1])->assertNotFound();
        }
        $this->pic()->post(route('pic-absensi.putuskan', [$anak->id, 'masuk']), ['keputusan' => 'disetujui'])->assertSessionHas('success');
        $this->assertSame(['disetujui', self::PIC], [$anak->fresh()->masuk_sah, (int) $anak->fresh()->masuk_putus_oleh]);

        // halaman admin magang tetap tertutup untuk PIC; admin magang tetap bisa memutuskan semuanya
        $this->pic()->post(route('magang-absensi.putuskan', [$lain[self::ANAK_PUSAT]->id, 'masuk']), ['keputusan' => 'disetujui']);
        $this->assertSame('menunggu', $lain[self::ANAK_PUSAT]->fresh()->masuk_sah);
        $this->masuk(self::ADMIN_MAGANG, 'magang_admin')->post(route('magang-absensi.putuskan', [$lain[self::PIC]->id, 'masuk']), ['keputusan' => 'disetujui'])->assertSessionHas('success');
    }

    public function test_foto_izin_dan_wajah_ikut_dibatasi(): void
    {
        $this->tunjuk([self::PIC => $this->cabang->id]);
        Storage::disk('local')->put('absen/x.jpg', 'x');
        $foto = fn ($uid) => $this->pic()->get(route('absensi.foto', [AbsensiModel::where('user_id', $uid)->value('id'), 'masuk']));
        $foto(self::ANAK)->assertOk();
        $this->assertNotSame(200, $foto(self::ANAK_PUSAT)->getStatusCode());
        $this->assertNotSame(200, $foto(self::STAF)->getStatusCode());

        $wajah = fn ($uid) => AbsenWajah::forceCreate(['user_id' => $uid, 'divisi' => 'magang', 'status' => 'menunggu', 'ciri' => [[0.1]], 'created_at' => now()]);
        [$a, $b] = [$wajah(self::ANAK), $wajah(self::ANAK_PUSAT)];
        $this->pic()->post(route('pic-absensi.wajah.putuskan', $a->id), ['keputusan' => 'disetujui'])->assertSessionHas('success');
        $this->pic()->post(route('pic-absensi.wajah.putuskan', $b->id), ['keputusan' => 'disetujui'])->assertNotFound();

        $izin = fn ($uid) => ['user_id' => $uid, 'tanggal' => '2026-12-21', 'jenis' => 'telat', 'potongan' => 'tanpa', 'alasan' => 'ban bocor'];
        $this->pic()->post(route('pic-absensi.izin.telepon'), $izin(self::ANAK))->assertSessionHas('success');
        $this->pic()->post(route('pic-absensi.izin.telepon'), $izin(self::PIC))->assertNotFound();
        $this->pic()->post(route('pic-absensi.izin.telepon'), $izin(self::ANAK_PUSAT))->assertNotFound();
        $this->assertSame(1, AbsenIzin::count());
    }

    public function test_kabar_ke_pic_kantornya_selain_itu_ke_admin_magang(): void
    {
        $this->tunjuk([self::PIC => $this->cabang->id]);
        Notifikasi::query()->delete();
        $kabar = function (int $uid) {
            Notifikasi::query()->delete();
            IzinAbsen::kabariAdmin('magang', 'Uji', null, 'izin', $uid);

            return [Notifikasi::pluck('user_id')->map(fn ($x) => (int) $x)->all(), str_contains((string) Notifikasi::value('url'), 'absensi-magang-cabang')];
        };
        $this->assertSame([[self::PIC], true], $kabar(self::ANAK));
        foreach ([self::ANAK_PUSAT, self::ANAK_BARU, self::PIC] as $uid) {
            $this->assertSame([[self::ADMIN_MAGANG], false], $kabar($uid));
        }

        // kantor tetap didahulukan: absen di pusat hari itu, tetap diurus PIC cabangnya
        KantorTetap::create(['user_id' => self::ANAK_PUSAT, 'area_id' => $this->cabang->id]);
        $this->assertSame([[self::PIC], true], $kabar(self::ANAK_PUSAT));
        // PIC nonaktif: kembali ke admin magang
        DB::table('users')->where('id', self::PIC)->update(['status' => 'nonaktif']);
        PicMagang::lupakan();
        $this->assertSame([[self::ADMIN_MAGANG], false], $kabar(self::ANAK));
    }

    public function test_naik_menjadi_admin_magang_melepas_pic(): void
    {
        $this->tunjuk([self::PIC => $this->cabang->id]);
        $this->masuk(1, 'superadmin');
        session(['user_id' => 1, 'user_role' => 'superadmin']);
        DivisiMagang::aturPeran(\App\Models\User::findOrFail(self::PIC), 'magang_admin');
        $this->assertSame(0, PicModel::count());
    }

    public function test_tanpa_migrasi_halaman_lama_tetap_jalan(): void
    {
        app()->instance('pic_magang.tersedia', false); // sama dengan tabel pic_magang belum ada
        $this->masuk(self::ADMIN_MAGANG, 'magang_admin')->get(route('magang-absensi.index'))->assertOk()->assertDontSee('PIC kantor');
        $this->pic()->get(route('teknisi.index'))->assertOk();
        $this->pic()->get(route('pic-absensi.index'))->assertNotFound();
        IzinAbsen::kabariAdmin('magang', 'Uji', null, 'izin', self::ANAK);
        $this->assertSame([self::ADMIN_MAGANG], Notifikasi::pluck('user_id')->map(fn ($x) => (int) $x)->all());
    }
}

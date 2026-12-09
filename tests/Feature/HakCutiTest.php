<?php

namespace Tests\Feature;

use App\Models\HakCuti;
use App\Models\JadwalKerjaPola;
use App\Models\PengajuanIzin;
use App\Services\DivisiMagang;
use App\Services\JadwalKerja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Hak cuti: hanya pemegang hak yang bisa mengajukan cuti, maksimal jatah hari per tahun.
 * Izin & sakit tidak terpengaruh. Admin (atau admin magang untuk anggota magang) mengatur hak per pengguna.
 */
class HakCutiTest extends TestCase
{
    use RefreshDatabase;

    private const STAF = 501;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        $this->palsukanApi();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-08 08:00:00'));
        foreach ([self::STAF => 'staff', 502 => 'staff', 601 => 'magang'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role,
                'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
            JadwalKerjaPola::create(['user_id' => $id, 'hari' => 1, 'jam_mulai' => '08:00:00', 'jam_selesai' => '17:00:00']);
        }
        JadwalKerja::reset();
        DivisiMagang::reset();
    }

    private function cuti(string $mulai, string $selesai, int $uid = self::STAF)
    {
        return $this->masuk($uid, 'staff', "User {$uid}")->from(route('jadwal-saya.index'))->post(route('jadwal-saya.ajukan'), [
            'jenis' => 'cuti', 'mulai' => $mulai, 'selesai' => $selesai, 'alasan' => 'keperluan keluarga',
        ]);
    }

    public function test_tanpa_hak_cuti_tidak_bisa_mengajukan_cuti_tapi_izin_tetap_bisa(): void
    {
        $this->cuti('2026-12-20', '2026-12-21')->assertSessionHas('error', fn ($m) => str_contains($m, 'belum memiliki hak cuti'));
        $this->assertSame(0, PengajuanIzin::count());

        $this->masuk(self::STAF, 'staff')->get(route('jadwal-saya.index'))->assertOk()->assertSee('belum punya hak cuti');

        // sakit tetap bisa (bukti menyusul), tidak butuh hak cuti
        $this->masuk(self::STAF, 'staff')->post(route('jadwal-saya.ajukan'), [
            'jenis' => 'sakit', 'mulai' => '2026-12-08', 'selesai' => '2026-12-08', 'alasan' => 'demam', 'bukti_menyusul' => '1',
        ])->assertSessionHas('success');
    }

    public function test_jatah_tahunan_dihitung_dari_menunggu_dan_disetujui(): void
    {
        HakCuti::create(['user_id' => self::STAF, 'jatah_hari' => 5]);
        $this->masuk(self::STAF, 'staff')->get(route('jadwal-saya.index'))->assertOk()->assertSee('sisa 5 hari');

        $this->cuti('2026-12-14', '2026-12-16')->assertSessionHas('success'); // 3 hari, menunggu
        $this->cuti('2026-12-21', '2026-12-23')->assertSessionHas('error', fn ($m) => str_contains($m, 'sisa 2'));
        $this->cuti('2026-12-21', '2026-12-22')->assertSessionHas('success'); // pas 5 hari

        // yang ditolak tidak memakai jatah
        PengajuanIzin::where('mulai', '2026-12-21')->update(['status' => 'ditolak']);
        $this->assertSame(3, HakCuti::terpakai(self::STAF, 2026));
        $this->cuti('2026-12-28', '2026-12-29')->assertSessionHas('success');

        // lintas tahun: hari di 2027 memakai jatah 2027
        $this->cuti('2026-12-31', '2027-01-04')->assertSessionHas('error', fn ($m) => str_contains($m, 'Jatah cuti 2026'));
        PengajuanIzin::where('mulai', '2026-12-28')->update(['status' => 'dibatalkan']);
        $this->cuti('2026-12-31', '2027-01-04')->assertSessionHas('success');
        $this->assertSame(4, HakCuti::terpakai(self::STAF, 2027));
    }

    public function test_admin_memberi_mengubah_dan_mencabut_hak_cuti(): void
    {
        $admin = fn () => $this->masuk(1, 'superadmin', 'Super');
        $admin()->get(route('jadwal-kerja.index', ['tab' => 'hak_cuti', 'semua' => 1]))->assertOk()
            ->assertSee('User 501')->assertSee('Belum berhak')->assertDontSee('User 601'); // anggota magang di lingkup magang

        $admin()->post(route('jadwal-kerja.hak-cuti', self::STAF), ['berhak' => '1', 'jatah_hari' => 12])->assertSessionHas('success');
        $this->assertSame(12, HakCuti::where('user_id', self::STAF)->value('jatah_hari'));
        $admin()->post(route('jadwal-kerja.hak-cuti', self::STAF), ['berhak' => '1', 'jatah_hari' => 0])->assertSessionHasErrors('jatah_hari');
        $admin()->post(route('jadwal-kerja.hak-cuti', self::STAF), ['berhak' => '1', 'jatah_hari' => 10])->assertSessionHas('success');
        $this->assertSame(10, HakCuti::where('user_id', self::STAF)->value('jatah_hari'));

        $this->cuti('2026-12-20', '2026-12-20')->assertSessionHas('success');
        $admin()->post(route('jadwal-kerja.hak-cuti', self::STAF), [])->assertSessionHas('success');
        $this->assertFalse(HakCuti::where('user_id', self::STAF)->exists());
        $this->assertSame(1, PengajuanIzin::where('jenis', 'cuti')->count()); // pengajuan lama tetap ada
        $this->assertDatabaseHas('audit_log', ['aksi' => 'jadwal_kerja.hak_cuti']);

        // anggota magang tidak diatur dari lingkup Skytama
        $admin()->post(route('jadwal-kerja.hak-cuti', 601), ['berhak' => '1', 'jatah_hari' => 5])->assertNotFound();
        // teknisi biasa tidak bisa mengatur hak cuti
        $this->masuk(502, 'staff')->post(route('jadwal-kerja.hak-cuti', 502), ['berhak' => '1', 'jatah_hari' => 30])->assertForbidden();
        $this->assertFalse(HakCuti::where('user_id', 502)->exists());
    }

    public function test_admin_magang_mengatur_hak_cuti_anggota_magang(): void
    {
        DB::table('users')->insert(['id' => 611, 'name' => 'Admin Magang', 'email' => 'u611@uji.test', 'password' => 'x', 'role' => 'magang_admin',
            'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        \App\Models\MagangPengelola::create(['user_id' => 611, 'status' => 'disetujui']);
        DivisiMagang::reset();
        $am = fn () => $this->masuk(611, 'magang_admin', 'Admin Magang');

        $am()->get(route('magang-jadwal.index', ['tab' => 'hak_cuti']))->assertOk()->assertSee('User 601')->assertDontSee('User 501');
        $am()->post(route('magang-jadwal.hak-cuti', 601), ['berhak' => '1', 'jatah_hari' => 6])
            ->assertRedirect(route('magang-jadwal.index', ['tab' => 'hak_cuti']));
        $this->assertSame(6, HakCuti::where('user_id', 601)->value('jatah_hari'));
        // staf Skytama di luar lingkup admin magang
        $am()->post(route('magang-jadwal.hak-cuti', self::STAF), ['berhak' => '1', 'jatah_hari' => 6])->assertNotFound();
    }
}

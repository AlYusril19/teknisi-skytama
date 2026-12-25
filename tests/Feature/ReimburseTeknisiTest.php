<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramNotification;
use App\Models\PencairanReimburse;
use App\Models\Reimburse;
use App\Models\ReimburseKomentar;
use App\Models\RekeningUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Klaim reimburse per teknisi: rekap total per orang, detail, setujui / tolak sekaligus (alasan wajib),
 * lalu cairkan seluruh klaim disetujui dalam satu pencairan.
 */
class ReimburseTeknisiTest extends TestCase
{
    use RefreshDatabase;

    private const BUDI = 501;
    private const ANI = 502;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->palsukanApi();
        DB::table('users')->insert([
            ['id' => self::BUDI, 'name' => 'Budi Teknisi', 'email' => 'budi@uji.test', 'password' => 'x', 'role' => 'staff'],
            ['id' => self::ANI, 'name' => 'Ani Teknisi', 'email' => 'ani@uji.test', 'password' => 'x', 'role' => 'staff'],
        ]);
    }

    private function su(): static
    {
        return $this->masuk(1, 'superadmin', 'Super');
    }

    private function klaim(int $user, float $nominal, string $status = 'diajukan'): Reimburse
    {
        return Reimburse::create(['laporan_id' => null, 'user_id' => (string) $user, 'jenis' => 'bbm', 'nominal' => $nominal,
            'tanggal_beli' => now()->toDateString(), 'status' => $status,
            'nominal_disetujui' => $status === 'diajukan' ? null : $nominal, 'diproses_pada' => $status === 'diajukan' ? null : now()]);
    }

    public function test_rekap_per_teknisi_dan_detail(): void
    {
        $this->klaim(self::BUDI, 25000);
        $this->klaim(self::BUDI, 40000);
        $this->klaim(self::BUDI, 30000, 'disetujui');
        $this->klaim(self::BUDI, 99000, 'ditolak');
        $this->klaim(self::ANI, 15000, 'disetujui');

        $this->su()->get(route('reimburse-admin.teknisi'))->assertOk()
            ->assertSee('Klaim per Teknisi')->assertSee('Budi Teknisi')->assertSee('Ani Teknisi')
            ->assertSee(formatRupiah(65000))   // menunggu Budi
            ->assertSee(formatRupiah(95000))   // total klaim Budi (menunggu + siap)
            ->assertDontSee(formatRupiah(99000)); // yang ditolak tidak dihitung

        $this->su()->get(route('reimburse-admin.teknisi.show', self::BUDI))->assertOk()
            ->assertSee('Menunggu persetujuan')->assertSee('Siap dicairkan')->assertSee('Riwayat')
            ->assertSee(formatRupiah(65000))->assertSee(formatRupiah(30000))
            ->assertSee('Rekening belum diisi teknisi')
            ->assertSee('name="kembali" value="teknisi"', false);

        $this->su()->get(route('reimburse-admin.teknisi.show', 99999))->assertNotFound();
    }

    public function test_setujui_sekaligus_dengan_nominal_disesuaikan(): void
    {
        $a = $this->klaim(self::BUDI, 25000);
        $b = $this->klaim(self::BUDI, 40000);
        $c = $this->klaim(self::BUDI, 50000);
        $milikAni = $this->klaim(self::ANI, 10000);

        $this->su()->from(route('reimburse-admin.teknisi.show', self::BUDI))
            ->post(route('reimburse-admin.teknisi.putuskan', self::BUDI), [
                'aksi' => 'setujui',
                'ids' => [$a->id, $b->id, $milikAni->id], // milik teknisi lain diabaikan
                'nominal' => [$a->id => 25000, $b->id => 35000],
            ])->assertRedirect(route('reimburse-admin.teknisi.show', self::BUDI))->assertSessionHas('success');

        $this->assertSame(['disetujui', 25000.0], [$a->fresh()->status, (float) $a->fresh()->nominal_disetujui]);
        $this->assertSame(['disetujui', 35000.0], [$b->fresh()->status, (float) $b->fresh()->nominal_disetujui]);
        $this->assertSame('diajukan', $c->fresh()->status);
        $this->assertSame('diajukan', $milikAni->fresh()->status);
        $this->assertSame('Disetujui Rp35.000.', ReimburseKomentar::where('reimburse_id', $b->id)->value('isi'));
        $this->assertStringContainsString('2 pengajuan disetujui', session('success'));
        $this->assertStringContainsString('1 pengajuan dilewati', session('success'));
    }

    public function test_tolak_sekaligus_wajib_alasan_dan_satu_notifikasi(): void
    {
        $this->palsukanApi(['/api/get-user/' . self::BUDI => ['id' => self::BUDI, 'name' => 'Budi Teknisi', 'role' => 'staff', 'id_telegram' => '777']]);
        $a = $this->klaim(self::BUDI, 25000);
        $b = $this->klaim(self::BUDI, 40000);

        $this->su()->post(route('reimburse-admin.teknisi.putuskan', self::BUDI), ['aksi' => 'tolak', 'ids' => [$a->id, $b->id]])
            ->assertSessionHasErrors('catatan_admin');
        $this->assertSame('diajukan', $a->fresh()->status);

        Bus::fake();
        $this->su()->post(route('reimburse-admin.teknisi.putuskan', self::BUDI), ['aksi' => 'tolak', 'ids' => [$a->id, $b->id], 'catatan_admin' => 'Struk buram'])
            ->assertSessionHas('success');
        foreach ([$a, $b] as $r) {
            $this->assertSame(['ditolak', 'Struk buram', null], [$r->fresh()->status, $r->fresh()->catatan_admin, $r->fresh()->nominal_disetujui]);
            $this->assertSame('Ditolak. Alasan: Struk buram', ReimburseKomentar::where('reimburse_id', $r->id)->value('isi'));
        }
        Bus::assertDispatchedTimes(SendTelegramNotification::class, 1);
        Bus::assertDispatched(SendTelegramNotification::class, fn ($job) => str_contains(json_encode((array) $job, JSON_UNESCAPED_UNICODE), '2 pengajuan ditolak'));

        // yang sudah diproses tidak diproses ulang
        $this->su()->post(route('reimburse-admin.teknisi.putuskan', self::BUDI), ['aksi' => 'setujui', 'ids' => [$a->id]])->assertSessionHas('error');
        $this->assertSame('ditolak', $a->fresh()->status);
    }

    public function test_cairkan_semua_dari_halaman_teknisi_kembali_ke_detail(): void
    {
        RekeningUser::create(['user_id' => self::BUDI, 'nama_bank' => 'BRI', 'nomor_rekening' => '001201000128812', 'atas_nama' => 'Budi', 'diubah_at' => now()->subWeek()]);
        $a = $this->klaim(self::BUDI, 25000, 'disetujui');
        $b = $this->klaim(self::BUDI, 40000, 'disetujui');
        $menunggu = $this->klaim(self::BUDI, 10000);

        $this->su()->post(route('pencairan-reimburse.cairkan'), [
            'user_id' => self::BUDI, 'periode' => now()->format('Y-m'), 'reimburse_ids' => [$a->id, $b->id],
            'metode' => 'transfer', 'kembali' => 'teknisi', 'tanggal_bayar' => now()->toDateString(),
            'rekening_sumber_id' => \App\Models\RekeningBank::create(['nama_bank' => 'BCA', 'nomor_rekening' => '123', 'atas_nama' => 'PT Uji', 'aktif' => true])->id,
        ])->assertRedirect(route('reimburse-admin.teknisi.show', self::BUDI))->assertSessionHas('success');

        $p = PencairanReimburse::firstOrFail();
        $this->assertSame([2, 65000.0], [(int) $p->jumlah_reimburse, (float) $p->total]);
        $this->assertSame('dicairkan', $a->fresh()->status);
        $this->assertSame('diajukan', $menunggu->fresh()->status);

        $this->su()->get(route('reimburse-admin.teknisi.show', self::BUDI))->assertOk()
            ->assertSee('Belum ada klaim yang disetujui dan belum dicairkan')->assertSee('Dicairkan');
    }

    public function test_hanya_admin_berizin_reimburse(): void
    {
        $a = $this->klaim(self::BUDI, 25000);
        $this->masuk(self::BUDI, 'staff')->get(route('reimburse-admin.teknisi'))->assertRedirect();
        $this->assertContains($this->masuk(self::BUDI, 'staff')->post(route('reimburse-admin.teknisi.putuskan', self::BUDI), ['aksi' => 'setujui', 'ids' => [$a->id]])->status(), [302, 403]);
        $this->masuk(7, 'kepala_teknisi')->get(route('reimburse-admin.teknisi.show', self::BUDI))->assertRedirect();
        $this->assertSame('diajukan', $a->fresh()->status);
        $this->masuk(8, 'gm')->get(route('reimburse-admin.teknisi'))->assertOk();
    }

    public function test_notifikasi_reimburse_yang_dihapus_tetap_bisa_dibuka_dengan_keterangan(): void
    {
        $ada = $this->klaim(self::BUDI, 30000);
        $hapus = $this->klaim(self::BUDI, 25000);

        // pengajuan yang masih ada: admin ke klaim teknisinya, pemilik ke Reimburse BBM, orang lain ditolak
        $this->su()->get(route('notifikasi.reimburse', $ada->id))->assertRedirect(route('reimburse-admin.teknisi.show', self::BUDI));
        $this->masuk(self::BUDI, 'staff', 'Budi Teknisi')->get(route('notifikasi.reimburse', $ada->id))->assertRedirect(route('reimburse-saya.index'));
        $this->masuk(self::ANI, 'staff', 'Ani Teknisi')->get(route('notifikasi.reimburse', $ada->id))->assertRedirect(route('notifikasi.pusat'))->assertSessionHas('error');

        // pemilik menghapus -> jejak tersimpan
        $this->masuk(self::BUDI, 'staff', 'Budi Teknisi')->delete(route('reimburse-saya.destroy', $hapus->id))->assertSessionHas('success');
        $this->assertDatabaseMissing('reimburse', ['id' => $hapus->id]);
        $this->assertDatabaseHas('reimburse_terhapus', ['reimburse_id' => $hapus->id, 'user_id' => self::BUDI, 'dihapus_oleh' => self::BUDI, 'dihapus_nama' => 'Budi Teknisi']);

        // notifikasi lama tetap bisa dibuka, dengan keterangan siapa yang menghapus
        $this->su()->get(route('notifikasi.reimburse', $hapus->id))
            ->assertRedirect(route('reimburse-admin.teknisi'))
            ->assertSessionHas('warning', fn ($p) => str_contains($p, 'sudah dihapus oleh Budi Teknisi') && str_contains($p, formatRupiah(25000)));
        $this->su()->followingRedirects()->get(route('notifikasi.reimburse', $hapus->id))->assertOk()->assertSee('sudah dihapus oleh Budi Teknisi');
        $this->masuk(self::BUDI, 'staff', 'Budi Teknisi')->get(route('notifikasi.reimburse', $hapus->id))
            ->assertRedirect(route('reimburse-saya.index'))
            ->assertSessionHas('warning', fn ($p) => str_contains($p, 'sudah dihapus oleh Anda'));

        // id yang tidak pernah tercatat: tetap diterangkan, bukan halaman kosong
        $this->su()->get(route('notifikasi.reimburse', 999999))->assertSessionHas('warning', fn ($p) => str_contains($p, 'sudah dihapus'));
    }
}

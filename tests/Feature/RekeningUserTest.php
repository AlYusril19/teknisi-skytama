<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramNotification;
use App\Models\Reimburse;
use App\Models\RekeningUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Integrasi finance tahap 3: rekening pencairan reimburse diisi sendiri di profil (tab Rekening).
 * Nomor terenkripsi di database, disamarkan di audit log, perubahan diberitahukan ke pemilik akun.
 */
class RekeningUserTest extends TestCase
{
    use RefreshDatabase;

    private const TEKNISI = 501;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
    }

    private function teknisi(): static
    {
        return $this->masuk(self::TEKNISI, 'staff', 'Budi Teknisi');
    }

    private function simpan(array $isi = [])
    {
        return $this->teknisi()->from(route('teknisi.create') . '?menu=rekening')->put(route('profil.rekening'), $isi + [
            'nama_bank' => 'BRI', 'nomor_rekening' => '0012-01-000123-30-5', 'atas_nama' => 'Budi Santoso',
        ]);
    }

    private function reimburseDisetujui(): void
    {
        Reimburse::create(['laporan_id' => null, 'user_id' => self::TEKNISI, 'jenis' => 'bbm', 'nominal' => 50000,
            'status' => 'disetujui', 'nominal_disetujui' => 50000, 'diproses_pada' => now()]);
    }

    public function test_teknisi_mengisi_rekening_terenkripsi_dan_tercatat(): void
    {
        $this->teknisi()->get(route('teknisi.create') . '?menu=rekening')->assertOk()
            ->assertSee('Rekening Pencairan')->assertSee('menu=rekening', false);
        $this->assertMatchesRegularExpression('#</i> Rekening\s*<span class="badge bg-primary ms-2">New#', $this->teknisi()->get(route('teknisi.create') . '?menu=rekening')->getContent());

        $this->simpan(['nomor_rekening' => 'abc'])->assertSessionHasErrors('nomor_rekening');
        $this->simpan(['nama_bank' => ''])->assertSessionHasErrors('nama_bank');
        $this->assertSame(0, RekeningUser::count());

        $this->simpan()->assertRedirect(route('teknisi.create') . '?menu=rekening')->assertSessionHas('success');
        $r = RekeningUser::firstOrFail();
        $this->assertSame(['BRI', '001201000123305', 'Budi Santoso'], [$r->nama_bank, $r->nomor_rekening, $r->atas_nama]);
        $this->assertNotNull($r->diubah_at);
        // tersimpan terenkripsi, tidak polos
        $mentah = DB::table('rekening_user')->value('nomor_rekening');
        $this->assertStringNotContainsString('001201000123305', $mentah);
        $this->assertSame('BRI ****3305 a.n. Budi Santoso', $r->label());
        $this->assertArrayNotHasKey('nomor_rekening', $r->toArray());

        // halaman menampilkan nomor lengkap untuk pemiliknya, tanda New hilang
        $html = $this->teknisi()->get(route('teknisi.create') . '?menu=rekening')->assertOk()->assertSee('001201000123305')->getContent();
        $this->assertDoesNotMatchRegularExpression('#</i> Rekening\s*<span class="badge#', $html);

        $audit = DB::table('audit_log')->where('aksi', 'rekening_user.isi')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('001201000123305', $audit->ringkasan . $audit->sesudah);
        $this->assertStringContainsString('****3305', $audit->sesudah);
        // pemberitahuan ke Telegram pemilik akun (palsu: id_telegram tg501)
        Bus::assertDispatched(SendTelegramNotification::class, fn ($job) => str_contains(json_encode((array) $job), 'Rekening Anda disimpan'));
    }

    public function test_ubah_rekening_dicatat_dengan_nilai_lama_tersamar(): void
    {
        $this->simpan()->assertSessionHas('success');
        $this->simpan(['nama_bank' => 'DANA', 'nomor_rekening' => '0812 3456 7890', 'atas_nama' => 'Budi'])->assertSessionHas('success');
        $this->assertSame(1, RekeningUser::count());
        $r = RekeningUser::firstOrFail();
        $this->assertSame(['DANA', '081234567890'], [$r->nama_bank, $r->nomor_rekening]);

        $audit = DB::table('audit_log')->where('aksi', 'rekening_user.ubah')->first();
        $this->assertSame(['nama_bank' => 'BRI', 'nomor_rekening' => '****3305', 'atas_nama' => 'Budi Santoso'], json_decode($audit->sebelum, true));
        $this->assertSame('****7890', json_decode($audit->sesudah, true)['nomor_rekening']);
        Bus::assertDispatched(SendTelegramNotification::class, fn ($job) => str_contains(json_encode((array) $job), 'Rekening Anda diubah'));

        // simpan tanpa perubahan: tidak menambah audit
        $this->simpan(['nama_bank' => 'DANA', 'nomor_rekening' => '081234567890', 'atas_nama' => 'Budi'])->assertSessionHas('success', 'Tidak ada perubahan rekening.');
        $this->assertSame(2, DB::table('audit_log')->where('aksi', 'like', 'rekening_user.%')->count());
        $this->assertTrue($r->baruDiubah());
    }

    public function test_admin_bisa_mengisi_mitra_tidak(): void
    {
        $this->masuk(1, 'superadmin')->get(route('admin.create') . '?menu=rekening')->assertOk()->assertSee('Rekening Pencairan');
        $this->masuk(1, 'superadmin')->put(route('profil.rekening'), ['nama_bank' => 'BCA', 'nomor_rekening' => '1234567890', 'atas_nama' => 'Admin'])
            ->assertRedirect(route('admin.create') . '?menu=rekening');
        $this->assertSame(1, RekeningUser::where('user_id', 1)->count());

        $this->masuk(700, 'mitra')->put(route('profil.rekening'), ['nama_bank' => 'BCA', 'nomor_rekening' => '1234567890', 'atas_nama' => 'Mitra'])
            ->assertForbidden();
        $this->masuk(700, 'mitra')->get(route('mitra.create') . '?menu=account')->assertOk()->assertDontSee('menu=rekening', false);
        $this->assertSame(0, RekeningUser::where('user_id', 700)->count());
    }

    public function test_pengingat_bila_reimburse_disetujui_tapi_rekening_kosong(): void
    {
        $this->assertFalse(RekeningUser::perluDiisi(self::TEKNISI));
        $this->reimburseDisetujui();
        $this->assertTrue(RekeningUser::perluDiisi(self::TEKNISI));
        $this->teknisi()->get(route('reimburse-saya.index'))->assertOk()->assertSee('rekening pencairan belum diisi');

        $this->artisan('finance:ingat-rekening', ['--coba' => true])->expectsOutput('1 user belum mengisi rekening.')->assertSuccessful();
        Bus::assertNotDispatched(SendTelegramNotification::class);
        $this->artisan('finance:ingat-rekening')->assertSuccessful();
        Bus::assertDispatched(SendTelegramNotification::class, fn ($job) => str_contains(json_encode((array) $job), 'rekening pencairan belum diisi'));

        $this->simpan();
        $this->assertFalse(RekeningUser::perluDiisi(self::TEKNISI));
        $this->teknisi()->get(route('reimburse-saya.index'))->assertOk()->assertDontSee('rekening pencairan belum diisi');
    }
}

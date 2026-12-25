<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramNotification;
use App\Models\PencairanReimburse;
use App\Models\Reimburse;
use App\Models\RekeningUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Integrasi finance tahap 4: pencairan reimburse akhir bulan.
 * Draf per teknisi dari reimburse disetujui yang belum dicairkan; tandai dicairkan / sudah dibayar; batalkan (baris tetap ada).
 */
class PencairanReimburseTest extends TestCase
{
    use RefreshDatabase;

    private const BUDI = 501;
    private const ANI = 502;

    private int $rekSumber;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->palsukanApi();
        $this->rekSumber = \App\Models\RekeningBank::create(['nama_bank' => 'BCA', 'nomor_rekening' => '123', 'atas_nama' => 'PT Uji', 'aktif' => true])->id;
    }

    private function su(): static
    {
        return $this->masuk(1, 'superadmin', 'Super');
    }

    private function reimburse(int $user, float $nominal, string $status = 'disetujui', ?float $disetujui = null): Reimburse
    {
        return Reimburse::create(['laporan_id' => null, 'user_id' => (string) $user, 'jenis' => 'bbm', 'nominal' => $nominal,
            'tanggal_beli' => now()->toDateString(), 'status' => $status,
            'nominal_disetujui' => $status === 'diajukan' ? null : ($disetujui ?? $nominal), 'diproses_pada' => now()]);
    }

    private function rekening(int $user): RekeningUser
    {
        return RekeningUser::create(['user_id' => $user, 'nama_bank' => 'BRI', 'nomor_rekening' => '001201000128812', 'atas_nama' => 'Budi', 'diubah_at' => now()->subWeek()]);
    }

    private function cairkan(int $user, array $isi = [])
    {
        $ids = Reimburse::where('user_id', (string) $user)->where('status', 'disetujui')->whereNull('pencairan_id')->pluck('id')->all();

        return $this->su()->from(route('pencairan-reimburse.index'))->post(route('pencairan-reimburse.cairkan'), $isi + [
            'user_id' => $user, 'periode' => '2026-12', 'reimburse_ids' => $ids, 'metode' => 'transfer',
            'rekening_sumber_id' => $this->rekSumber, 'kas_id' => 1, 'tanggal_bayar' => now()->toDateString(),
        ]);
    }

    public function test_draf_per_teknisi_dan_tandai_dicairkan(): void
    {
        $rek = $this->rekening(self::BUDI);
        $a = $this->reimburse(self::BUDI, 150000);
        $b = $this->reimburse(self::BUDI, 300000, 'disetujui', 275000);
        $this->reimburse(self::BUDI, 99000, 'diajukan');
        $this->reimburse(self::ANI, 50000);

        $this->su()->get(route('pencairan-reimburse.index', ['periode' => '2026-12']))->assertOk()
            ->assertSee('Siap dicairkan')->assertSee(formatRupiah(425000))->assertSee('001201000128812')
            ->assertSee('Rekening belum diisi teknisi'); // Ani tanpa rekening

        $this->cairkan(self::BUDI, ['nomor_referensi' => 'TRF123', 'waktu_transfer' => now()->subHour()->format('Y-m-d\TH:i'),
            'bukti' => UploadedFile::fake()->image('bukti.jpg')])->assertSessionHas('success');

        $p = PencairanReimburse::firstOrFail();
        $this->assertSame(['2026-12', self::BUDI, 2, 425000.0, 'transfer', 'dicairkan', 'BRI', '001201000128812', 'TRF123'],
            [$p->periode, (int) $p->user_id, (int) $p->jumlah_reimburse, (float) $p->total, $p->metode, $p->status, $p->bank_tujuan, $p->rekening_tujuan, $p->nomor_referensi]);
        $this->assertStringNotContainsString('001201000128812', DB::table('pencairan_reimburse')->value('rekening_tujuan'));
        $this->assertSame([$a->id, $b->id], collect($p->rincian)->pluck('reimburse_id')->all());
        Storage::disk('local')->assertExists($p->bukti_transfer);
        $this->assertSame(['dicairkan', $p->id], [$a->fresh()->status, (int) $a->fresh()->pencairan_id]);
        $this->assertSame('dicairkan', $b->fresh()->status);

        // salinan rekening tidak ikut berubah bila profil diubah
        $rek->update(['nomor_rekening' => '999999999']);
        $this->assertSame('001201000128812', $p->fresh()->rekening_tujuan);

        $this->assertSame(1, DB::table('audit_log')->where('aksi', 'pencairan_reimburse.cairkan')->count());
        Bus::assertDispatched(SendTelegramNotification::class, fn ($job) => str_contains(json_encode((array) $job, JSON_UNESCAPED_UNICODE), 'sudah ditransfer ke BRI ****8812'));

        // reimburse yang dicairkan terkunci: admin tidak bisa membatalkan keputusan, teknisi tidak bisa menghapus
        $this->su()->put(route('reimburse-admin.update', $a->id), ['aksi' => 'batal'])->assertSessionHas('error');
        $this->assertSame('dicairkan', $a->fresh()->status);
        $this->masuk(self::BUDI, 'staff')->delete(route('reimburse-saya.destroy', $a->id))->assertSessionHas('error');
        $this->assertNotNull($a->fresh());
        $this->masuk(self::BUDI, 'staff')->get(route('reimburse-saya.index'))->assertOk()->assertSee('Dicairkan')->assertSee('BRI ****8812');

        // draf tinggal Ani; reimburse Budi yang disetujui terlambat masuk draf berikutnya
        $this->reimburse(self::BUDI, 20000);
        $this->su()->get(route('pencairan-reimburse.index', ['periode' => '2026-12']))->assertOk()
            ->assertSee(formatRupiah(20000))->assertSee('Pencairan Desember 2026');
    }

    public function test_transfer_butuh_rekening_dan_draf_yang_berubah_ditolak(): void
    {
        $this->reimburse(self::ANI, 50000);
        $this->cairkan(self::ANI)->assertSessionHas('error');
        $this->assertSame(0, PencairanReimburse::count());

        // tunai boleh tanpa rekening
        $this->cairkan(self::ANI, ['metode' => 'tunai'])->assertSessionHas('success');
        $this->assertSame(['tunai', null], [PencairanReimburse::first()->metode, PencairanReimburse::first()->bank_tujuan]);

        // admin membuka halaman, lalu ada reimburse baru disetujui sebelum tombol ditekan
        $this->rekening(self::BUDI);
        $lama = $this->reimburse(self::BUDI, 10000);
        $this->reimburse(self::BUDI, 30000);
        $this->su()->post(route('pencairan-reimburse.cairkan'), ['user_id' => self::BUDI, 'periode' => '2026-12', 'reimburse_ids' => [$lama->id], 'metode' => 'transfer',
            'rekening_sumber_id' => $this->rekSumber, 'tanggal_bayar' => now()->toDateString()])
            ->assertSessionHas('error');
        $this->assertSame('disetujui', $lama->fresh()->status);

        // sudah dibayar sebelumnya: wajib catatan, tanpa notifikasi
        $this->cairkan(self::BUDI, ['metode' => 'sudah_dibayar'])->assertSessionHasErrors('catatan');
        Bus::fake();
        $this->cairkan(self::BUDI, ['metode' => 'sudah_dibayar', 'catatan' => 'dibayar tunai 30 Nov'])->assertSessionHas('success');
        $this->assertSame('dicairkan', $lama->fresh()->status);
        Bus::assertNotDispatched(SendTelegramNotification::class);
    }

    public function test_batalkan_pencairan_mengembalikan_reimburse_ke_draf(): void
    {
        $this->rekening(self::BUDI);
        $r = $this->reimburse(self::BUDI, 150000);
        $this->cairkan(self::BUDI)->assertSessionHas('success');
        $p = PencairanReimburse::firstOrFail();

        $this->su()->post(route('pencairan-reimburse.batal', $p->id), [])->assertSessionHasErrors('alasan_batal');
        $this->su()->post(route('pencairan-reimburse.batal', $p->id), ['alasan_batal' => 'salah rekening'])->assertSessionHas('success');

        $p = $p->fresh();
        $this->assertSame(['dibatalkan', 'salah rekening', 1], [$p->status, $p->alasan_batal, (int) $p->dibatalkan_oleh]);
        $this->assertSame(['disetujui', null], [$r->fresh()->status, $r->fresh()->pencairan_id]);
        $this->assertSame(1, PencairanReimburse::count()); // baris tetap ada
        $this->su()->post(route('pencairan-reimburse.batal', $p->id), ['alasan_batal' => 'lagi'])->assertSessionHas('error');
        $this->assertSame(1, DB::table('audit_log')->where('aksi', 'pencairan_reimburse.batal')->count());

        // bisa dicairkan ulang
        $this->cairkan(self::BUDI)->assertSessionHas('success');
        $this->assertSame('dicairkan', $r->fresh()->status);
        $this->su()->get(route('pencairan-reimburse.index', ['periode' => '2026-12']))->assertOk()->assertSee('salah rekening');
    }

    public function test_hanya_admin_berizin_reimburse(): void
    {
        $this->masuk(self::BUDI, 'staff')->get(route('pencairan-reimburse.index'))->assertRedirect();
        $this->masuk(3, 'kepala_teknisi')->get(route('pencairan-reimburse.index'))->assertRedirect();
        $this->masuk(2, 'admin')->get(route('pencairan-reimburse.index'))->assertOk();
    }
}

<?php

namespace Tests\Feature;

use App\Models\PengajuanGaji;
use App\Services\NotifikasiService;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Perubahan gaji oleh admin menunggu superadmin / owner (saklar gaji_perlu_persetujuan). */
class PersetujuanGajiTest extends TestCase
{
    use RefreshDatabase;

    private int $item;

    private int $baris;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi(['/api/get-teknisi/' => Http::response([['id' => 501, 'name' => 'Teknisi Ani', 'role' => 'staff']]), '/api/get-helper/' => Http::response([])]);
        // owner ditetapkan di web ini (peran_user), role Gudang-nya tetap admin
        foreach ([[1, 'superadmin', 'Super'], [2, 'admin', 'Admin Andi'], [3, 'admin', 'Admin Budi'], [4, 'admin', 'Pak Owner'], [501, 'staff', 'Teknisi Ani']] as [$id, $role, $nama]) {
            DB::table('users')->insert(['id' => $id, 'name' => $nama, 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role,
                'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('peran_user')->insert(['user_id' => 4, 'peran_kode' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        $admin = DB::table('peran')->where('kode', 'admin')->first();
        DB::table('peran')->where('kode', 'admin')->update(['izin' => json_encode([...json_decode($admin->izin, true), 'gaji', 'pengaturan_tagihan'])]);

        $this->item = DB::table('item_gaji')->insertGetId(['nama' => 'Gaji Pokok', 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => 1]);
        $this->baris = DB::table('gaji_detail_default')->insertGetId(['teknisi_id' => 501, 'item_gaji_id' => $this->item, 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => 1]);
        PengaturanTagihan::simpan(['gaji_perlu_persetujuan' => '1']);
    }

    protected function tearDown(): void
    {
        PengaturanTagihan::resetCache();
        parent::tearDown();
    }

    private function admin(int $id = 2): static
    {
        return $this->masuk($id, 'admin', $id === 2 ? 'Admin Andi' : 'Admin Budi');
    }

    private function owner(): static
    {
        return $this->masuk(4, 'owner', 'Pak Owner');
    }

    private function nominal(): ?int
    {
        return DB::table('gaji_detail_default')->where('id', $this->baris)->value('jumlah');
    }

    private function ajukan(int $jumlah = 3000000)
    {
        return $this->admin()->put("/gaji-default/{$this->baris}", ['jumlah' => $jumlah, 'aktif' => 1, 'alasan' => 'naik golongan']);
    }

    public function test_perubahan_admin_menunggu_lalu_berlaku_setelah_owner_setuju(): void
    {
        $this->admin()->put("/gaji-default/{$this->baris}", ['jumlah' => 3000000, 'aktif' => 1])->assertSessionHas('error', fn ($p) => str_contains($p, 'Alasan wajib'));
        $this->assertSame(0, PengajuanGaji::count());

        $this->ajukan()->assertSessionHas('success', fn ($p) => str_contains($p, 'diajukan'));
        $this->assertSame(2080000, $this->nominal(), 'gaji lama tetap berlaku');
        $p = PengajuanGaji::firstOrFail();
        $this->assertSame('menunggu', $p->status);

        // superadmin & owner dikabari, tanpa nominal
        $notif = DB::table('notifikasi')->get();
        $this->assertEqualsCanonicalizing([1, 4], $notif->pluck('user_id')->map(fn ($i) => (int) $i)->all());
        $this->assertStringNotContainsString('3.000.000', $notif->pluck('isi')->implode(' '));
        $this->assertStringContainsString('#pengajuan-' . $p->id, $notif[0]->url);

        // admin melihat, tidak bisa memutuskan, tidak bisa mengajukan dobel
        $this->get('/gaji-default')->assertOk()->assertSee('Tarik pengajuan')->assertDontSee(route('pengajuan-gaji.setujui', $p->id));
        $this->post(route('pengajuan-gaji.setujui', $p->id))->assertForbidden();
        $this->post(route('pengajuan-gaji.tolak', $p->id), ['catatan' => 'x'])->assertForbidden();
        $this->ajukan(4000000)->assertSessionHas('error', fn ($m) => str_contains($m, 'menunggu persetujuan'));
        $this->post(route('gaji-default.kosongkan', 501), ['alasan' => 'x'])->assertSessionHas('error');
        $this->admin(3)->post(route('pengajuan-gaji.tarik', $p->id))->assertSessionHas('error');

        $this->owner()->get('/gaji-default/501')->assertOk()->assertSee('Rp 3.000.000')->assertSee('naik golongan')->assertSee(route('pengajuan-gaji.setujui', $p->id));
        $this->assertContains('Persetujuan gaji', array_column(NotifikasiService::ringkasan()['items'], 'title'));
        $this->get(route('beranda-kerja'))->assertOk()->assertSee('Perubahan gaji perlu persetujuan');

        $this->post(route('pengajuan-gaji.setujui', $p->id))->assertSessionHas('success');
        $this->assertSame(3000000, $this->nominal());
        $this->assertSame(['disetujui', 4], [$p->fresh()->status, (int) $p->fresh()->diputus_oleh]);
        $this->assertSame(1, DB::table('notifikasi')->where('user_id', 2)->count());
        $this->post(route('pengajuan-gaji.setujui', $p->id))->assertSessionHas('error');
        // nominal gaji tidak bocor lewat audit log (bisa dibaca tanpa izin gaji)
        $audit = json_encode(DB::table('audit_log')->where('aksi', 'like', 'gaji.%')->get());
        $this->assertStringContainsString('gaji.ubah', $audit);
        $this->assertStringNotContainsString('3000000', $audit);
        $this->assertStringNotContainsString('3.000.000', $audit);
        $this->get('/gaji-default')->assertSee('Riwayat perubahan gaji');
    }

    public function test_tolak_dan_tarik_tidak_mengubah_gaji(): void
    {
        $this->ajukan();
        $p = PengajuanGaji::firstOrFail();
        $this->masuk(1, 'superadmin', 'Super')->post(route('pengajuan-gaji.tolak', $p->id), ['catatan' => ''])->assertSessionHas('error');
        $this->post(route('pengajuan-gaji.tolak', $p->id), ['catatan' => 'belum waktunya'])->assertSessionHas('success');
        $this->assertSame('ditolak', $p->fresh()->status);

        $this->ajukan();
        $p = PengajuanGaji::latest('id')->first();
        $this->post(route('pengajuan-gaji.tarik', $p->id))->assertSessionHas('success');
        $this->assertSame('ditarik', $p->fresh()->status);
        $this->assertSame(2080000, $this->nominal());
    }

    public function test_tambah_hapus_dan_kosongkan_lewat_persetujuan(): void
    {
        $makan = DB::table('item_gaji')->insertGetId(['nama' => 'Uang Makan', 'jenis' => 'tambah', 'jumlah' => 500000, 'aktif' => 1]);
        $setujui = fn () => $this->masuk(1, 'superadmin', 'Super')->post(route('pengajuan-gaji.setujui', PengajuanGaji::latest('id')->value('id')))->assertSessionHas('success');

        $this->admin()->post('/gaji-default', ['teknisi_id' => 501, 'item_gaji_id' => $makan, 'jumlah' => 500000, 'aktif' => 1, 'alasan' => 'baru'])->assertSessionHas('success');
        $this->assertSame(1, DB::table('gaji_detail_default')->count());
        $this->delete("/item-gaji/$makan")->assertSessionHas('error', fn ($p) => str_contains($p, 'menunggu persetujuan'));
        $setujui();
        $this->assertSame(500000, (int) DB::table('gaji_detail_default')->where('item_gaji_id', $makan)->value('jumlah'));

        $id = DB::table('gaji_detail_default')->where('item_gaji_id', $makan)->value('id');
        $this->admin()->delete("/gaji-default/$id", ['alasan' => 'batal'])->assertSessionHas('success');
        $this->assertSame(2, DB::table('gaji_detail_default')->count());
        $setujui();
        $this->assertSame(1, DB::table('gaji_detail_default')->count());

        $this->admin()->post(route('gaji-default.kosongkan', 501), ['alasan' => 'pindah'])->assertSessionHas('success');
        $this->assertSame(1, DB::table('gaji_detail_default')->count());
        $this->get('/gaji-default/501')->assertOk()->assertSee('Kosongkan gaji Teknisi Ani');
        $setujui();
        $this->assertSame(0, DB::table('gaji_detail_default')->count());
    }

    public function test_pengajuan_usang_tidak_bisa_disetujui(): void
    {
        $this->ajukan();
        DB::table('gaji_detail_default')->where('id', $this->baris)->update(['jumlah' => 2500000]);
        $this->owner()->post(route('pengajuan-gaji.setujui', PengajuanGaji::value('id')))->assertSessionHas('error', fn ($p) => str_contains($p, 'sudah berubah'));
        $this->assertSame([2500000, 'menunggu'], [$this->nominal(), PengajuanGaji::value('status')]);
    }

    public function test_sifat_item_terpakai_perlu_persetujuan_nama_dan_status_tidak(): void
    {
        $isi = ['nama' => 'Gaji Dasar', 'jenis' => 'tambah', 'jumlah' => 2080000, 'aktif' => '0', 'dasar_tarif_jam' => '1', 'dasar_lembur' => '1', 'dasar_libur' => '1', 'transport_harian' => '0'];
        $this->admin()->put("/item-gaji/{$this->item}", $isi)->assertSessionHas('success', 'item gaji berhasil diedit');
        $this->assertSame(['Gaji Dasar', 0], [DB::table('item_gaji')->value('nama'), (int) DB::table('item_gaji')->value('aktif')]);

        $this->put("/item-gaji/{$this->item}", ['dasar_tarif_jam' => '0'] + $isi)->assertSessionHas('error');
        $this->put("/item-gaji/{$this->item}", ['dasar_tarif_jam' => '0', 'alasan' => 'uji'] + $isi)->assertSessionHas('success', fn ($p) => str_contains($p, 'diajukan'));
        $this->assertSame(1, (int) DB::table('item_gaji')->value('dasar_tarif_jam'));
        $this->owner()->get('/item-gaji')->assertOk()->assertSee('Dasar tarif jam kerja');
        $this->post(route('pengajuan-gaji.setujui', PengajuanGaji::where('status', 'menunggu')->value('id')))->assertSessionHas('success');
        $this->assertSame(0, (int) DB::table('item_gaji')->value('dasar_tarif_jam'));
    }

    public function test_superadmin_owner_dan_saklar_mati_langsung_berlaku(): void
    {
        $this->owner()->put("/gaji-default/{$this->baris}", ['jumlah' => 2100000, 'aktif' => 1])->assertSessionHas('success', 'Gaji berhasil diubah.');
        $this->assertSame(2100000, $this->nominal());
        $this->assertSame('disetujui', PengajuanGaji::value('status'), 'perubahan langsung tercatat di riwayat');

        PengaturanTagihan::simpan(['gaji_perlu_persetujuan' => '0']);
        $this->admin()->put("/gaji-default/{$this->baris}", ['jumlah' => 2200000, 'aktif' => 1])->assertSessionHas('success');
        $this->assertSame(2200000, $this->nominal());
        $this->assertSame('0', PengaturanTagihan::DEFAULTS['gaji_perlu_persetujuan'], 'bawaan = perilaku lama');
    }

    public function test_saklar_hanya_bisa_diubah_pemutus(): void
    {
        $kirim = ['pembagi_jam' => 208, 'durasi_shift_jam' => 9, 'markup_persen' => 0, 'toleransi_jarak_persen' => 5, 'menit_per_km_motor' => 1.56, 'menit_per_km_mobil' => 1.76,
            'bbm_per_km_motor' => 232, 'bbm_per_km_mobil' => 667, 'jam_normal_mulai' => '06:00', 'jam_normal_selesai' => '17:00',
            'lembur_tingkat' => [['mulai_jam' => 1, 'pengali' => 1.5]], 'libur_tingkat' => [['mulai_jam' => 1, 'pengali' => 2]], 'gaji_perlu_persetujuan' => '0'];
        $this->admin()->get(route('pengaturan-tagihan.index'))->assertOk()->assertDontSee('persetujuan-gaji');
        $this->put(route('pengaturan-tagihan.update'), $kirim)->assertSessionHas('success');
        $this->assertSame('1', PengaturanTagihan::get('gaji_perlu_persetujuan'));
        $this->owner()->get(route('pengaturan-tagihan.index'))->assertOk()->assertSee('persetujuan-gaji');
        $this->put(route('pengaturan-tagihan.update'), $kirim)->assertSessionHas('success');
        $this->assertSame('0', PengaturanTagihan::get('gaji_perlu_persetujuan'));
    }
}

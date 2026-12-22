<?php

namespace Tests\Feature;

use App\Models\Pengaturan;
use App\Models\Peran;
use App\Nms\AnalisisTitik;
use App\Nms\Models\Kejadian;
use App\Nms\Models\Perangkat;
use App\Nms\Models\Pppoe;
use App\Nms\Models\Titik;
use App\Nms\Models\TitikPelanggan;
use App\Nms\NotifikasiNms;
use App\Nms\PencatatKejadian;
use App\Nms\Pengumpul;
use App\Nms\Probe\PengujiPing;
use App\Nms\Putaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Peta pelanggan PPPoE per OLT → PON → ODC → ODP (docs/RANCANGAN-NMS-PETA-PELANGGAN.md). */
class NmsPelangganPetaTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, bool> ip => balas ping */
    public array $ping = [];

    /** state Billing per username */
    public array $state = [];

    public array $telegram = [];

    private Perangkat $router;

    protected function setUp(): void
    {
        parent::setUp();
        config(['nms.aktif' => true, 'nms.pppoe.aktif' => true, 'nms.titik.aktif' => true, 'nms.titik.min_pelanggan' => 2, 'nms.titik.putaran' => 2,
            'nms.ping_pelanggan.aktif' => false, 'nms.mikrotik.aktif' => false, 'nms.mitra.aktif' => false, 'nms.peta_live.aktif' => false,
            'nms.billing.key' => 'kunci-nms-ro', 'nms.telegram.bot_token' => null, 'services.billing.url' => 'http://billing.test']);
        $this->palsukanApi([
            'network/monitoring/clients' => fn () => Http::response(['data' => collect($this->state)->map(fn ($s, $u) => [
                'pppoe_username' => $u, 'state' => $s, 'package_name' => '10 Mbps', 'ppp_address' => null, 'customer' => ['code' => 'K-' . $u, 'name' => 'Pak ' . ucfirst($u), 'alias' => null],
            ])->values()->all(), 'meta' => ['last_page' => 1]]),
            'api.telegram.org' => function ($req) {
                $this->telegram[] = $req->data();

                return Http::response(['ok' => true]);
            },
        ]);
        $uji = $this;
        $this->app->instance(PengujiPing::class, new class($uji) implements PengujiPing {
            public function __construct(private $uji) {}

            public function ping(array $ip, ?int $jumlah = null, ?int $paralel = null): array
            {
                return collect($ip)->map(fn ($a) => ($this->uji->ping[$a] ?? false)
                    ? ['ok' => true, 'latensi_ms' => 1.5, 'loss_persen' => 0, 'error' => null]
                    : ['ok' => false, 'latensi_ms' => null, 'loss_persen' => 100, 'error' => 'timeout'])->all();
            }
        });
        $this->router = Perangkat::create(['nama' => 'Dist-A', 'jenis' => 'router_distribusi', 'ip' => '10.0.1.1', 'snmp_aktif' => true, 'status' => 'up']);
    }

    private function titik(string $jenis, string $nama, ?Titik $induk = null, array $lain = []): Titik
    {
        return Titik::create($lain + ['jenis' => $jenis, 'nama' => $nama, 'induk_id' => $induk?->id]);
    }

    /** Pasang pelanggan ke ODP + sesi PPPoE di router. [username => online] */
    private function pelanggan(Titik $odp, array $sesi): void
    {
        foreach ($sesi as $u => $online) {
            TitikPelanggan::create(['username' => $u, 'titik_id' => $odp->id]);
            Pppoe::create(['perangkat_id' => $this->router->id, 'username' => $u, 'online' => $online]);
            $this->state[$u] ??= $online ? 'online' : 'down';
        }
    }

    private function online(array $user, bool $online): void
    {
        Pppoe::whereIn('username', $user)->update(['online' => $online]);
    }

    private function putaran(string $waktu, bool $routerTerbaca = true): array
    {
        Cache::flush();
        $p = new Putaran(Carbon::parse($waktu));
        $p->dinamis = $routerTerbaca ? [$this->router->id => []] : [];

        return app(AnalisisTitik::class)->jalankan($p);
    }

    private function st(Titik $t): string
    {
        return $t->fresh()->status;
    }

    public function test_izin_saklar_dan_menu(): void
    {
        // dua sisi: router (nms.lihat / nms.kelola) dan pelanggan PPPoE (nms.pelanggan.lihat / nms.pelanggan.kelola)
        Peran::create(['kode' => 'noc', 'nama' => 'NOC', 'portal' => 'admin', 'izin' => ['nms.lihat']]);
        Peran::create(['kode' => 'cs', 'nama' => 'CS', 'portal' => 'admin', 'izin' => ['nms.pelanggan.lihat']]);
        Peran::create(['kode' => 'odp', 'nama' => 'Admin ODP', 'portal' => 'admin', 'izin' => ['nms.pelanggan.kelola']]);
        Peran::create(['kode' => 'jar', 'nama' => 'Admin router', 'portal' => 'admin', 'izin' => ['nms.kelola']]);
        $this->masuk(1, 'superadmin')->get(route('nms.peta-pelanggan'))->assertOk()->assertSee('Peta pelanggan')->assertSee('Kelola ODP');
        $this->masuk(1, 'superadmin')->get(route('nms.titik'))->assertOk()->assertSee('Kelola ODP &amp; pelanggan', false);

        // sisi router saja: tidak bisa membuka PPPoE / peta pelanggan / kelola ODP; ringkasan tanpa menu pelanggan
        $this->masuk(2, 'noc')->get(route('nms.index'))->assertOk()->assertDontSee(route('nms.peta-pelanggan'))->assertDontSee(route('nms.titik'));
        foreach (['nms.peta-pelanggan', 'nms.peta-pelanggan.data', 'nms.pppoe', 'nms.titik'] as $r) {
            $this->masuk(2, 'noc')->get(route($r))->assertRedirect();
        }
        $this->masuk(5, 'jar')->get(route('nms.kelola'))->assertOk();
        $this->masuk(5, 'jar')->get(route('nms.titik'))->assertRedirect();
        $this->assertContains($this->masuk(5, 'jar')->post(route('nms.titik.simpan'), ['jenis' => 'olt', 'nama' => 'X'])->status(), [302, 403]);

        // sisi pelanggan lihat: PPPoE & peta pelanggan (tanpa tombol kelola), tidak bisa sisi router / kelola ODP
        $this->masuk(3, 'cs')->get(route('nms.peta-pelanggan'))->assertOk()->assertDontSee(route('nms.titik'));
        $this->masuk(3, 'cs')->getJson(route('nms.peta-pelanggan.data'))->assertOk()->assertJsonPath('titik', []);
        $this->masuk(3, 'cs')->get(route('nms.pppoe'))->assertOk()->assertDontSee('href="' . route('nms.peta') . '"', false)->assertDontSee('href="' . route('nms.kelola') . '"', false);
        foreach (['nms.index', 'nms.peta', 'nms.riwayat', 'nms.kelola', 'nms.titik'] as $r) {
            $this->masuk(3, 'cs')->get(route($r))->assertRedirect();
        }
        $this->masuk(3, 'cs')->get(route('status-server.index'))->assertRedirect();

        // sisi pelanggan kelola: Kelola ODP + lihat pelanggan, tidak bisa kelola router
        $this->masuk(4, 'odp')->get(route('nms.titik'))->assertOk();
        $this->masuk(4, 'odp')->get(route('nms.peta-pelanggan'))->assertOk()->assertSee(route('nms.titik'));
        $this->masuk(4, 'odp')->post(route('nms.titik.simpan'), ['jenis' => 'olt', 'nama' => 'OLT-1'])->assertSessionHas('success');
        $this->masuk(4, 'odp')->get(route('nms.kelola'))->assertRedirect();
        $this->assertContains($this->masuk(4, 'odp')->post(route('nms.perangkat.simpan'), ['nama' => 'X', 'jenis' => 'acuan', 'ip' => '1.1.1.1'])->status(), [302, 403]);
        $this->assertSame(1, Titik::count());
        $this->masuk(6, 'operator')->get(route('nms.peta-pelanggan'))->assertRedirect();
        Titik::query()->delete();

        // saklar mati (bawaan) atau PPPoE mati = belum aktif, menu tersembunyi, analisis tidak jalan
        config(['nms.titik.aktif' => false]);
        $this->masuk(1, 'superadmin')->get(route('nms.peta-pelanggan'))->assertOk()->assertSee('Belum aktif')->assertSee('NMS_PETA_PELANGGAN');
        $this->masuk(1, 'superadmin')->getJson(route('nms.peta-pelanggan.data'))->assertNotFound();
        $this->masuk(1, 'superadmin')->get(route('nms.index'))->assertDontSee('Peta pelanggan');
        $this->assertSame([], $this->putaran('2026-12-21 10:00'));
        config(['nms.titik.aktif' => true, 'nms.pppoe.aktif' => false]);
        $this->masuk(1, 'superadmin')->get(route('nms.titik'))->assertOk()->assertSee('Belum aktif');
    }

    public function test_role_teknisi_bisa_diberi_izin_nms_lewat_menu_role(): void
    {
        $staff = Peran::updateOrCreate(['kode' => 'staff'], ['nama' => 'Staff (teknisi)', 'portal' => 'teknisi', 'izin' => [], 'sistem' => true]);
        // sebelum diberi izin: teknisi tidak bisa membuka NMS, menu tidak tampil
        $this->masuk(7, 'staff')->get(route('teknisi.index'))->assertDontSee('Monitoring Jaringan');
        $this->masuk(7, 'staff')->get(route('nms.pppoe'))->assertRedirect(route('teknisi.index'));

        // superadmin mencentang izin di role bawaan teknisi; izin admin lain & ganti portal diabaikan
        $this->masuk(1, 'superadmin')->get(route('peran.edit', $staff->id))->assertOk()->assertSee('Akses tambahan untuk teknisi')->assertSee('data-teknisi="1"', false);
        $this->masuk(1, 'superadmin')->put(route('peran.update', $staff->id), [
            'nama' => 'Staff (teknisi)', 'portal' => 'admin', 'izin' => ['nms.pelanggan.lihat', 'laporan.lihat', 'tiket'],
        ])->assertSessionHasNoErrors();
        $staff->refresh();
        $this->assertSame('teknisi', $staff->portal);
        $this->assertSame(['nms.pelanggan.lihat'], $staff->izin);
        $this->masuk(1, 'superadmin')->get(route('peran.index'))->assertSee('+ nms.pelanggan.lihat');

        // sesudah: menu Monitoring Jaringan di sidebar teknisi → Pelanggan PPPoE & peta pelanggan, tetap portal teknisi
        $this->masuk(7, 'staff')->get(route('teknisi.index'))->assertSee('Monitoring Jaringan')->assertSee(route('nms.pppoe'));
        $this->masuk(7, 'staff')->get(route('nms.pppoe'))->assertOk();
        $this->masuk(7, 'staff')->get(route('nms.peta-pelanggan'))->assertOk()->assertDontSee(route('nms.titik'));
        foreach (['nms.index', 'nms.peta', 'nms.kelola', 'nms.titik'] as $r) {
            $this->masuk(7, 'staff')->get(route($r))->assertRedirect();
        }
        $this->masuk(7, 'staff')->get(route('tiket.index'))->assertRedirect(); // izin admin tidak ikut
        $this->masuk(7, 'staff')->get(route('laporan.index'))->assertOk();               // portal teknisi tetap jalan

        // izin router & kelola ODP juga bisa; '*' tidak pernah berlaku di portal teknisi
        $staff->update(['izin' => ['nms.lihat', 'nms.pelanggan.kelola', '*']]);
        \App\Services\HakAkses::resetCache();
        $this->masuk(7, 'staff')->get(route('nms.index'))->assertOk();
        $this->masuk(7, 'staff')->get(route('nms.titik'))->assertOk();
        $this->masuk(7, 'staff')->post(route('nms.titik.simpan'), ['jenis' => 'olt', 'nama' => 'OLT-T'])->assertSessionHas('success');
        $this->masuk(7, 'staff')->get(route('nms.kelola'))->assertRedirect();
        $this->assertFalse(\App\Services\HakAkses::punya('gaji', 'staff'));
    }

    public function test_migrasi_izin_role_lama_tetap_punya_akses_pelanggan(): void
    {
        $noc = Peran::create(['kode' => 'noc', 'nama' => 'NOC', 'portal' => 'admin', 'izin' => ['nms.lihat', 'tiket']]);
        $jar = Peran::create(['kode' => 'jar', 'nama' => 'Jaringan', 'portal' => 'admin', 'izin' => ['nms.kelola']]);
        $lain = Peran::create(['kode' => 'cs', 'nama' => 'CS', 'portal' => 'admin', 'izin' => ['tiket']]);
        (require database_path('migrations/2027_01_12_100010_pisah_izin_nms_pelanggan.php'))->up();
        $this->assertSame(['nms.lihat', 'tiket', 'nms.pelanggan.lihat'], $noc->fresh()->izin);
        $this->assertSame(['nms.kelola', 'nms.pelanggan.lihat', 'nms.pelanggan.kelola'], $jar->fresh()->izin);
        $this->assertSame(['tiket'], $lain->fresh()->izin);
        (require database_path('migrations/2027_01_12_100010_pisah_izin_nms_pelanggan.php'))->up(); // aman dijalankan ulang
        $this->assertSame(['nms.kelola', 'nms.pelanggan.lihat', 'nms.pelanggan.kelola'], $jar->fresh()->izin);
    }

    public function test_keterangan_titik_berformat_dan_aman(): void
    {
        $ket = "Cek jalur:\n1. Tiang **PLN** depan masjid\n2. Box *dikunci*, kunci di ++pos ronda++\n\n- Pemilik: Pak RT\nbaris kedua\n<script>alert(1)</script>\n\n[x](javascript:alert(1)) ![g](http://contoh.test/a.png) [peta](https://maps.google.com/?q=1)\n\n"
            . str_repeat('panjang ', 100);
        $this->masuk(1, 'superadmin')->post(route('nms.titik.simpan'), ['jenis' => 'odp', 'nama' => 'ODP-K', 'keterangan' => $ket])->assertSessionHas('success');
        $t = Titik::firstWhere('nama', 'ODP-K');
        $this->assertSame(trim($ket), trim($t->keterangan)); // > 255 karakter tersimpan utuh (kolom TEXT)

        $html = $this->masuk(1, 'superadmin')->getJson(route('nms.peta-pelanggan.data'))->assertOk()->json('titik.0.keterangan_html');
        foreach (['<ol>', '<li>Tiang <strong>PLN</strong> depan masjid</li>', '<em>dikunci</em>', '<u>pos ronda</u>', '<ul>', "Pemilik: Pak RT<br>"] as $harus) {
            $this->assertStringContainsString($harus, $html);
        }
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('href="javascript', $html);
        $this->assertStringContainsString('<a target="_blank" rel="noopener nofollow" href="https://maps.google.com/?q=1">peta</a>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->masuk(1, 'superadmin')->get(route('nms.titik'))->assertOk()->assertSee('<strong>PLN</strong>', false)->assertSee('id="isi-keterangan"', false);

        $this->assertSame('', Titik::formatKeterangan(null));
        $this->masuk(1, 'superadmin')->post(route('nms.titik.simpan'), ['jenis' => 'odp', 'nama' => 'ODP-L', 'keterangan' => str_repeat('a', Titik::KETERANGAN_MAKS + 1)])
            ->assertSessionHasErrors('keterangan');
    }

    public function test_mode_edit_peta_line_induk_dan_ubah_data(): void
    {
        Peran::create(['kode' => 'cs', 'nama' => 'CS', 'portal' => 'admin', 'izin' => ['nms.pelanggan.lihat']]);
        $olt = $this->titik('olt', 'OLT-1');
        $odc = $this->titik('odc', 'ODC-1', $olt);
        $odc2 = $this->titik('odc', 'ODC-2', $olt);
        $odp = $this->titik('odp', 'ODP-1', $odc, ['keterangan' => 'lama', 'x' => 10, 'y' => 20]);
        $estafet = $this->titik('odp', 'ODP-2', $odp);

        // tombol & jalur simpan hanya untuk yang boleh kelola
        $this->masuk(1, 'superadmin')->get(route('nms.peta-pelanggan'))->assertOk()->assertSee('id="tombol-edit"', false)->assertSee('id="tpl-form-titik"', false);
        $this->masuk(3, 'cs')->get(route('nms.peta-pelanggan'))->assertOk()->assertDontSee('id="tombol-edit"', false)->assertDontSee('id="tpl-form-titik"', false);
        $this->assertContains($this->masuk(3, 'cs')->putJson(route('nms.titik.induk', $odp), ['induk_id' => $odc2->id])->status(), [302, 403]);
        $this->assertSame($odc->id, $odp->fresh()->induk_id);

        // line baru = pindah induk; kolom lain tidak berubah
        $a = $this->masuk(1, 'superadmin');
        $a->putJson(route('nms.titik.induk', $odp), ['induk_id' => $odc2->id])->assertOk()->assertJsonPath('pesan', 'ODP ODP-1 terhubung ke ODC ODC-2.');
        $this->assertSame([$odc2->id, 'lama', 10.0], [$odp->fresh()->induk_id, $odp->fresh()->keterangan, $odp->fresh()->x]);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'nms.titik.induk']);
        // melingkar, jenis salah, titik tidak ada, tanpa isian: ditolak dan tidak berubah
        $a->putJson(route('nms.titik.induk', $odp), ['induk_id' => $estafet->id])->assertStatus(422)->assertJsonPath('message', 'Induk tidak boleh titik ini sendiri atau turunannya.');
        $a->putJson(route('nms.titik.induk', $odc), ['induk_id' => $odp->id])->assertStatus(422);
        $a->putJson(route('nms.titik.induk', $odp), ['induk_id' => 99999])->assertStatus(422);
        $a->putJson(route('nms.titik.induk', $odp), [])->assertStatus(422);
        $this->assertSame($odc2->id, $odp->fresh()->induk_id);
        $a->putJson(route('nms.titik.induk', $odp), ['induk_id' => null])->assertOk();
        $this->assertNull($odp->fresh()->induk_id);

        // form di panel peta: JSON; aturan sama dengan Kelola ODP
        $isi = ['jenis' => 'odp', 'nama' => 'ODP-1 baru', 'induk_id' => $odc->id, 'kapasitas' => 8, 'lat' => -7.1, 'lng' => 112.1, 'alamat' => 'Gang 1', 'keterangan' => '**baru**', 'aktif' => 1];
        $a->putJson(route('nms.titik.ubah', $odp), $isi)->assertOk()->assertJsonPath('pesan', 'ODP ODP-1 baru disimpan.');
        $this->assertSame(['ODP-1 baru', $odc->id, 10.0, true], [$odp->fresh()->nama, $odp->fresh()->induk_id, $odp->fresh()->x, $odp->fresh()->aktif]);
        $a->putJson(route('nms.titik.ubah', $odp), ['nama' => 'ODP-2'] + $isi)->assertStatus(422)->assertJsonPath('message', 'ODP dengan nama ODP-2 sudah ada.');

        // tambah titik dari peta: JSON berisi id, posisi klik tersimpan; hapus (urungkan) juga JSON
        $r = $a->postJson(route('nms.titik.simpan'), ['jenis' => 'odp', 'nama' => 'ODP-3', 'induk_id' => $odp->id, 'x' => 120.5, 'y' => -30, 'aktif' => 1])->assertCreated()->assertJsonPath('pesan', 'ODP ODP-3 ditambahkan.');
        $baru = Titik::findOrFail($r->json('id'));
        $this->assertSame([$odp->id, 120.5, -30.0, true], [$baru->induk_id, $baru->x, $baru->y, $baru->aktif]);
        $a->postJson(route('nms.titik.simpan'), ['jenis' => 'odp', 'nama' => 'ODP-3'])->assertStatus(422)->assertJsonPath('message', 'ODP dengan nama ODP-3 sudah ada.');
        $a->postJson(route('nms.titik.simpan'), ['jenis' => 'odc', 'nama' => 'ODC-3', 'induk_id' => $odp->id])->assertStatus(422);
        $a->postJson(route('nms.titik.simpan'), ['jenis' => 'odp', 'nama' => 'ODP-4', 'x' => 5])->assertStatus(422);
        $a->deleteJson(route('nms.titik.hapus', $odp))->assertStatus(422); // masih punya cabang
        $a->deleteJson(route('nms.titik.hapus', $baru))->assertOk();
        $this->assertNull(Titik::find($baru->id));
        $this->assertContains($this->masuk(3, 'cs')->postJson(route('nms.titik.simpan'), ['jenis' => 'olt', 'nama' => 'OLT-X'])->status(), [302, 403]);
        $a = $this->masuk(1, 'superadmin');

        // induk nonaktif tidak tampil di peta, tapi tetap dikirim supaya form edit tidak menghapusnya
        $odc->update(['aktif' => false]);
        $t = collect($a->getJson(route('nms.peta-pelanggan.data'))->assertOk()->json('titik'))->firstWhere('id', $odp->id);
        $this->assertSame([null, $odc->id], [$t['induk_id'], $t['induk_asli']]);
    }

    public function test_warna_line_di_peta(): void
    {
        $odc = $this->titik('odc', 'ODC-1');
        $odp = $this->titik('odp', 'ODP-1', $odc);
        $url = route('nms.titik.warna', $odp);
        Peran::create(['kode' => 'cs', 'nama' => 'CS', 'portal' => 'admin', 'izin' => ['nms.pelanggan.lihat']]);
        $this->masuk(2, 'cs')->putJson($url, ['warna' => '#3b82f6'])->assertForbidden();

        $admin = $this->masuk(1, 'superadmin');
        $rev = $odp->fresh()->rev();
        $versi = $admin->getJson(route('nms.peta-pelanggan.data'))->assertJsonPath('titik.1.warna', null)->json('versi');
        $admin->putJson($url, ['warna' => '#3B82F6', 'dari' => null])->assertOk();
        $this->assertSame('#3b82f6', $odp->fresh()->warna);
        $data = $admin->getJson(route('nms.peta-pelanggan.data'))->assertJsonPath('titik.1.warna', '#3b82f6');
        $this->assertNotSame($versi, $data->json('versi')); // user lain ikut melihat
        $this->assertSame($rev, $odp->fresh()->rev()); // form titik yang sedang terbuka tidak dianggap konflik

        $admin->putJson($url, ['warna' => '#ffffff', 'dari' => null])->assertStatus(409); // sudah diganti user lain
        $admin->putJson($url, ['warna' => 'red;x'])->assertStatus(422);
        $admin->putJson($url, [])->assertStatus(422);
        $this->assertSame('#3b82f6', $odp->fresh()->warna);

        // simpan form titik tidak menghapus warna; null = kembali ke bawaan
        $admin->putJson(route('nms.titik.ubah', $odp), ['jenis' => 'odp', 'nama' => 'ODP-1B', 'induk_id' => $odc->id])->assertOk();
        $this->assertSame('#3b82f6', $odp->fresh()->warna);
        $admin->putJson($url, ['warna' => null, 'dari' => '#3b82f6'])->assertOk();
        $this->assertNull($odp->fresh()->warna);
    }

    public function test_warna_patokan_kabel_dipakai_bersama(): void
    {
        $odp = $this->titik('odp', 'ODP-1', $this->titik('odc', 'ODC-1'));
        $url = route('nms.titik.patokan');
        Peran::create(['kode' => 'cs', 'nama' => 'CS', 'portal' => 'admin', 'izin' => ['nms.pelanggan.lihat']]);
        $cs = $this->masuk(2, 'cs');
        $cs->postJson($url, ['warna' => '#112233', 'nama' => 'Core 1'])->assertForbidden();
        $cs->deleteJson($url, ['warna' => '#112233'])->assertForbidden();

        $admin = $this->masuk(1, 'superadmin');
        $isi = fn () => $admin->getJson(route('nms.peta-pelanggan.data'))->assertOk()->json('patokan_warna');
        $this->assertSame([], $isi());
        $admin->postJson($url, ['warna' => '#AABBCC', 'nama' => ' Core 1 '])->assertOk();
        $admin->postJson($url, ['warna' => '#112233', 'nama' => 'Core 2'])->assertOk();
        $this->assertSame([['warna' => '#aabbcc', 'nama' => 'Core 1'], ['warna' => '#112233', 'nama' => 'Core 2']], $isi());

        $admin->postJson($url, ['warna' => '#445566', 'nama' => 'core 1'])->assertStatus(422); // nama kembar
        $admin->postJson($url, ['warna' => 'red;x', 'nama' => 'X'])->assertStatus(422);
        $admin->postJson($url, ['warna' => '#445566', 'nama' => ''])->assertStatus(422);
        $admin->postJson($url, ['warna' => '#aabbcc', 'nama' => 'Feeder'])->assertOk(); // warna sama = ganti nama
        $this->assertSame(['Feeder', 'Core 2'], array_column($isi(), 'nama'));

        // dihapus dari patokan: line yang memakainya tetap
        $admin->putJson(route('nms.titik.warna', $odp), ['warna' => '#aabbcc'])->assertOk();
        $admin->deleteJson($url, ['warna' => '#AABBCC'])->assertOk();
        $this->assertSame([['warna' => '#112233', 'nama' => 'Core 2']], $isi());
        $this->assertSame('#aabbcc', $odp->fresh()->warna);
        $this->masuk(2, 'cs')->getJson(route('nms.peta-pelanggan.data'))->assertOk()->assertJsonPath('patokan_warna.0.nama', 'Core 2');
    }

    public function test_kabel_numpang_lewat_box_odp_lain(): void
    {
        $odc = $this->titik('odc', 'ODC-1');
        $odp1 = $this->titik('odp', 'ODP-1', $odc);
        $odp2 = $this->titik('odp', 'ODP-2', $odp1); // tadinya tercatat sebagai estafet
        $odp3 = $this->titik('odp', 'ODP-3', $odc);
        $olt = $this->titik('olt', 'OLT-1');
        $admin = $this->masuk(1, 'superadmin');
        $url = route('nms.titik.induk', $odp2);

        $admin->putJson($url, ['induk_id' => $odc->id, 'dari' => $odp1->id, 'lewat_id' => $odp1->id])->assertOk();
        $this->assertSame([$odc->id, $odp1->id], [(int) $odp2->fresh()->induk_id, (int) $odp2->fresh()->lewat_id]);
        $this->assertSame($odp1->id, collect($admin->getJson(route('nms.peta-pelanggan.data'))->json('titik'))->firstWhere('id', $odp2->id)['lewat_id']);

        // ditolak: saling melewati, diri sendiri, box bukan ODC/ODP, tanpa induk
        $isi = fn ($t, $lain) => $lain + ['jenis' => $t->jenis, 'nama' => $t->nama, 'induk_id' => $odc->id];
        $admin->putJson(route('nms.titik.ubah', $odp1), $isi($odp1, ['lewat_id' => $odp2->id]))->assertStatus(422);
        $admin->putJson(route('nms.titik.ubah', $odp3), $isi($odp3, ['lewat_id' => $odp3->id]))->assertStatus(422);
        $admin->putJson(route('nms.titik.ubah', $odp3), $isi($odp3, ['lewat_id' => $olt->id]))->assertStatus(422);
        $admin->putJson(route('nms.titik.ubah', $odp3), $isi($odp3, ['lewat_id' => $odp1->id, 'induk_id' => null]))->assertStatus(422);
        // form tanpa isian lewat tidak menghapusnya; induk = box yang dilewati berarti estafet biasa
        $admin->putJson(route('nms.titik.ubah', $odp2), $isi($odp2, []))->assertOk();
        $this->assertSame($odp1->id, (int) $odp2->fresh()->lewat_id);
        $admin->putJson(route('nms.titik.ubah', $odp3), $isi($odp3, ['induk_id' => $odp1->id, 'lewat_id' => $odp1->id]))->assertOk();
        $this->assertNull($odp3->fresh()->lewat_id);

        // ODP-1 down: ODP-2 yang hanya numpang lewat tidak ikut terdampak, ODP-3 (cabangnya) ikut
        $this->pelanggan($odp1, ['a1' => false, 'a2' => false]);
        $this->pelanggan($odp2, ['b1' => true, 'b2' => true]);
        $this->pelanggan($odp3, ['c1' => false, 'c2' => false]);
        $this->putaran('2027-01-20 10:00');
        $this->putaran('2027-01-20 10:05');
        $this->assertSame(['down', 'up', 'terdampak'], [$this->st($odp1), $this->st($odp2), $this->st($odp3)]);
        // sebaliknya ODP-2 yang down: keterangan menyebut box yang dilewati
        $this->online(['a1', 'a2', 'c1', 'c2'], true);
        $this->online(['b1', 'b2'], false);
        $this->state = ['b1' => 'down', 'b2' => 'down'] + $this->state;
        $this->putaran('2027-01-20 10:10');
        $this->putaran('2027-01-20 10:15');
        $this->assertSame(['up', 'down'], [$this->st($odp1), $this->st($odp2)]);
        $this->assertStringContainsString('cek kabel dari ODC ODC-1 ke ODP-2 (lewat box ODP ODP-1)', Kejadian::terbuka()->where('titik_id', $odp2->id)->value('keterangan'));

        // box yang dilewati dihapus: kabel kembali langsung
        $box = $this->titik('odp', 'ODP-9', $odc);
        $odp2->update(['lewat_id' => $box->id]);
        $admin->deleteJson(route('nms.titik.hapus', $box))->assertOk();
        $this->assertNull($odp2->fresh()->lewat_id);
        $admin->get(route('nms.titik'))->assertOk()->assertSee('Lewat box');
    }

    public function test_kabel_multi_core_numpang_lewat_beberapa_odp(): void
    {
        // tadinya estafet: ODC-1 → ODP-1 → ODP-2 → ODP-3 → ODP-4
        $odc = $this->titik('odc', 'ODC-1');
        $o = [1 => $this->titik('odp', 'ODP-1', $odc)];
        foreach ([2, 3, 4] as $n) {
            $o[$n] = $this->titik('odp', "ODP-{$n}", $o[$n - 1]);
        }
        $admin = $this->masuk(1, 'superadmin');
        $rantai = fn ($t) => array_map(fn ($l) => $l->nama, $t->fresh()->rantaiLewat(Titik::all()->keyBy('id')));

        // ODP-4 dulu, induknya langsung ODC: box di tengah yang masih estafet tetap ikut rutenya
        $admin->putJson(route('nms.titik.induk', $o[4]), ['induk_id' => $odc->id, 'dari' => $o[3]->id, 'lewat_id' => $o[3]->id])->assertOk();
        $this->assertSame(['ODP-1', 'ODP-2', 'ODP-3'], $rantai($o[4]));
        foreach ([2, 3] as $n) {
            $admin->putJson(route('nms.titik.induk', $o[$n]), ['induk_id' => $odc->id, 'dari' => $o[$n - 1]->id, 'lewat_id' => $o[$n - 1]->id])->assertOk();
        }
        $this->assertSame([[], ['ODP-1'], ['ODP-1', 'ODP-2'], ['ODP-1', 'ODP-2', 'ODP-3']], array_map($rantai, array_values($o)));
        // memutar balik ditolak
        $admin->putJson(route('nms.titik.induk', $o[1]), ['induk_id' => $odc->id, 'dari' => $odc->id, 'lewat_id' => $o[4]->id])->assertStatus(422);

        // ODP-1 & ODP-2 down: ODP-3 & ODP-4 punya core sendiri, tidak terdampak
        foreach ($o as $n => $t) {
            $this->pelanggan($t, ["p{$n}a" => $n > 2, "p{$n}b" => $n > 2]);
        }
        $this->putaran('2027-01-20 10:00');
        $this->putaran('2027-01-20 10:05');
        $this->assertSame(['down', 'down', 'up', 'up'], array_map(fn ($t) => $this->st($t), array_values($o)));
        // ODP-3 down: notifikasi menyebut semua box yang dilewati
        $this->online(['p1a', 'p1b', 'p2a', 'p2b'], true);
        $this->online(['p3a', 'p3b'], false);
        $this->state = ['p3a' => 'down', 'p3b' => 'down'] + $this->state;
        $this->putaran('2027-01-20 10:10');
        $this->putaran('2027-01-20 10:15');
        $this->assertStringContainsString('(lewat box ODP ODP-1 → ODP ODP-2)', Kejadian::terbuka()->where('titik_id', $o[3]->id)->value('keterangan'));

        // box tengah dihapus: kabel tetap lewat box sebelumnya
        $o[2]->pelanggan()->delete();
        $admin->deleteJson(route('nms.titik.hapus', $o[2]))->assertOk();
        $this->assertSame(['ODP-1', 'ODP-3'], $rantai($o[4]));
        $this->assertSame($o[1]->id, (int) $o[3]->fresh()->lewat_id);
    }

    public function test_detail_pelanggan_trafik_ping_dan_ringkas(): void
    {
        $this->travelTo(now()->setTime(12, 0)); // lewat tengah malam, sampel 5 menit lalu jatuh di hari kemarin
        $odp = $this->titik('odp', 'ODP-1');
        $this->pelanggan($odp, ['ani' => true, 'budi' => false]);
        $angka = ['paket' => '20 Mbps', 'unduh_bps' => 5e6, 'unggah_bps' => 1e6, 'ping_ms' => 12.5, 'ping_loss' => 20, 'kualitas' => 'buruk'];
        Pppoe::where('username', 'ani')->update($angka);
        Pppoe::where('username', 'budi')->update(['paket' => '10 Mbps', 'ping_ms' => 9, 'ping_loss' => 0]); // sisa ping sebelum putus
        $ani = Pppoe::firstWhere('username', 'ani');
        foreach ([90, 10, 5] as $menit) {
            \DB::table('nms_pppoe_sampel')->insert(['pppoe_id' => $ani->id, 'waktu' => now()->subMinutes($menit), 'unduh_bps' => 4e6, 'unggah_bps' => 1e6, 'byte_unduh' => 1000, 'byte_unggah' => 500, 'ping_ms' => 12, 'ping_loss' => 10]);
        }

        $admin = $this->masuk(1, 'superadmin');
        $pel = collect($admin->getJson(route('nms.peta-pelanggan.data'))->assertOk()->json('pelanggan'))->keyBy('u');
        $this->assertEquals(['20 Mbps', 5e6, 1e6, 12.5, 20, 'buruk'], array_values(\Arr::only($pel['ani'], ['paket', 'unduh', 'unggah', 'ping', 'loss', 'kualitas'])));
        $this->assertSame(['10 Mbps', null, null, null], [$pel['budi']['paket'], $pel['budi']['unduh'], $pel['budi']['ping'], $pel['budi']['loss']]);

        $r = $admin->getJson(route('nms.pppoe.ringkas', $ani))->assertOk();
        $this->assertCount(2, $r->json('titik')); // hanya 1 jam terakhir
        $this->assertGreaterThan(0, $r->json('hari'));
        Peran::create(['kode' => 'noc', 'nama' => 'NOC', 'portal' => 'admin', 'izin' => ['nms.lihat']]);
        $this->masuk(2, 'noc')->getJson(route('nms.pppoe.ringkas', $ani))->assertForbidden();
    }

    public function test_pasang_pelanggan_dari_panel_odp_di_peta(): void
    {
        Peran::create(['kode' => 'cs', 'nama' => 'CS', 'portal' => 'admin', 'izin' => ['nms.pelanggan.lihat']]);
        $odp = $this->titik('odp', 'ODP-1', null, ['kapasitas' => 1]);
        $lain = $this->titik('odp', 'ODP-2');
        $this->pelanggan($lain, ['ani' => true]);
        $this->state += ['budi' => 'online', 'citra' => 'down']; // hanya dikenal Billing
        Cache::flush();

        $this->masuk(3, 'cs')->get(route('nms.titik.pelanggan'))->assertRedirect(); // hanya kelola
        $a = $this->masuk(1, 'superadmin');
        // tanpa kata cari: semua, yang belum punya ODP lebih dulu
        $r = $a->getJson(route('nms.titik.pelanggan'))->assertOk()->assertJsonPath('jumlah', 3)->assertJsonPath('billing_gagal', false);
        $this->assertSame(['budi', 'citra', 'ani'], array_column($r->json('pelanggan'), 'u'));
        $this->assertSame([$lain->id, 'ODP-2'], [$r->json('pelanggan.2.titik_id'), $r->json('pelanggan.2.odp')]);
        // nama, kode, username; huruf besar kecil sama
        $a->getJson(route('nms.titik.pelanggan', ['cari' => 'PAK BUD']))->assertJsonPath('jumlah', 1)->assertJsonPath('pelanggan.0.u', 'budi')->assertJsonPath('pelanggan.0.titik_id', null);
        $a->getJson(route('nms.titik.pelanggan', ['cari' => 'k-citra']))->assertJsonPath('jumlah', 1);

        $a->postJson(route('nms.titik.pasang'), ['username' => ['budi'], 'titik_id' => $odp->id])->assertOk()->assertJsonPath('lebih', false);
        // pindah dari ODP lain; melewati kapasitas tetap boleh dengan peringatan
        $r = $a->postJson(route('nms.titik.pasang'), ['username' => ['ani'], 'titik_id' => $odp->id])->assertOk()->assertJsonPath('lebih', true);
        $this->assertStringContainsString('melebihi kapasitas 1 port', $r->json('pesan'));
        $this->assertSame(['ani', 'budi'], $odp->pelanggan()->orderBy('username')->pluck('username')->all());
        $this->assertSame(0, $lain->pelanggan()->count());
        $a->postJson(route('nms.titik.lepas'), ['username' => ['ani']])->assertOk()->assertJsonPath('pesan', '1 pelanggan dilepas dari ODP.');
        $this->assertSame(1, $odp->pelanggan()->count());

        // peta: nama pelanggan yang belum pernah terlihat di router diambil dari data Billing yang tersimpan, tanpa memanggil Billing
        $nama = fn () => collect($a->getJson(route('nms.peta-pelanggan.data'))->assertOk()->json('pelanggan'))->firstWhere('u', 'budi')['nama'];
        $this->assertSame('Pak Budi', $nama());
        Cache::flush();
        $this->assertNull($nama());
    }

    public function test_edit_bersama_versi_editor_dan_tidak_saling_menimpa(): void
    {
        Peran::create(['kode' => 'cs', 'nama' => 'CS', 'portal' => 'admin', 'izin' => ['nms.pelanggan.lihat']]);
        $odc = $this->titik('odc', 'ODC-1');
        $odc2 = $this->titik('odc', 'ODC-2');
        $odp = $this->titik('odp', 'ODP-1', $odc, ['kapasitas' => 8, 'lat' => -7.1, 'lng' => 112.5, 'x' => 10, 'y' => 20]);
        $live = fn (int $id, string $role, string $tab, bool $edit, ?int $titik = null) => $this->masuk($id, $role, 'User ' . $id)
            ->postJson(route('nms.peta-pelanggan.live'), ['tab' => $tab, 'edit' => $edit, 'titik' => $titik])->assertOk();
        $peta = fn () => $this->masuk(1, 'superadmin')->getJson(route('nms.peta-pelanggan.data'))->assertOk();
        $t = fn () => collect($peta()->json('titik'))->firstWhere('id', $odp->id);

        // siapa yang mengedit: terlihat user lain, tidak termasuk tab sendiri; yang hanya melihat tidak tercatat
        $this->assertSame([], $live(1, 'superadmin', 'tabA', true, $odp->id)->json('editor'));
        $this->assertSame([['id' => 1, 'nama' => 'User 1', 'titik' => $odp->id]], $live(3, 'cs', 'tabB', true)->json('editor')); // cs tidak boleh kelola
        $this->assertSame([], $live(1, 'superadmin', 'tabA', true)->json('editor'));
        $live(1, 'superadmin', 'tabA', false);
        $this->assertSame([], $live(3, 'cs', 'tabB', false)->json('editor'));
        $live(1, 'superadmin', 'tabA', true);
        $this->travel(\App\Nms\EditorPeta::BATAS_DETIK + 1)->seconds();
        \Illuminate\Support\Facades\Cache::put('nms:peta-pelanggan:editor', ['1:tabA' => ['id' => 1, 'nama' => 'User 1', 'titik' => null, 'waktu' => time() - 60]], 60);
        $this->assertSame([], $live(3, 'cs', 'tabB', false)->json('editor')); // tab ditutup tanpa pamit
        $this->travelBack();

        // versi berganti setiap simpan berhasil, tetap bila hanya dibaca / ditolak
        $v = $peta()->json('versi');
        $this->assertSame($v, $live(3, 'cs', 'tabB', false)->json('versi'));
        $a = $this->masuk(1, 'superadmin');
        $a->putJson(route('nms.titik.induk', $odp), ['induk_id' => 99999])->assertStatus(422);
        $this->assertSame($v, $peta()->json('versi'));
        $a->postJson(route('nms.titik.posisi'), ['posisi' => [$odp->id => ['x' => 30, 'y' => 40]]])->assertOk();
        $this->assertNotSame($v, $peta()->json('versi'));

        // form: rev lama ditolak 409 setelah user lain menyimpan; status / posisi tidak mengubah rev
        $rev = $t()['rev'];
        $odp->update(['status' => 'down', 'x' => 1]);
        $this->assertSame($rev, $t()['rev']);
        $isi = ['jenis' => 'odp', 'nama' => 'ODP-1', 'induk_id' => $odc->id, 'kapasitas' => 8, 'lat' => -7.1, 'lng' => 112.5, 'aktif' => 1];
        $rev2 = $a->putJson(route('nms.titik.ubah', $odp), ['alamat' => 'Gang A', 'rev' => $rev] + $isi)->assertOk()->json('rev');
        $this->assertSame($t()['rev'], $rev2);
        $a->putJson(route('nms.titik.ubah', $odp), ['alamat' => 'Gang B', 'rev' => $rev] + $isi)->assertStatus(409);
        $this->assertSame('Gang A', $odp->fresh()->alamat);
        // Kelola ODP (form biasa): pesan, isian tetap, tidak menimpa
        $a->put(route('nms.titik.ubah', $odp), ['alamat' => 'Gang C', 'rev' => $rev] + $isi)->assertSessionHas('error');
        $this->assertSame('Gang A', $odp->fresh()->alamat);
        $a->get(route('nms.titik', ['ubah' => $odp->id]))->assertSee('name="rev" value="' . $rev2 . '"', false);

        // line: ditolak bila induknya sudah dipindah user lain
        $a->putJson(route('nms.titik.induk', $odp), ['induk_id' => $odc2->id, 'dari' => $odc->id])->assertOk();
        $a->putJson(route('nms.titik.induk', $odp), ['induk_id' => null, 'dari' => $odc->id])->assertStatus(409);
        $a->putJson(route('nms.titik.induk', $odp), ['induk_id' => $odc->id, 'dari' => null])->assertStatus(409);
        $this->assertSame($odc2->id, $odp->fresh()->induk_id);

        // urungkan geser: ditolak utuh bila salah satu titik sudah digeser user lain
        $odc->update(['x' => null, 'y' => null]);
        $odp->update(['x' => 50, 'y' => 60]);
        $kirim = fn (array $dariOdp) => $a->postJson(route('nms.titik.posisi'), ['posisi' => [$odc->id => ['x' => 1, 'y' => 1], $odp->id => ['x' => 2, 'y' => 2]],
            'dari' => [$odc->id => ['x' => null, 'y' => null], $odp->id => $dariOdp]]);
        $kirim(['x' => 51, 'y' => 60])->assertStatus(409);
        $this->assertNull($odc->fresh()->x);
        $kirim(['x' => 50, 'y' => 60])->assertOk()->assertJson(['disimpan' => 2]);

        // pelanggan: pasang / lepas ditolak bila sudah dipindah user lain
        $odp2 = $this->titik('odp', 'ODP-2');
        $a->postJson(route('nms.titik.pasang'), ['username' => ['ani'], 'titik_id' => $odp->id, 'dari' => null])->assertOk();
        $a->postJson(route('nms.titik.pasang'), ['username' => ['ani'], 'titik_id' => $odp2->id, 'dari' => null])->assertStatus(409);
        $a->postJson(route('nms.titik.lepas'), ['username' => ['ani'], 'dari' => $odp2->id])->assertStatus(409);
        $this->assertSame($odp->id, (int) TitikPelanggan::where('username', 'ani')->value('titik_id'));
        $a->postJson(route('nms.titik.lepas'), ['username' => ['ani'], 'dari' => $odp->id])->assertOk();

        // hapus (urungkan tambah titik): ditolak bila sudah diubah user lain
        $a->deleteJson(route('nms.titik.hapus', $odp2), ['rev' => 'lama'])->assertStatus(409);
        $a->deleteJson(route('nms.titik.hapus', $odp2), ['rev' => $odp2->fresh()->rev()])->assertOk();
        $a->deleteJson(route('nms.titik.hapus', $odp2))->assertNotFound();
    }

    public function test_kelola_titik_validasi_pasang_lepas_dan_hapus(): void
    {
        $admin = $this->masuk(1, 'superadmin');
        $admin->post(route('nms.titik.simpan'), ['jenis' => 'olt', 'nama' => 'OLT-1', 'ip' => '10.9.9.9', 'lat' => '-7.1', 'lng' => '112.5'])->assertSessionHas('success');
        $olt = Titik::sole();
        $this->assertSame('10.9.9.9', $olt->ip);
        $this->assertSame('https://www.google.com/maps?q=-7.1,112.5', $olt->linkMaps());
        $admin->post(route('nms.titik.simpan'), ['jenis' => 'pon', 'nama' => '1/1', 'induk_id' => $olt->id, 'ip' => '10.1.1.1'])->assertSessionHas('success');
        $pon = Titik::where('jenis', 'pon')->sole();
        $this->assertNull($pon->ip); // IP hanya untuk OLT
        $admin->post(route('nms.titik.simpan'), ['jenis' => 'odc', 'nama' => 'ODC-1', 'induk_id' => $pon->id]);
        $odc = Titik::where('jenis', 'odc')->sole();
        $admin->post(route('nms.titik.simpan'), ['jenis' => 'odp', 'nama' => 'ODP-A', 'induk_id' => $odc->id, 'kapasitas' => 2]);
        $odpA = Titik::where('nama', 'ODP-A')->sole();
        $admin->post(route('nms.titik.simpan'), ['jenis' => 'odp', 'nama' => 'ODP-B', 'induk_id' => $odpA->id])->assertSessionHas('success'); // estafet
        $odpB = Titik::where('nama', 'ODP-B')->sole();

        // aturan: PON tidak boleh berinduk ODP, nama kembar, induk melingkar, koordinat setengah
        $admin->post(route('nms.titik.simpan'), ['jenis' => 'pon', 'nama' => '1/2', 'induk_id' => $odpA->id])->assertSessionHas('error');
        $admin->post(route('nms.titik.simpan'), ['jenis' => 'odp', 'nama' => 'ODP-A'])->assertSessionHas('error');
        $admin->put(route('nms.titik.ubah', $odpA), ['jenis' => 'odp', 'nama' => 'ODP-A', 'induk_id' => $odpB->id])->assertSessionHas('error');
        $admin->post(route('nms.titik.simpan'), ['jenis' => 'odp', 'nama' => 'ODP-Z', 'lat' => '-7.1'])->assertSessionHasErrors('lng');
        $this->assertSame(5, Titik::count());

        // pasang dengan centang (username huruf kecil), melebihi kapasitas = peringatan
        $this->state = ['budi' => 'online', 'ani' => 'online', 'cici' => 'not_monitored'];
        $admin->get(route('nms.titik'))->assertOk()->assertSee('Pak Budi')->assertSee('tidak dipantau');
        $admin->post(route('nms.titik.pasang'), ['username' => ['Budi', 'ani', 'cici'], 'titik_id' => $odpA->id])
            ->assertSessionHas('success', fn ($p) => str_contains($p, '3 pelanggan') && str_contains($p, 'melebihi kapasitas 2'));
        $this->assertSame(['ani', 'budi', 'cici'], TitikPelanggan::where('titik_id', $odpA->id)->orderBy('username')->pluck('username')->all());
        $admin->post(route('nms.titik.pasang'), ['username' => ['budi'], 'titik_id' => $odc->id])->assertSessionHasErrors('titik_id'); // hanya ODP
        $admin->post(route('nms.titik.pasang'), ['username' => ['budi'], 'titik_id' => $odpB->id]);
        $this->assertSame($odpB->id, (int) TitikPelanggan::where('username', 'budi')->value('titik_id')); // pindah ODP
        $admin->get(route('nms.titik', ['odp' => 'belum']))->assertOk()->assertDontSee('Pak Budi');
        $admin->get(route('nms.titik', ['odp' => $odpB->id]))->assertOk()->assertSee('Pak Budi')->assertDontSee('Pak Ani');

        // hapus titik yang masih punya anak / pelanggan ditolak; ODP yang punya pelanggan tidak boleh jadi ODC
        $admin->delete(route('nms.titik.hapus', $odpA))->assertSessionHas('error');
        $admin->put(route('nms.titik.ubah', $odpB), ['jenis' => 'odc', 'nama' => 'ODP-B', 'induk_id' => $odpA->id])->assertSessionHas('error');
        $admin->post(route('nms.titik.lepas'), ['username' => ['budi']])->assertSessionHas('success');
        $admin->delete(route('nms.titik.hapus', $odpB))->assertSessionHas('success');
        $this->assertNull(Titik::find($odpB->id));

        // posisi peta
        $admin->postJson(route('nms.titik.posisi'), ['posisi' => [$odpA->id => ['x' => 120.55, 'y' => 40]]])->assertOk()->assertJson(['disimpan' => 1]);
        $this->assertEquals(120.6, $odpA->fresh()->x);
        // rapikan: null = kembali ke tata letak otomatis; setengah null ditolak
        $admin->postJson(route('nms.titik.posisi'), ['posisi' => [$odpA->id => ['x' => null, 'y' => 40]]])->assertStatus(422);
        $admin->postJson(route('nms.titik.posisi'), ['posisi' => [$odpA->id => ['y' => 40]]])->assertStatus(422);
        $this->assertEquals([120.6, 40], [$odpA->fresh()->x, $odpA->fresh()->y]);
        $admin->postJson(route('nms.titik.posisi'), ['posisi' => [$odpA->id => ['x' => null, 'y' => null]]])->assertOk()->assertJson(['disimpan' => 1]);
        $this->assertSame([null, null], [$odpA->fresh()->x, $odpA->fresh()->y]);

        foreach (['nms.titik.tambah', 'nms.titik.pasang', 'nms.titik.lepas', 'nms.titik.hapus'] as $aksi) {
            $this->assertDatabaseHas('audit_log', ['aksi' => $aksi]);
        }
    }

    public function test_odp_down_bila_100_persen_offline_bertahan_dua_putaran(): void
    {
        $odc = $this->titik('odc', 'ODC-1');
        $odp = $this->titik('odp', 'ODP-A', $odc);
        $this->pelanggan($odp, ['budi' => true, 'ani' => true, 'cici' => true]);

        $this->putaran('2026-12-21 10:00');
        $this->assertSame('up', $this->st($odp));
        $this->assertSame(3, $odp->fresh()->jml_pantau);

        // 1 pelanggan offline: kuning, tanpa kejadian
        $this->online(['budi'], false);
        $this->putaran('2026-12-21 10:05');
        $this->assertSame('sebagian', $this->st($odp));
        $this->assertSame('offline', TitikPelanggan::where('username', 'budi')->value('status'));
        $this->assertSame(0, Kejadian::count());

        // semua offline: putaran pertama belum (anti-kedip), putaran kedua ODP down
        $this->online(['ani', 'cici'], false);
        $this->putaran('2026-12-21 10:10');
        $this->assertSame('sebagian', $this->st($odp));
        $this->assertSame(0, Kejadian::count());
        $hasil = $this->putaran('2026-12-21 10:15');
        $this->assertSame(1, $hasil['titik_down']);
        $this->assertSame('down', $this->st($odp));
        $this->assertSame('sebagian', $this->st($odc)); // ODC dengan satu cabang: akar tetap ODP
        $k = Kejadian::sole();
        $this->assertSame(['odp_down', $odp->id], [$k->jenis, (int) $k->titik_id]);
        $this->assertStringContainsString('3/3 pelanggan offline', $k->keterangan);
        $this->assertStringContainsString('cek kabel dari ODC ODC-1 ke ODP-A', $k->keterangan);
        $this->assertSame('ODP ODP-A', $k->namaObjek());

        // Analisis router tidak menutup kejadian titik
        PencatatKejadian::sinkron([], Carbon::parse('2026-12-21 10:16'), [], []);
        $this->assertNull($k->fresh()->selesai);

        // satu kembali online: kejadian ditutup
        $this->online(['ani'], true);
        $this->putaran('2026-12-21 10:20');
        $this->assertSame('sebagian', $this->st($odp));
        $this->assertNotNull($k->fresh()->selesai);
    }

    public function test_isolir_dan_router_tak_terbaca_tidak_dihitung_down(): void
    {
        $odp = $this->titik('odp', 'ODP-A');
        $this->pelanggan($odp, ['budi' => false, 'ani' => false, 'cici' => true]);
        $this->state['budi'] = 'not_monitored'; // isolir
        $this->state['ani'] = 'never_online';
        TitikPelanggan::create(['username' => 'dodi', 'titik_id' => $odp->id]); // belum pernah terlihat di router

        $this->putaran('2026-12-21 10:00');
        $this->putaran('2026-12-21 10:05');
        $this->assertSame('up', $this->st($odp));
        $this->assertSame(1, $odp->fresh()->jml_pantau);
        $this->assertSame('not_monitored', TitikPelanggan::where('username', 'budi')->value('billing_state'));
        $this->assertSame(['abaikan', 'abaikan', 'online', 'abaikan'], TitikPelanggan::orderBy('id')->pluck('status')->all());

        // Billing tidak bisa dihubungi: state terakhir tetap dipakai
        $this->apiTambahan['network/monitoring/clients'] = Http::response([], 500);
        $this->putaran('2026-12-21 10:10');
        $this->assertSame('abaikan', TitikPelanggan::where('username', 'budi')->value('status'));

        // router PPPoE tidak terbaca (SNMP gagal / down): tidak diketahui, bukan ODP down
        $this->online(['cici'], false);
        $this->putaran('2026-12-21 10:15', routerTerbaca: false);
        $this->putaran('2026-12-21 10:20', routerTerbaca: false);
        $this->assertSame('unknown', $this->st($odp));
        $this->assertSame(0, Kejadian::count());
        $this->router->update(['status' => 'down']);
        $this->putaran('2026-12-21 10:25');
        $this->assertSame('tak_tahu', TitikPelanggan::where('username', 'cici')->value('status'));
        $this->assertSame(0, Kejadian::count());
    }

    public function test_akar_jalur_odc_dan_estafet_odp(): void
    {
        $olt = $this->titik('olt', 'OLT-1');
        $pon = $this->titik('pon', '1/1', $olt);
        $odc1 = $this->titik('odc', 'ODC-1', $pon);
        $a = $this->titik('odp', 'ODP-A', $odc1);
        $b = $this->titik('odp', 'ODP-B', $odc1);
        $odc2 = $this->titik('odc', 'ODC-2', $pon);
        $d = $this->titik('odp', 'ODP-D', $odc2, ['lat' => -7.2, 'lng' => 112.7]);
        $e = $this->titik('odp', 'ODP-E', $d);   // estafet dari ODP-D
        $f = $this->titik('odp', 'ODP-F', $e);   // estafet dari ODP-E
        $this->pelanggan($a, ['a1' => false, 'a2' => false]);
        $this->pelanggan($b, ['b1' => false, 'b2' => false]);
        $this->pelanggan($d, ['d1' => true, 'd2' => true]);
        $this->pelanggan($e, ['e1' => false, 'e2' => false]);
        $this->pelanggan($f, ['f1' => false, 'f2' => false]);

        $this->putaran('2026-12-21 10:00');
        $this->putaran('2026-12-21 10:05');

        // ODC-1: semua ODP di bawahnya padam = gangguan jalur di ODC-1
        $this->assertSame('down', $this->st($odc1));
        $this->assertSame('terdampak', $this->st($a));
        $this->assertSame('terdampak', $this->st($b));
        // estafet: ODP-D hidup, ODP-E & F padam = akar ODP-E (cek kabel D → E), F terdampak
        $this->assertSame('sebagian', $this->st($d)); // pelanggan langsungnya hidup, hilirnya (E, F) padam
        $this->assertSame('down', $this->st($e));
        $this->assertSame('terdampak', $this->st($f));
        $this->assertSame('sebagian', $this->st($odc2));
        $this->assertSame('sebagian', $this->st($pon));
        $this->assertSame('sebagian', $this->st($olt));

        $odcDown = Kejadian::where('jenis', 'odc_down')->sole();
        $this->assertStringContainsString('4/4 pelanggan offline', $odcDown->keterangan);
        $this->assertStringContainsString('2 ODP terdampak (ODP-A, ODP-B)', $odcDown->keterangan);
        $this->assertStringContainsString('cek kabel dari PON 1/1 ke ODC-1', $odcDown->keterangan);
        $odpDown = Kejadian::where('jenis', 'odp_down')->sole();
        $this->assertSame($e->id, (int) $odpDown->titik_id);
        $this->assertStringContainsString('1 ODP terdampak (ODP-F)', $odpDown->keterangan);
        $this->assertStringContainsString('cek kabel dari ODP ODP-D ke ODP-E', $odpDown->keterangan);

        // data peta: akar untuk titik terdampak, ringkasan
        $j = $this->masuk(1, 'superadmin')->getJson(route('nms.peta-pelanggan.data'))->assertOk()->json();
        $byId = collect($j['titik'])->keyBy('id');
        $this->assertSame($odc1->id, $byId[$a->id]['akar_id']);
        $this->assertSame($e->id, $byId[$f->id]['akar_id']);
        $this->assertNotNull($byId[$e->id]['gangguan']);
        $this->assertSame(['pelanggan' => 10, 'online' => 2, 'offline' => 8, 'abaikan' => 0, 'tak_tahu' => 0, 'odp_down' => 1, 'jalur_down' => 1], $j['ringkas']);
        $this->assertCount(10, $j['pelanggan']);
    }

    public function test_ping_olt_dan_notifikasi_telegram(): void
    {
        $olt = $this->titik('olt', 'OLT-1', null, ['ip' => '10.9.9.9', 'lat' => -7.25, 'lng' => 112.75]);
        $pon = $this->titik('pon', '1/1', $olt);
        $odp = $this->titik('odp', 'ODP-A', $pon);
        $this->pelanggan($odp, ['budi' => true, 'ani' => true]);
        $this->ping['10.9.9.9'] = true;
        $this->putaran('2026-12-21 10:00');
        $this->assertSame('up', $this->st($olt));
        $this->assertTrue($olt->fresh()->ping_ok);

        // OLT tidak menjawab ping: OLT akar, semua di bawahnya terdampak (langsung, tanpa menunggu putaran)
        $this->ping['10.9.9.9'] = false;
        $this->putaran('2026-12-21 10:05');
        $this->assertSame('down', $this->st($olt));
        $this->assertSame('terdampak', $this->st($pon));
        $this->assertSame('terdampak', $this->st($odp));
        $k = Kejadian::sole();
        $this->assertSame('olt_down', $k->jenis);
        $this->assertStringContainsString('OLT tidak menjawab ping', $k->keterangan);
        $this->assertStringContainsString('1 ODP terdampak (ODP-A)', $k->keterangan);

        // notifikasi: jenis titik bisa dicentang; pesan berisi titik, keterangan, link lokasi
        config(['nms.telegram.bot_token' => '123:ABC']);
        $this->masuk(1, 'superadmin')->get(route('nms.kelola'))->assertSee('OLT down')->assertSee('ODP down');
        $this->masuk(1, 'superadmin')->post(route('nms.notifikasi'), ['aktif' => 1, 'chat' => '55555', 'jenis' => ['olt_down', 'odp_down'], 'pulih' => 1, 'tunda' => 0])
            ->assertSessionHasNoErrors();
        Pengaturan::where('kunci', 'nms_notif_aktif_sejak')->update(['nilai' => '2026-12-21 09:00:00']);
        app(NotifikasiNms::class)->jalankan(Carbon::parse('2026-12-21 10:06'));
        $this->assertCount(1, $this->telegram);
        $teks = $this->telegram[0]['text'];
        $this->assertStringContainsString('OLT down: <b>OLT OLT-1</b>', $teks);
        $this->assertStringContainsString('OLT tidak menjawab ping', $teks);
        $this->assertStringContainsString('https://www.google.com/maps?q=-7.25,112.75', $teks);

        // saklar dimatikan: kejadian titik yang terbuka ditutup
        config(['nms.titik.aktif' => false]);
        $this->putaran('2026-12-21 10:10');
        $this->assertNotNull($k->fresh()->selesai);
    }

    public function test_pengumpul_menjalankan_analisis_titik(): void
    {
        $odp = $this->titik('odp', 'ODP-A');
        $this->pelanggan($odp, ['budi' => true, 'ani' => true]);
        $this->router->update(['snmp_aktif' => false]);
        $this->ping['10.0.1.1'] = true;
        $hasil = app(Pengumpul::class)->jalankan(Carbon::parse('2026-12-21 10:00'));
        $this->assertArrayHasKey('titik_down', $hasil);
        // router tanpa SNMP putaran ini (tidak ada data sesi): pelanggan tidak diketahui
        $this->assertSame('unknown', $this->st($odp));
        $this->masuk(1, 'superadmin')->get(route('nms.peta-pelanggan'))->assertOk();
    }
}

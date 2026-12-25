<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use App\Models\Peran;
use App\Services\HakAkses;
use App\Services\MenuModul;
use App\Services\PengaturanTagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Menu admin per modul (saklar menu_modul): mati = tampilan lama, menyala = menu yang sama persis tetapi dibagi per modul. */
class MenuModulTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi(['/api/get-customer' => Http::response([])]);
        PengaturanTagihan::resetCache();
        config(['nms.aktif' => true]);
    }

    private function saklar(bool $nyala): void
    {
        PengaturanTagihan::simpan(['menu_modul' => $nyala ? '1' : '0']);
    }

    private function potong(string $html, string $awal, string $akhir): string
    {
        $a = strpos($html, $awal);
        $this->assertNotFalse($a, "{$awal} tidak ada di halaman");

        return substr($html, $a, strpos($html, $akhir, $a) - $a);
    }

    private function sidebar(string $html): string
    {
        return $this->potong($html, '<aside id="layout-menu"', '</aside>');
    }

    /** Alamat menu dari potongan HTML, terurut dan unik. */
    private function alamat(string $html): array
    {
        preg_match_all('#href="(http[^"]+)"#', $html, $m);
        $hasil = array_values(array_unique($m[1]));
        sort($hasil);

        return $hasil;
    }

    /** Menu yang bisa dicapai lewat sidebar modul: semua modul di tombol modul dibuka satu per satu. */
    private function telusuri(int $id, string $role): array
    {
        $html = $this->masuk($id, $role)->get('/beranda-kerja')->assertOk()->getContent();
        $semua = [];
        preg_match_all('#href="([^"]+)" data-modul="([a-z]+)"#', $html, $m, PREG_SET_ORDER);
        $this->assertNotEmpty($m);
        foreach ($m as [, $url, $modul]) {
            if ($modul === 'jaringan') {
                $semua[] = $url; // NMS punya sidebar sendiri
                continue;
            }
            $isi = $this->masuk($id, $role)->get($url)->assertOk()->getContent();
            $semua = array_merge($semua, $this->alamat($this->potong($isi, 'id="menuModul"', '</ul>')));
        }
        $semua = array_values(array_unique($semua));
        sort($semua);

        return $semua;
    }

    public function test_bawaan_mati_dan_tampilan_lama_tidak_berubah(): void
    {
        $this->assertSame('0', PengaturanTagihan::get('menu_modul'));
        foreach (['superadmin', 'admin', 'gm', 'kepala_teknisi', 'operator'] as $i => $role) {
            $this->assertSame(route('beranda-kerja'), HakAkses::halamanAwal($role));
            $html = $this->masuk(10 + $i, $role)->get('/beranda-kerja')->assertOk()->assertViewIs('admin.beranda_kerja')->getContent();
            $this->assertStringNotContainsString('tombolModul', $html);
            $this->assertStringNotContainsString('menuModul', $html);
            $this->assertStringContainsString('Akun Saya', $this->sidebar($html));
        }
        PengaturanTagihan::simpan(['beranda_kerja_awal' => '0']);
        $this->assertSame(route('admin.index'), HakAkses::halamanAwal('superadmin'));
    }

    public function test_menyala_semua_menu_lama_terjangkau_tanpa_menu_tambahan(): void
    {
        foreach (['superadmin', 'owner', 'admin', 'gm', 'kepala_teknisi'] as $i => $role) {
            $id = 20 + $i;
            $this->saklar(false);
            $sidebar = $this->sidebar($this->masuk($id, $role)->get('/beranda-kerja')->assertOk()->getContent());
            $lama = $this->alamat(substr($sidebar, strpos($sidebar, 'menu-inner py-1')));

            $this->saklar(true);
            $this->assertTrue($this->masuk($id, $role) && MenuModul::aktif($role), "{$role} harus memakai modul");
            $this->assertSame($lama, $this->telusuri($id, $role), "menu {$role} harus sama dengan sidebar lama");

            // pencarian memuat menu yang sama
            $html = $this->masuk($id, $role)->get('/beranda-kerja')->getContent();
            $this->assertSame($lama, $this->alamat($this->potong($html, 'id="menuCariHasil"', '</ul>')), "pencarian {$role}");
        }
    }

    public function test_tiap_menu_bisa_dibuka_role_yang_melihatnya(): void
    {
        $this->saklar(true);
        foreach (['admin', 'gm', 'kepala_teknisi'] as $i => $role) {
            foreach ($this->telusuri(30 + $i, $role) as $url) {
                $res = $this->masuk(30 + $i, $role)->get($url);
                $this->assertSame(200, $res->status(), "{$role} membuka {$url}");
            }
        }
    }

    public function test_modul_per_role(): void
    {
        $this->saklar(true);
        $modul = function (int $id, string $role) {
            preg_match_all('#data-modul="([a-z]+)"#', $this->masuk($id, $role)->get('/beranda-kerja')->assertOk()->getContent(), $m);

            return $m[1];
        };
        $this->assertSame(['beranda', 'operasional', 'keuangan', 'sdm', 'jaringan', 'sistem'], $modul(1, 'superadmin'));
        $this->assertSame(['beranda', 'operasional', 'keuangan', 'sdm'], $modul(2, 'admin'));
        $this->assertSame(['beranda', 'operasional', 'keuangan', 'sistem'], $modul(3, 'gm'));
        $this->assertSame(['beranda', 'operasional', 'sdm'], $modul(4, 'kepala_teknisi'));
    }

    public function test_role_dengan_menu_sedikit_tetap_satu_sidebar(): void
    {
        $this->saklar(true);
        foreach (['operator', 'petugas_qc'] as $i => $role) {
            $html = $this->masuk(40 + $i, $role)->get('/beranda-kerja')->assertOk()->assertViewIs('admin.beranda_kerja')->getContent();
            $this->assertStringNotContainsString('tombolModul', $html);
            $this->assertStringNotContainsString('id="menuModul"', $html);
        }
        $this->masuk(45, 'magang_admin');
        $this->assertFalse(MenuModul::aktif('magang_admin'));
        $this->assertSame(route('divisi-magang.index'), HakAkses::halamanAwal('magang_admin'));
        $this->masuk(45, 'magang_admin')->get('/divisi-magang')->assertOk()->assertDontSee('tombolModul', false);
    }

    public function test_batas_delapan_menu(): void
    {
        $this->saklar(true);
        // riwayat, approval, work order, booking, tiket, gangguan, pelanggan, kendaraan = 8
        $izin = ['laporan.lihat', 'laporan.approve', 'work_order', 'tiket', 'pelanggan.lihat', 'kendaraan'];
        Peran::create(['kode' => 'uji_batas', 'nama' => 'Uji batas', 'portal' => 'admin', 'izin' => $izin]);
        $this->masuk(50, 'uji_batas');
        $this->assertSame(8, MenuModul::jumlahMenu('uji_batas'));
        $this->get('/beranda-kerja')->assertOk()->assertDontSee('tombolModul', false);

        Peran::where('kode', 'uji_batas')->first()->update(['izin' => [...$izin, 'jenis_pekerjaan']]);
        $this->masuk(51, 'uji_batas')->get('/beranda-kerja')->assertOk()->assertViewIs('admin.beranda_modul')->assertSee('tombolModul', false);
        $this->assertSame(route('beranda-kerja'), HakAkses::halamanAwal('uji_batas'));
    }

    public function test_halaman_awal_beranda_modul_walau_saklar_beranda_kerja_mati(): void
    {
        $this->saklar(true);
        PengaturanTagihan::simpan(['beranda_kerja_awal' => '0']);
        $this->masuk(1, 'superadmin');
        $this->assertSame(route('beranda-kerja'), HakAkses::halamanAwal('superadmin'));
        $this->assertSame(route('laporan-admin.create'), HakAkses::halamanAwal('operator')); // satu sidebar: aturan lama
        $this->assertSame(route('teknisi.index'), HakAkses::halamanAwal('staff'));
    }

    public function test_modul_aktif_dari_route_termasuk_halaman_detail(): void
    {
        foreach ([
            'operasional' => ['laporan-admin.show', 'laporan-admin.edit', 'tagihan-laporan.edit', 'work-order.create', 'work-order.show', 'tiket.show', 'booking-admin.show', 'pelanggan-billing.show', 'kendaraan.edit', 'jenis-pekerjaan.index'],
            'keuangan' => ['penagihan-admin.show', 'penagihan-show.index', 'pembayaran-admin.create', 'aduan.show', 'mitra-luar.show', 'reimburse-admin.teknisi.show', 'biaya-admin.edit', 'pengaturan-tagihan.index', 'rekening-bank.index'],
            'sdm' => ['kpi.show', 'kpi.catatan', 'kpi-skema.edit', 'gaji-staff.edit', 'item-gaji.create', 'jadwal-kerja.index', 'magang-kpi.show', 'divisi-magang.evaluasi', 'pantau-absensi-magang.index'],
            'jaringan' => ['nms.perangkat', 'nms.pppoe.detail'],
            'sistem' => ['pengaturan-umum.index', 'peran.edit', 'integrasi-finance.index', 'audit-log.index', 'status-server.index'],
            'beranda' => ['beranda-kerja', 'admin.index', 'admin.create', 'pesan.index', 'notifikasi.pusat', 'kpi-saya-admin.index'],
        ] as $modul => $rute) {
            foreach ($rute as $r) {
                $this->assertSame($modul, MenuModul::modulRute($r), $r);
            }
        }
    }

    public function test_semua_halaman_admin_berizin_punya_modul(): void
    {
        $tanpa = [];
        foreach (Route::getRoutes() as $r) {
            $jaga = implode(',', array_filter($r->gatherMiddleware(), 'is_string')); // middleware di controller bisa berupa Closure
            if (in_array('GET', $r->methods(), true) && $r->getName() && (str_contains($jaga, 'izin:') || str_contains($jaga, 'role:superadmin'))
                && ! in_array($r->getName(), ['admin.index', 'dashboard.data', 'cari.index'], true) && MenuModul::modulRute($r->getName()) === 'beranda') {
                $tanpa[] = $r->getName();
            }
        }
        $this->assertSame([], $tanpa, 'route admin baru: tambahkan ke App\Services\MenuModul::definisi()');
    }

    public function test_halaman_detail_menandai_menu_dan_modulnya(): void
    {
        $this->saklar(true);
        $html = $this->masuk(1, 'superadmin')->get('/work-order/create')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#data-modul="operasional"\s+aria-current="true"#', $html);
        $menu = $this->potong($html, 'id="menuModul"', '</ul>');
        $this->assertMatchesRegularExpression('#<li class="menu-item active">\s*<a href="[^"]*/work-order"#', $menu);
        $this->assertSame(1, substr_count($menu, 'menu-item active'));
        $this->assertStringNotContainsString('Penagihan', $menu);

        // pola paling khusus menang: kpi.catatan bukan "Nilai KPI Bulanan"
        $menu = $this->potong($this->masuk(1, 'superadmin')->get('/kpi-catatan')->assertOk()->getContent(), 'id="menuModul"', '</ul>');
        $this->assertMatchesRegularExpression('#<li class="menu-item active">\s*<a href="[^"]*/kpi-catatan"#', $menu);
        $this->assertSame(1, substr_count($menu, 'menu-item active'));
    }

    public function test_beranda_menghitung_yang_menunggu(): void
    {
        $this->saklar(true);
        foreach (['pending', 'pending', 'reject'] as $status) {
            LaporanKerja::create(['user_id' => 501, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
                'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'uji', 'alamat_kegiatan' => 'Jl', 'status' => $status]);
        }
        $html = $this->masuk(1, 'superadmin')->get('/beranda-kerja')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#href="' . preg_quote(route('laporan-admin.create'), '#') . '"[^>]*data-perlu="laporan_pending"#', $html);
        $this->assertStringContainsString('data-pantau="laporan_revisi"', $html);
        $this->assertStringNotContainsString('data-perlu="laporan_revisi"', $html);
        $this->assertMatchesRegularExpression('#data-kartu-modul="operasional".*?data-jumlah="2"#s', $html);
        $this->assertMatchesRegularExpression('#data-modul-lain>2<#', $html);

        // di dalam Operasional angkanya di menu, bukan dihitung lagi sebagai "modul lain"
        $html = $this->masuk(1, 'superadmin')->get('/work-order')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-modul-lain', $html);
        $this->assertMatchesRegularExpression('#Menunggu Approval</div>\s*<span class="badge[^"]*"[^>]*>2</span>#', $html);
    }

    public function test_hitungan_gagal_tidak_membuat_halaman_error(): void
    {
        $this->saklar(true);
        // gangguan & work order tidak bisa dibaca (mis. migrasi belum jalan)
        \App\Models\GangguanJaringan::addGlobalScope('rusak', fn ($q) => $q->whereRaw('kolom_tidak_ada = 1'));
        \App\Models\WorkOrder::addGlobalScope('rusak', fn ($q) => $q->whereRaw('kolom_tidak_ada = 1'));
        try {
            $html = $this->masuk(1, 'superadmin')->get('/beranda-kerja')->assertOk()->assertViewIs('admin.beranda_modul')->getContent();
            $hasil = $this->potong($html, 'id="menuCariHasil"', '</ul>');
            $this->assertStringNotContainsString(route('gangguan.index'), $hasil); // sama dengan sidebar lama
            $this->assertStringContainsString(route('work-order.index'), $hasil);
        } finally {
            foreach ([\App\Models\GangguanJaringan::class, \App\Models\WorkOrder::class] as $kelas) {
                $kelas::clearBootedModels();
            }
            (function () {
                static::$globalScopes = [];
            })->bindTo(null, \Illuminate\Database\Eloquent\Model::class)();
        }
        $this->assertTrue(Schema::hasTable('gangguan_jaringan'));
    }

    public function test_modul_lain_memakai_angka_tersimpan(): void
    {
        $this->saklar(true);
        $this->masuk(1, 'superadmin')->get('/audit-log')->assertOk();
        $n = 0;
        DB::listen(function ($q) use (&$n) {
            $n += (int) preg_match('/count\(\*\).*(laporan_kerja|reimburse|tiket|work_order|absensi)/', $q->sql);
        });
        $this->masuk(1, 'superadmin')->get('/audit-log')->assertOk();
        $this->assertSame(0, $n, 'angka modul lain tidak dihitung ulang di setiap halaman');
    }

    public function test_nms_tombol_kembali_ke_beranda(): void
    {
        $this->masuk(1, 'superadmin')->get('/nms')->assertOk()->assertSee('Kembali ke panel')->assertDontSee('Kembali ke Beranda');
        $this->saklar(true);
        $this->masuk(1, 'superadmin')->get('/nms')->assertOk()->assertSee('Kembali ke Beranda')->assertDontSee('Kembali ke panel')
            ->assertSee('Peta jaringan')->assertSee(route('beranda-kerja'), false);
        // teknisi berizin NMS: tidak berubah
        Peran::where('kode', 'staff')->first()->update(['izin' => ['nms.lihat']]);
        $this->masuk(501, 'staff')->get('/nms')->assertOk()->assertSee('Kembali ke panel')->assertDontSee('Kembali ke Beranda');
    }

    public function test_portal_teknisi_dan_mitra_tidak_berubah(): void
    {
        $this->saklar(true);
        $this->masuk(501, 'staff')->get('/teknisi')->assertOk()->assertDontSee('tombolModul', false);
        $this->masuk(70, 'mitra')->get('/mitra')->assertOk()->assertDontSee('tombolModul', false);
    }

    public function test_saklar_diatur_dari_pengaturan_umum(): void
    {
        $form = [
            'pembagi_jam' => 208, 'durasi_shift_jam' => 9, 'markup_persen' => 0, 'toleransi_jarak_persen' => 5,
            'menit_per_km_motor' => 1.56, 'menit_per_km_mobil' => 1.76, 'bbm_per_km_motor' => 232, 'bbm_per_km_mobil' => 667,
            'jam_normal_mulai' => '06:00', 'jam_normal_selesai' => '17:00',
            'lembur_tingkat' => [['mulai_jam' => 1, 'pengali' => 1.5]], 'libur_tingkat' => [['mulai_jam' => 1, 'pengali' => 2]],
        ];
        $this->masuk(1, 'superadmin')->get('/pengaturan-umum')->assertOk()->assertSee('name="menu_modul"', false);
        $this->put(route('pengaturan-umum.update'), ['menu_modul' => '1'])->assertRedirect(route('pengaturan-umum.index'));
        $this->assertTrue(MenuModul::saklarNyala());
        $this->put(route('pengaturan-umum.update'), ['menu_modul' => '0'])->assertSessionHas('success');
        $this->assertFalse(MenuModul::saklarNyala());
        // form Pengaturan Tagihan lama yang masih terbuka tetap berlaku
        $this->put(route('pengaturan-tagihan.update'), $form + ['menu_modul' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(MenuModul::saklarNyala());
        $this->put(route('pengaturan-tagihan.update'), $form)->assertSessionHasNoErrors(); // form lama: tidak mengubah
        $this->assertTrue(MenuModul::saklarNyala());
        $this->put(route('pengaturan-tagihan.update'), $form + ['menu_modul' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse(MenuModul::saklarNyala());
    }
}

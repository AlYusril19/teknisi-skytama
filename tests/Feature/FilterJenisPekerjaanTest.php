<?php

namespace Tests\Feature;

use App\Models\LaporanKerja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Daftar laporan admin: satu filter jenis pekerjaan untuk laporan biasa dan mitra. */
class FilterJenisPekerjaanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        $this->laporan('A-biasa-pasang', 'pemasangan');
        $this->laporan('B-mitra-pasang', 'mitra', 'pemasangan', 2);
        $this->laporan('C-biasa-perbaikan', 'perbaikan');
        $this->laporan('D-mitra-perbaikan', 'mitra', 'perbaikan', 2);
        $this->laporan('E-mitra-kosong', 'mitra', null, 2);
        $this->laporan('F-project', 'project');
        $this->laporan('G-pending', 'pemasangan', null, null, 'pending');
    }

    private function laporan(string $isi, string $jenis, ?string $jenisMitra = null, ?int $customer = null, string $status = 'selesai'): void
    {
        LaporanKerja::create([
            'user_id' => 501, 'tanggal_kegiatan' => '2026-12-10', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => $jenis, 'jenis_pekerjaan_mitra' => $jenisMitra, 'customer_id' => $customer,
            'keterangan_kegiatan' => $isi, 'alamat_kegiatan' => 'Jl. Uji', 'status' => $status,
        ]);
    }

    /** Huruf awal laporan yang tampil, urut abjad. */
    private function tampil(array $query): string
    {
        $r = $this->masuk(1, 'superadmin', 'Super')->get(route('laporan-admin.index', $query))->assertOk();

        return collect($r->viewData('laporan')->items())->map(fn ($l) => $l->keterangan_kegiatan[0])->sort()->implode('');
    }

    public function test_jenis_mencakup_laporan_biasa_dan_mitra(): void
    {
        $this->assertSame('ABCDEF', $this->tampil([]));
        $this->assertSame('AB', $this->tampil(['pekerjaan' => 'pemasangan']));
        $this->assertSame('CD', $this->tampil(['pekerjaan' => 'perbaikan']));
        $this->assertSame('F', $this->tampil(['pekerjaan' => 'project']));
        $this->assertSame('E', $this->tampil(['pekerjaan' => 'kosong']));
        $this->assertSame('', $this->tampil(['pekerjaan' => 'migrasi']));
    }

    public function test_bisa_dipisah_biasa_atau_mitra(): void
    {
        $this->assertSame('A', $this->tampil(['pekerjaan' => 'pemasangan', 'kelompok' => 'biasa']));
        $this->assertSame('B', $this->tampil(['pekerjaan' => 'pemasangan', 'kelompok' => 'mitra']));
        $this->assertSame('ACF', $this->tampil(['kelompok' => 'biasa']));
        $this->assertSame('BDE', $this->tampil(['kelompok' => 'mitra']));
        // digabung dengan filter lain
        $this->assertSame('B', $this->tampil(['pekerjaan' => 'pemasangan', 'mitra' => 2]));
        $this->assertSame('A', $this->tampil(['pekerjaan' => 'pemasangan', 'jenis' => 'pemasangan']));
    }

    public function test_tautan_lama_dan_nilai_asing(): void
    {
        $this->assertSame('B', $this->tampil(['jenis_mitra' => 'pemasangan']));
        $this->assertSame('E', $this->tampil(['jenis_mitra' => 'kosong']));
        $this->assertSame('ABCDEF', $this->tampil(['pekerjaan' => 'ngawur', 'kelompok' => 'x']));
        $this->assertSame('ABCDEF', $this->tampil(['pekerjaan' => ['pemasangan'], 'kelompok' => ['mitra']]));
    }

    public function test_pilihan_tampil_dan_terbawa_ke_halaman_berikutnya(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->laporan("H$i", 'pemasangan');
        }
        $this->masuk(1, 'superadmin', 'Super')->get(route('laporan-admin.index', ['pekerjaan' => 'pemasangan', 'kelompok' => 'biasa']))->assertOk()
            ->assertSee('<option value="pemasangan" selected', false)->assertSee('<option value="biasa" selected', false)
            ->assertDontSee('name="jenis_mitra"', false)
            ->assertSee('pekerjaan=pemasangan&amp;kelompok=biasa&amp;page=2', false);
    }

    public function test_filter_terkunci_dipakai_lagi_dan_pencarian_di_dalamnya(): void
    {
        $url = fn (array $q = []) => route('laporan-admin.index', $q);
        $huruf = fn ($r) => collect($r->viewData('laporan')->items())->map(fn ($l) => $l->keterangan_kegiatan[0])->sort()->implode('');
        $this->masuk(1, 'superadmin', 'Super');

        $r = $this->get($url(['filter' => '', 'pekerjaan' => 'pemasangan', 'kelompok' => '', 'mitra' => '', 'kunci' => '1']))->assertOk()->assertSee('Terkunci');
        $this->withCookie('kunci_filter_laporan', $r->getCookie('kunci_filter_laporan')->getValue());

        // dibuka tanpa pilihan: filter terkunci terpasang, pencarian hanya di dalamnya
        $this->assertSame('AB', $huruf($this->get($url())->assertSee('Terkunci')->assertSee('<option value="pemasangan" selected', false)));
        $this->assertSame('B', $huruf($this->get($url(['search' => 'mitra-pasang']))));
        $this->assertSame('', $huruf($this->get($url(['search' => 'C-biasa']))->assertSee('di filter yang terkunci')->assertSee('Buka kunci dan cari')));

        // tautan dashboard tidak ikut tersaring dan tidak mengubah kunci
        \Illuminate\Support\Facades\Cookie::flushQueuedCookies(); // di tes, antrean cookie terbawa antar permintaan
        $this->assertSame('ABCDEF', $huruf($this->get($url(['dari' => '2026-12-01', 'sampai' => '2026-12-31']))->assertDontSee('Terkunci')->assertCookieMissing('kunci_filter_laporan')));

        // mengubah pilihan memperbarui kunci; akun lain di perangkat yang sama tidak memakainya
        $r = $this->get($url(['filter' => '', 'pekerjaan' => 'perbaikan', 'kelompok' => 'biasa', 'mitra' => '']))->assertSee('Terkunci');
        $this->assertStringContainsString('"pekerjaan":"perbaikan","kelompok":"biasa"', $r->getCookie('kunci_filter_laporan')->getValue());
        $this->masuk(9, 'superadmin', 'Lain');
        $this->assertSame('ABCDEF', $huruf($this->get($url())->assertDontSee('Terkunci')));

        // buka kunci
        $this->masuk(1, 'superadmin', 'Super');
        $this->get($url(['pekerjaan' => 'pemasangan', 'kunci' => '0']))->assertDontSee('Terkunci')->assertCookieExpired('kunci_filter_laporan');
    }

    public function test_cookie_kunci_rusak_diabaikan(): void
    {
        foreach (['bukan json', '{"user":1,"filter":"x"}', '{"user":1,"filter":{"pekerjaan":["a"],"status":"pending"}}'] as $isi) {
            $this->withCookie('kunci_filter_laporan', $isi);
            $this->assertSame('ABCDEF', $this->tampil([]));
        }
    }
}

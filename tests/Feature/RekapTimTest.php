<?php

namespace Tests\Feature;

use App\Models\KpiNilai;
use App\Models\KpiPeriode;
use App\Models\LaporanKerja;
use App\Models\Peran;
use App\Models\Teknisi;
use App\Models\User;
use App\Services\HakAkses;
use App\Services\Performa\RekapTim;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Rekap bulanan KPI & performa tim yang siap dicetak / disimpan PDF (docs/RANCANGAN-PERFORMA.md §7). */
class RekapTimTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));
        $this->palsukanApi(['/api/get-barang' => Http::response([
            ['id' => 1, 'nama_barang' => 'Kabel Fiber 1c', 'kategori' => ['nama_kategori' => 'Kabel', 'satuan' => 'm']],
        ])]);
        foreach ([901 => 'Tono', 902 => 'Tini', 910 => 'Magang'] as $id => $nama) {
            User::forceCreate(['id' => $id, 'name' => $nama, 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => 'staff', 'status' => 'aktif']);
        }
        foreach (['analis' => ['performa.lihat'], 'hrd' => ['gaji'], 'bos' => ['gaji', 'performa.lihat']] as $kode => $izin) {
            Peran::create(['kode' => $kode, 'nama' => $kode, 'portal' => 'admin', 'izin' => $izin]);
        }
        HakAkses::resetCache();
    }

    private function laporan(string $tanggal, int $oleh, int $menit, int $meter = 0, array $rekan = [], string $status = 'selesai'): void
    {
        $l = LaporanKerja::forceCreate(['user_id' => $oleh, 'tanggal_kegiatan' => $tanggal, 'tanggal_selesai' => $tanggal, 'jam_mulai' => '08:00:00',
            'jam_selesai' => Carbon::parse('08:00')->addMinutes($menit)->format('H:i:s'), 'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'cek',
            'status' => $status, 'barang' => $meter ? json_encode([['id' => 1, 'jumlah' => $meter]]) : null]);
        foreach ($rekan as $r) {
            Teknisi::create(['teknisi_id' => $r, 'helper' => 0, 'laporan_id' => $l->id]);
        }
    }

    private function kpi(string $bulan, array $nilai, string $status = 'draf', ?string $divisi = null): void
    {
        $kp = KpiPeriode::create(['periode' => $bulan, 'status' => $status, 'rupiah_per_poin' => 1000, 'dihitung_at' => now(), 'dikunci_at' => $status === 'terkunci' ? now() : null]
            + ($divisi ? ['divisi' => $divisi] : []));
        foreach ($nilai as $uid => $n) {
            KpiNilai::create(['kpi_periode_id' => $kp->id, 'user_id' => $uid, 'nama' => User::find($uid)->name, 'peran' => 'staff', 'kelompok' => 'teknisi',
                'nilai_sistem' => $n, 'nilai_akhir' => $n, 'insentif' => $n * 1000,
                'rincian' => ['skema' => ['id' => 1, 'kode' => 'teknisi', 'nama' => 'Teknisi lapangan'], 'bobot' => ['kecepatan' => 30, 'kualitas' => 70],
                    'komponen' => ['kecepatan' => 25.5, 'kualitas' => 60], 'bonus' => 2, 'pengurangan' => ['telat' => 1.5]]]);
        }
    }

    public function test_tiap_izin_hanya_melihat_bagiannya(): void
    {
        $this->kpi('2026-11', [901 => 88]);
        $this->assertContains($this->masuk(970, 'staff')->get('/rekap-tim')->getStatusCode(), [302, 403]);
        // ?bagian= tidak bisa dipakai menembus izin
        $this->masuk(971, 'analis')->get('/rekap-tim?bagian=kpi&insentif=1&bulan=2026-11')->assertOk()->assertSee('id="rekapPerforma"', false)
            ->assertDontSee('id="rekapKpi"', false)->assertDontSee('88.000')->assertDontSee('Tampilkan insentif');
        $this->masuk(972, 'hrd')->get('/rekap-tim?bagian=performa&bulan=2026-11')->assertOk()->assertSee('id="rekapKpi"', false)->assertDontSee('id="rekapPerforma"', false);
        $this->masuk(973, 'bos')->get('/rekap-tim?bulan=2026-11')->assertOk()->assertSee('id="rekapKpi"', false)->assertSee('id="rekapPerforma"', false);
        $this->masuk(973, 'bos')->get('/rekap-tim?bulan=2026-11&bagian=kpi')->assertDontSee('id="rekapPerforma"', false);
    }

    public function test_kpi_per_skema_dengan_bulan_lalu_dan_insentif_atas_pilihan(): void
    {
        $this->kpi('2026-10', [901 => 70]);
        $this->kpi('2026-11', [901 => 88, 902 => 92], 'terkunci');
        $this->kpi('2026-12', [910 => 11], 'draf', 'magang');
        $this->assertSame('2026-11', RekapTim::bulanBawaan(true)->format('Y-m')); // periode magang tidak dipakai

        $r = $this->masuk(972, 'hrd')->get('/rekap-tim')->assertOk()->assertSee('<title>Rekap KPI - November 2026</title>', false)
            ->assertSee('Nilai final, dikunci')->assertSee('Teknisi lapangan')->assertSeeInOrder(['Tini', '92', 'Tono', '88', '70'])->assertDontSee('88.000');
        $this->assertSame([90.0, 70.0, 2], [$r['kpi']['rata'], $r['kpi']['rata_lalu'], $r['kpi']['orang']]);
        $this->masuk(972, 'hrd')->get('/rekap-tim?insentif=1')->assertSee('Rp 88.000')->assertSee('Rp 180.000');
        $this->masuk(972, 'hrd')->get('/rekap-tim?bulan=2026-10')->assertSee('DRAF, nilai masih bisa berubah');
        $this->masuk(972, 'hrd')->get('/rekap-tim?bulan=2026-09')->assertOk()->assertSee('KPI September 2026 belum dihitung');
    }

    public function test_performa_hanya_menghitung_bulan_rekap(): void
    {
        $this->laporan('2026-10-31', 901, 60);
        $this->laporan('2026-11-01', 901, 60, 150, [902]);
        $this->laporan('2026-11-30', 901, 90, 10);          // di bawah 15 m: bukan tarik kabel
        $this->laporan('2026-11-15', 910, 30);              // akun bersama: masuk total tim, tidak ditampilkan sebagai orang
        $this->laporan('2026-11-16', 901, 30, 0, [], 'pending');
        $this->laporan('2026-12-01', 901, 60);

        $p = RekapTim::performa(Carbon::parse('2026-11-01'), 6, 'sendiri');
        $this->assertSame([3, 240.0, 150.0], [$p['tim']['laporan'], $p['tim']['menit'], $p['tim']['meter']]);
        $this->assertSame(['laporan' => 2, 'menit' => 150.0, 'meter' => 150.0], $p['orang'][901]['kerja']);
        $this->assertSame(150.0, $p['orang'][902]['kerja']['meter']);
        $this->assertArrayNotHasKey(910, $p['orang']->all());
        $this->assertSame(3, $p['orang'][901]['cepat']['laporan']); // kecepatan: 6 bulan sampai akhir November, bukan Desember
        $this->masuk(971, 'analis')->get('/rekap-tim?bulan=2026-11')->assertOk()->assertSeeInOrder(['Tini', 'Tono'])->assertSee('Khusus manajemen');
    }

    public function test_masukan_aneh_gudang_mati_dan_data_kosong_tetap_aman(): void
    {
        $this->palsukanApi(['/api/get-barang' => Http::response('rusak', 500)]);
        $this->laporan('2026-11-05', 901, 60, 100);
        foreach (['bulan=2027-05', 'bulan=2026-13', 'bulan[]=x', 'bagian[]=x&rentang=99&kelompok=<b>', 'bulan=2020-01'] as $q) {
            $this->masuk(973, 'bos')->get('/rekap-tim?' . $q)->assertOk();
        }
        $this->masuk(973, 'bos')->get('/rekap-tim?bulan=2026-11')->assertSee('1 barang belum terbaca dari Gudang');
    }

    public function test_tombol_rekap_ada_di_kpi_dan_performa(): void
    {
        $this->kpi('2026-11', [901 => 88]);
        $this->masuk(973, 'bos')->get('/kpi')->assertOk()->assertSee(route('rekap-tim'));
        $this->masuk(973, 'bos')->get('/kpi/' . KpiPeriode::value('id'))->assertOk()->assertSee(route('rekap-tim', ['bulan' => '2026-11']));
        $this->masuk(973, 'bos')->get('/performa-teknisi')->assertOk()->assertSee(route('rekap-tim'));
    }
}

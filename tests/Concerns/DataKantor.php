<?php

namespace Tests\Concerns;

use App\Models\AbsenArea;
use App\Models\Absensi;
use App\Models\Biaya;
use App\Models\Kendaraan;
use App\Models\LaporanKendaraan;
use App\Models\LaporanKerja;
use App\Models\Tagihan;
use App\Models\Teknisi;
use App\Services\JadwalKerja;
use App\Services\PengaturanTagihan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Data uji bersama: tiga teknisi bergaji, tiga kendaraan, laporan mitra, kantor (area absensi), dan absennya. */
trait DataKantor
{
    protected array $kendaraan = [];

    private int $hari = 0;

    protected function siapkanKantor(): void
    {
        JadwalKerja::reset(); // jadwal dari tes sebelumnya tidak terbawa
        $this->palsukanApi(['/api/get-customer' => Http::response([['id' => 7, 'mitra_id' => 700, 'nama' => 'Mitra Uji', 'hp' => '0811']])]);
        $gaji = ['jenis' => 'tambah', 'jumlah' => 0, 'aktif' => 1];
        $pokok = DB::table('item_gaji')->insertGetId($gaji + ['nama' => 'Gaji pokok', 'dasar_tarif_jam' => 1, 'dasar_lembur' => 1, 'dasar_libur' => 1, 'transport_harian' => 0]);
        $transport = DB::table('item_gaji')->insertGetId($gaji + ['nama' => 'Transport', 'dasar_tarif_jam' => 0, 'dasar_lembur' => 0, 'dasar_libur' => 0, 'transport_harian' => 1]);
        foreach ([501 => 2080000, 502 => 1664000, 503 => 2496000] as $id => $jumlah) { // Rp10.000, Rp8.000, Rp12.000 per jam
            DB::table('gaji_detail_default')->insert(['teknisi_id' => $id, 'item_gaji_id' => $pokok, 'jenis' => 'tambah', 'jumlah' => $jumlah, 'aktif' => 1]);
            DB::table('gaji_detail_default')->insert(['teknisi_id' => $id, 'item_gaji_id' => $transport, 'jenis' => 'tambah', 'jumlah' => 30000, 'aktif' => 1]);
            DB::table('users')->insert(['id' => $id, 'name' => 'Teknisi ' . $id, 'role' => 'staff', 'email' => "u{$id}@uji.test", 'password' => 'x']);
            $this->penggunaGudang[$id] = ['name' => 'Teknisi ' . $id, 'role' => 'staff'];
        }
        $k = fn ($nama, $isi) => Kendaraan::create($isi + ['nama' => $nama, 'jenis' => 'Motor', 'kepemilikan' => 'pribadi', 'konsumsi_bbm' => 40, 'harga_bbm' => 10000, 'aktif' => true]);
        $this->kendaraan = [
            'kantor' => $k('Motor Kantor', ['kepemilikan' => 'kantor']),
            'pribadi' => $k('Motor Pribadi', ['penyusutan_per_km' => 100]),
            'mobil' => $k('Mobil Pribadi', ['jenis' => 'Mobil', 'konsumsi_bbm' => 0, 'harga_bbm' => 0]),
        ];
        PengaturanTagihan::simpan(['tagihan_baru_aktif' => '1']);
    }

    protected function biaya($jarak, array $isi = []): Biaya
    {
        return Biaya::updateOrCreate(['customer_id' => 7], $isi + ['jam_kerja' => 0, 'jam_lembur' => 0, 'kabel' => 0, 'transport' => 12000, 'jarak_tempuh' => $jarak]);
    }

    /** @param array<int, ?string> $tim user_id => kunci kendaraan / null (bersama); orang pertama = pelapor. [] = laporan lama tanpa kendaraan per orang */
    protected function laporan(array $tim, array $isi = []): LaporanKerja
    {
        $l = LaporanKerja::create($isi + [
            'user_id' => array_key_first($tim) ?? 501, 'tanggal_kegiatan' => '2026-11-' . str_pad((string) ++$this->hari, 2, '0', STR_PAD_LEFT), 'jam_mulai' => '08:00:00', 'jam_selesai' => '12:00:00',
            'jenis_kegiatan' => 'mitra', 'jenis_pekerjaan_mitra' => 'perbaikan', 'customer_id' => 7,
            'keterangan_kegiatan' => 'uji kantor', 'alamat_kegiatan' => 'Jl. Uji', 'status' => 'pending', 'kendaraan_per_orang' => $tim !== [],
        ]);
        foreach ($tim as $uid => $k) {
            $pelapor = $uid === array_key_first($tim);
            if (! $pelapor) {
                Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => $uid, 'helper' => false]);
            }
            LaporanKendaraan::create(['laporan_id' => $l->id, 'user_id' => (string) $uid, 'peran' => $pelapor ? 'pelapor' : 'teknisi', 'kendaraan_id' => $k ? $this->kendaraan[$k]->id : null]);
        }

        return $l;
    }

    protected function setujui(LaporanKerja $l, array $data = [])
    {
        return $this->masuk(1, 'superadmin')->put('/laporan-admin/' . $l->id, $data + ['status' => 'selesai'])->assertSessionHas('success');
    }

    protected function transport(LaporanKerja $l): Tagihan
    {
        return Tagihan::where('laporan_id', $l->id)->where('nama_biaya', 'like', 'Biaya Transport%')->firstOrFail();
    }

    /** Kantor pusat & cabang, dengan saklar kantor cabang hidup kecuali diminta lain. @return array{0: AbsenArea, 1: AbsenArea} */
    protected function duaKantor(string $saklar = '1'): array
    {
        PengaturanTagihan::simpan(['kantor_cabang_aktif' => $saklar]); // bawaan aplikasi: '0'
        $a = fn ($nama, $kantor, $lat) => AbsenArea::create(['nama' => $nama, 'lat' => $lat, 'lng' => 112.5, 'radius_m' => 100, 'aktif' => true, 'kantor' => $kantor]);

        return [$a('Kantor Pusat', 'pusat', -7.5), $a('Kantor Cabang', 'cabang', -7.9)];
    }

    protected function absen(int $uid, string $tanggal, int $areaId, array $isi = []): Absensi
    {
        $a = new Absensi();
        $a->forceFill($isi + ['user_id' => $uid, 'tanggal' => $tanggal, 'divisi' => 'skytama', 'masuk_at' => $tanggal . ' 07:55:00', 'masuk_area_id' => $areaId, 'masuk_sah' => 'sah', 'status' => 'hadir'])->save();

        return $a;
    }
}

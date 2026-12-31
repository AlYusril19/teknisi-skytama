<?php

namespace App\Services;

use App\Models\Biaya;
use App\Models\GajiDetailDefault;
use App\Models\HariLibur;
use App\Models\ShiftKerja;
use App\Models\LaporanKerja;
use App\Models\UserApi;

/**
 * Mesin hitung tagihan tenaga kerja & transport untuk satu laporan.
 * Dipakai untuk PRATINJAU (tanpa menyimpan) dan saat admin Accept (jika saklar aktif).
 *
 * Alur sama dengan rumus lama:
 *   - jam di dalam jam normal = Biaya Kerja, di luar = Biaya Lembur (dibulatkan ke atas per jam)
 *   - tarif per jam = komponen gaji / pembagi (default 208 = 26 x 8)
 *   - transport 1x per mitra per hari (laporan berikutnya hanya jika admin mencentang)
 * Yang baru: tingkat lembur, kalender libur otomatis, transport per orang dari komponen gaji,
 * markup, parameter perjalanan dari pengaturan, kendaraan pribadi (penyusutan).
 */
class KalkulatorTagihan
{
    private array $peringatan = [];

    /**
     * @param array $opsi shift, libur_nasional, mobil, kendaraan (jumlah), diskon, transport_mitra, transport,
     *                    transport_manual (uang transport per orang bila Biaya Transport mitra kosong & jarak di luar batas),
     *                    diskon_waktu (persen, hanya untuk ganti waktu perjalanan)
     */
    public function hitung(LaporanKerja $laporan, array $opsi = []): array
    {
        $this->peringatan = [];
        $laporan->loadMissing('teknisi', 'kendaraan');

        // ---------- jam kerja ----------
        // jam normal per orang dari jadwal shift-nya (ShiftOrang); ringkasan memakai pembuat laporan
        $jam = $this->hitungJam($laporan, $opsi['shift'] ?? null, $opsi['shift_kerja'] ?? null, null,
            $this->shiftOrang($laporan, (int) $laporan->user_id, null), JedaLaporan::bingkai($laporan, $laporan->user_id, ...KehadiranLaporan::jendela($laporan)));

        $libur = HariLibur::pada($laporan->tanggal_kegiatan);
        $centangLibur = ! empty($opsi['libur_nasional']);
        // libur_form = controller sudah menentukan libur dari kalender Hari Libur (khusus laporan mitra).
        // Tanpa itu (pemanggil lain): kalender ATAU opsi libur_nasional.
        $isLibur = ! empty($opsi['libur_form']) ? $centangLibur : ((bool) $libur || $centangLibur);
        if (! $isLibur) {
            $keteranganLibur = null;
        } else {
            $keteranganLibur = $libur
                ? (HariLibur::JENIS[$libur->jenis] ?? $libur->jenis) . ': ' . $libur->nama
                : 'Ditandai libur oleh admin';
        }

        // ---------- orang yang ikut ----------
        $orang = [];
        $pembuat = UserApi::getUserById($laporan->user_id) ?? [];
        $orang[] = ['id' => (int) $laporan->user_id, 'name' => $pembuat['name'] ?? 'User #' . $laporan->user_id, 'role' => $pembuat['role'] ?? null, 'peran' => 'Pembuat laporan'];
        foreach ($laporan->teknisi as $tag) {
            $u = UserApi::getUserById($tag->teknisi_id) ?? [];
            $orang[] = ['id' => (int) $tag->teknisi_id, 'name' => $u['name'] ?? 'User #' . $tag->teknisi_id, 'role' => $u['role'] ?? null, 'peran' => $tag->helper ? 'Helper' : 'Teknisi'];
        }

        $pembagi = PengaturanTagihan::angka('pembagi_jam');
        $tingkatLembur = PengaturanTagihan::tingkat('lembur_tingkat');
        $tingkatLibur = PengaturanTagihan::tingkat('libur_tingkat');

        // tagih = laporan mitra terdaftar (customer Billing) atau mitra tidak terdaftar
        $tagih = $laporan->ditagihkan();
        if ($laporan->isMitraLuar()) {
            // mitra tidak terdaftar: Biaya sementara dari Pengaturan Tagihan + isian admin (markup, jarak)
            $biaya = $opsi['biaya_luar'] ?? MitraLuarTagihan::biaya();
        } else {
            $biaya = $laporan->customer_id ? Biaya::where('customer_id', $laporan->customer_id)->first() : null;
            if ($laporan->customer_id && ! $biaya) {
                return $this->gagal('Harap masukkan Biaya Customer yang bersangkutan');
            }
        }

        $totalKerja = 0;
        $totalLembur = 0;
        $adaNormal = false;
        $adaLembur = false;
        $jamKhusus = false;
        $totalTransportOrang = 0;
        $perOrang = [];
        // jarak di luar batas KM: uang transport memakai Biaya mitra, bukan gaji transport (BBM & ganti waktu tetap)
        // jarak dihitung dari kantor tiap orang; [] = semua dari kantor pusat (biaya.jarak_tempuh)
        $jarakOrang = $tagih ? KantorLaporan::jarak($laporan, $biaya, $opsi['koreksi_kantor'] ?? [], $opsi['jarak_kantor'] ?? []) : [];
        $batasKm = $tagih ? BatasTransport::cek($biaya, $opsi['transport_manual'] ?? null, $jarakOrang) : null;

        foreach ($orang as $o) {
            $komponen = $this->komponenGaji($o['id'], $o['role']);
            if ($komponen->isEmpty()) {
                return $this->gagal('Komponen gaji untuk ' . $o['name'] . ' belum diatur. Harap hubungi SPV perihal input gaji.');
            }

            $tarif = [
                'kerja' => $this->jumlahKomponen($komponen, 'dasar_tarif_jam') / $pembagi,
                'lembur' => $this->jumlahKomponen($komponen, 'dasar_lembur') / $pembagi,
                'libur' => $this->jumlahKomponen($komponen, 'dasar_libur') / $pembagi,
            ];

            // jam per orang (tim susulan / pulang lebih awal); tanpa data khusus = jam laporan
            $rentang = $this->rentangOrang($laporan, $o['id']);
            $jeda = JedaLaporan::bingkai($laporan, $o['id'], ...($rentang ?? KehadiranLaporan::jendela($laporan))); // waktu tunda / break
            $jamO = $this->hitungJam($laporan, $opsi['shift'] ?? null, $opsi['shift_kerja'] ?? null, $rentang,
                $this->shiftOrang($laporan, $o['id'], $rentang), $jeda);
            if ($rentang) {
                $jamKhusus = true;
            }
            $adaNormal = $adaNormal || $jamO['normal'] > 0;
            $adaLembur = $adaLembur || $jamO['lembur'] > 0;

            if ($isLibur) {
                // jam dihitung berurutan dengan tingkat libur; jam normal -> Biaya Kerja, sisanya -> Biaya Lembur
                $kerja = $this->biayaBertingkat($jamO['normal'], 0, $tingkatLibur, $tarif['libur']);
                $lembur = $this->biayaBertingkat($jamO['lembur'], $jamO['normal'], $tingkatLibur, $tarif['libur']);
            } else {
                $kerja = $jamO['normal'] * $tarif['kerja'];
                $lembur = $this->biayaBertingkat($jamO['lembur'], 0, $tingkatLembur, $tarif['lembur']);
            }

            $transport = $this->komponenTransport($komponen);
            $sumberTransport = 'komponen gaji';
            if ($batasKm['orang'][(string) $o['id']] ?? ! empty($batasKm['di_luar'])) {
                $transport = $batasKm['transport'];
                $sumberTransport = 'Biaya mitra (di luar batas KM)';
            } elseif ($tagih && $transport <= 0) {
                $transport = (float) ($biaya->transport ?? 0);
                $sumberTransport = 'Biaya mitra (fallback)';
                $this->peringatan[] = $o['name'] . ' belum punya komponen transport harian; dipakai transport dari halaman Biaya (Rp ' . number_format($transport, 0, ',', '.') . ').';
            }

            $totalKerja += $kerja;
            $totalLembur += $lembur;
            $totalTransportOrang += $transport;

            $perOrang[] = [
                'nama' => $o['name'],
                'peran' => $o['peran'],
                'jam_normal' => $jamO['normal'],
                'jam_lembur' => $jamO['lembur'],
                'jam_hadir' => $rentang ? $rentang[0]->format('d/m H:i') . '–' . $rentang[1]->format('d/m H:i') : null,
                'tarif_per_jam' => round($tarif['kerja']),
                'tarif_lembur_dasar' => round($tarif['lembur']),
                'tarif_libur_dasar' => round($tarif['libur']),
                'biaya_kerja' => round($kerja),
                'biaya_lembur' => round($lembur),
                'transport' => round($transport),
                'sumber_transport' => $sumberTransport,
            ] + ($jeda ? ['tunda_menit' => intdiv(JedaLaporan::jumlah($jeda), 60)] : []);
        }

        // ---------- markup & diskon ----------
        $markup = ($biaya && $biaya->markup_persen !== null)
            ? (float) $biaya->markup_persen
            : PengaturanTagihan::angka('markup_persen');
        $faktorMarkup = 1 + $markup / 100;
        $totalKerja *= $faktorMarkup;
        $totalLembur *= $faktorMarkup;

        $diskon = (float) ($opsi['diskon'] ?? 0);
        // nilai sebelum diskon (dicatat untuk finance; tidak memengaruhi total)
        [$kerjaAsli, $lemburAsli, $transportOrangAsli] = [$totalKerja, $totalLembur, $totalTransportOrang];
        $comment = count($orang) > 1 ? ' ' . count($orang) . 'x' : '';
        if ($diskon > 0) {
            $faktorDiskon = (100 - $diskon) / 100;
            $totalKerja *= $faktorDiskon;
            $totalLembur *= $faktorDiskon;
            $totalTransportOrang *= $faktorDiskon;
            $comment .= ' (' . $diskon . '% Off)';
        }

        // ---------- perjalanan ----------
        $perjalanan = $this->biayaPerjalanan($laporan, $biaya, $opsi, $jarakOrang);
        $totalTransport = $tagih ? $totalTransportOrang + $perjalanan['total'] : 0;
        $transportAsli = $tagih ? $transportOrangAsli + $perjalanan['total'] + ($perjalanan['potongan_waktu'] ?? 0) : 0;

        $sudahAdaTransport = $tagih ? LaporanKerja::samaPelanggan($laporan)
            ->whereDate('tanggal_kegiatan', $laporan->tanggal_kegiatan)
            ->where('user_id', $laporan->user_id)
            ->where('status', 'selesai')
            ->where('id', '!=', $laporan->id)
            ->whereHas('tagihan', fn ($q) => $q->where('nama_biaya', 'like', '%Transport%'))
            ->exists() : false;

        // ---------- baris tagihan ----------
        $dasar = [
            'mesin' => 'v2',
            'jam_normal' => $jam['normal'],
            'jam_lembur' => $jam['lembur'],
            'jam_normal_batas' => $jam['batas'],
            'hari_libur' => $keteranganLibur,
            'markup_persen' => $markup,
            'diskon_persen' => $diskon,
            'orang' => $perOrang,
            'jam_per_orang' => $jamKhusus,
        ];

        $baris = [];
        if ($adaNormal) {
            $baris[] = ['nama' => 'Biaya Kerja' . $comment, 'total' => round($totalKerja), 'sebelum_diskon' => round($kerjaAsli), 'rincian' => $dasar + ['jenis' => 'kerja']];
        }
        if ($adaLembur) {
            $baris[] = ['nama' => 'Biaya Lembur' . $comment, 'total' => round($totalLembur), 'sebelum_diskon' => round($lemburAsli), 'rincian' => $dasar + [
                'jenis' => 'lembur',
                'tingkat' => $isLibur ? $tingkatLibur : $tingkatLembur,
            ]];
        }

        $rincianTransport = [
            'mesin' => 'v2',
            'jenis' => 'transport',
            'transport_orang' => round($totalTransportOrang),
            'orang' => array_map(fn ($p) => ['nama' => $p['nama'], 'transport' => $p['transport'], 'sumber' => $p['sumber_transport']], $perOrang),
            'perjalanan' => $perjalanan,
            'diskon_persen' => $diskon,
        ] + (! empty($batasKm['di_luar']) ? ['batas_transport' => array_diff_key($batasKm, ['pesan' => 1])] : []);
        $transportOtomatis = $tagih && (! $sudahAdaTransport || ! empty($opsi['transport_mitra']));
        if ($transportOtomatis) {
            $baris[] = ['nama' => 'Biaya Transport', 'total' => round($totalTransport), 'sebelum_diskon' => round($transportAsli), 'rincian' => $rincianTransport];
            if ($batasKm) {
                $this->peringatan[] = $batasKm['pesan'];
            }
        } elseif ($tagih && $sudahAdaTransport) {
            $this->peringatan[] = 'Transport ke mitra ini sudah ditagihkan hari ini. Centang "Transport Mitra" jika memang perlu ditagih lagi.';
            if ($catatan = KantorLaporan::catatanTransport($laporan, $opsi['koreksi_kantor'] ?? [])) {
                $this->peringatan[] = $catatan;
            }
        }
        if (! empty($opsi['transport'])) {
            $baris[] = ['nama' => 'Biaya Transport' . $comment, 'total' => round($totalTransport), 'sebelum_diskon' => round($transportAsli), 'rincian' => $rincianTransport];
        }

        return [
            'ok' => true,
            'error' => null,
            'baris' => $baris,
            'total' => array_sum(array_column($baris, 'total')),
            'peringatan' => $this->peringatan,
            'ringkasan' => [
                'jam_normal' => $jam['normal'],
                'jam_lembur' => $jam['lembur'],
                'jam_normal_batas' => $jam['batas'],
                'hari_libur' => $keteranganLibur,
                'markup_persen' => $markup,
                'orang' => $perOrang,
                'perjalanan' => $perjalanan,
                'transport_sudah_ada' => $sudahAdaTransport,
            ],
        ];
    }

    /**
     * Pembagian jam normal & lembur — logika sama dengan rumus lama di LaporanKerjaAdminController::update.
     */
    /** Shift orang ini dari jadwalnya; null bila gagal (dipakai jam normal bawaan seperti dulu). */
    private function shiftOrang(LaporanKerja $laporan, int $uid, ?array $rentang): ?array
    {
        try {
            return ShiftOrang::untuk($laporan, $uid, ...($rentang ?? KehadiranLaporan::jendela($laporan)));
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function hitungJam(LaporanKerja $laporan, ?string $shift, ?ShiftKerja $shiftKerja = null, ?array $rentang = null, ?array $so = null, array $jeda = []): array
    {
        // $rentang = [mulai, selesai] milik satu orang; null = jam laporan
        // $jeda = waktu tunda (JedaLaporan::bingkai), dipotong dari jam normal / lembur tempat ia terjadi, sebelum dibulatkan ke atas
        $jam = fn ($a, $b) => (int) ceil(JedaLaporan::bersih($a, $b, $jeda) / 3600);
        $mulaiKerja = strtotime($rentang ? $rentang[0]->format('H:i:s') : $laporan->jam_mulai);
        $batasMulai = strtotime(PengaturanTagihan::get('jam_normal_mulai') . ':00');
        $batasSelesai = $shift
            ? strtotime($shift) + (int) round(PengaturanTagihan::angka('durasi_shift_jam') * 3600)
            : strtotime(PengaturanTagihan::get('jam_normal_selesai') . ':00');
        if ($shiftKerja) { // shift dari menu Shift Kerja: jam normal = jam di dalam shift
            [$batasMulai, $batasSelesai] = $shiftKerja->jendela($mulaiKerja);
        }
        if ($so && $so['batas']) { // jadwal shift orang ini sendiri (ShiftOrang)
            [$batasMulai, $batasSelesai] = $so['batas'];
        }

        // durasi asli dari tanggal mulai s/d tanggal selesai (bisa lewat hari);
        // jam setelah batas shift di hari pertama = lembur, termasuk yang masuk hari berikutnya
        $selesaiKerja = $mulaiKerja + ($rentang ? $rentang[1]->getTimestamp() - $rentang[0]->getTimestamp() : $laporan->durasiDetik());

        if ($so && $so['batas'] === null && $so['jenis'] !== 'tanpa_jadwal') {
            // masuk saat hari liburnya sendiri / tidak ada jam kerja hari itu: semua jam lembur
            return ['normal' => 0, 'lembur' => max(0, $jam($mulaiKerja, $selesaiKerja)), 'batas' => $so['label']];
        }
        if ($so && $so['jenis'] === 'luar') { // datang sebelum shift-nya: di dalam shift = normal, di luar = lembur
            [$dalam, $luar] = ShiftOrang::pisah($mulaiKerja, $selesaiKerja, $so['batas'], $jeda);

            return ['normal' => (int) ceil($dalam / 3600), 'lembur' => (int) ceil($luar / 3600), 'batas' => $so['label']];
        }

        if ($mulaiKerja >= $batasMulai && $mulaiKerja <= $batasSelesai) {
            if ($selesaiKerja <= $batasSelesai && $selesaiKerja >= $batasMulai) {
                $normal = $jam($mulaiKerja, $selesaiKerja);
                $lembur = 0;
            } else {
                $normal = $jam($mulaiKerja, $batasSelesai);
                $lembur = $jam($batasSelesai, $selesaiKerja);
            }
        } else {
            $normal = 0;
            $lembur = $jam($mulaiKerja, $selesaiKerja);
        }

        return [
            'normal' => max(0, $normal),
            'lembur' => max(0, $lembur),
            'batas' => ($so && $so['batas'] ? $so['label'] : ($shiftKerja ? $shiftKerja->nama . ' ' : '') . date('H:i', $batasMulai) . '–' . date('H:i', $batasSelesai)),
        ];
    }

    /** [mulai, selesai] khusus seseorang, atau null bila ia ikut jam laporan. */
    private function rentangOrang(LaporanKerja $laporan, $userId): ?array
    {
        try {
            if (! KehadiranLaporan::adaJamKhusus($laporan)) {
                return null;
            }
            $b = KehadiranLaporan::baris($laporan)->get((string) $userId);

            return $b && $b->selesai && $b->mulai && $b->selesai->gt($b->mulai) ? [$b->mulai->copy(), $b->selesai->copy()] : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Biaya untuk $jumlahJam jam, dimulai setelah jam ke-$offset, dengan pengali bertingkat. */
    private function biayaBertingkat(int $jumlahJam, int $offset, array $tingkat, float $tarif): float
    {
        $total = 0;
        for ($i = 1; $i <= $jumlahJam; $i++) {
            $total += PengaturanTagihan::pengaliJamKe($tingkat, $offset + $i) * $tarif;
        }

        return $total;
    }

    /** Komponen gaji aktif: khusus staff, jika tidak ada pakai per role (sama dengan aturan lama). */
    private function komponenGaji(int $userId, ?string $role)
    {
        $staff = GajiDetailDefault::with('itemGaji')->where('teknisi_id', $userId)->where('aktif', 1)->get();
        if ($staff->isNotEmpty()) {
            return $staff;
        }

        return $role
            ? GajiDetailDefault::with('itemGaji')->where('role', $role)->where('aktif', 1)->get()
            : collect();
    }

    private function sifat($detail, string $kunci): bool
    {
        $item = $detail->itemGaji;
        if (! $item || $item->{$kunci} === null) {
            // item lama tanpa sifat: ikut tarif/lembur/libur, bukan transport (sama seperti rumus lama)
            return $kunci !== 'transport_harian';
        }

        return (bool) $item->{$kunci};
    }

    private function jumlahKomponen($komponen, string $sifat): float
    {
        $total = 0;
        foreach ($komponen as $d) {
            if ($this->sifat($d, 'transport_harian') || ! $this->sifat($d, $sifat)) {
                continue;
            }
            $total += $d->jenis === 'potong' ? -(float) $d->jumlah : (float) $d->jumlah;
        }

        return $total;
    }

    private function komponenTransport($komponen): float
    {
        $total = 0;
        foreach ($komponen as $d) {
            if ($this->sifat($d, 'transport_harian')) {
                $total += $d->jenis === 'potong' ? -(float) $d->jumlah : (float) $d->jumlah;
            }
        }

        return max(0, $total);
    }

    /** Tarif kerja per jam dari komponen gaji (null = belum diatur). Dipakai ganti waktu perjalanan. */
    public function tarifKerjaPerJam(int $userId, ?string $role): ?float
    {
        $komponen = $this->komponenGaji($userId, $role);
        if ($komponen->isEmpty()) {
            return null;
        }

        return $this->jumlahKomponen($komponen, 'dasar_tarif_jam') / PengaturanTagihan::angka('pembagi_jam');
    }

    /** Biaya kendaraan + ganti waktu perjalanan per orang (lihat KendaraanLaporan::rumus). */
    private function biayaPerjalanan(LaporanKerja $laporan, ?Biaya $biaya, array $opsi, array $jarakOrang): array
    {
        $hasil = KendaraanLaporan::rumus($laporan, $biaya, true, $opsi['koreksi_kendaraan'] ?? [], [
            'mobil' => ! empty($opsi['mobil']),
            'jumlah' => (int) ($opsi['kendaraan'] ?? 1),
        ], $jarakOrang);
        foreach ($hasil['peringatan'] as $p) {
            $this->peringatan[] = $p;
        }
        // diskon khusus ganti waktu, diisi admin per laporan; kendaraan (BBM) tidak ikut
        $persen = max(0.0, min(100.0, (float) ($opsi['diskon_waktu'] ?? 0)));
        if ($persen > 0 && $hasil['total_waktu'] > 0) {
            $potongan = round($hasil['total_waktu'] * $persen / 100);
            $rp = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.');
            $hasil['diskon_waktu_persen'] = $persen;
            $hasil['potongan_waktu'] = $potongan;
            $hasil['total'] -= $potongan;
            $hasil['catatan_diskon'] = 'Ganti waktu perjalanan ' . $rp($hasil['total_waktu']) . ', diskon ' . str_replace('.', ',', (string) $persen) . '% = -' . $rp($potongan);
        }

        return $hasil;
    }

    private function gagal(string $pesan): array
    {
        return ['ok' => false, 'error' => $pesan, 'baris' => [], 'total' => 0, 'peringatan' => $this->peringatan, 'ringkasan' => []];
    }
}

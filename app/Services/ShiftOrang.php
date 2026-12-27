<?php

namespace App\Services;

use App\Models\LaporanKerja;
use App\Models\ShiftKerja;
use Carbon\Carbon;

/**
 * Jam normal (shift) tiap orang di laporan kerja, dari jadwal kerjanya sendiri (JadwalKerja, menu Jadwal Kerja).
 * Menggantikan pilihan shift tunggal di card approval (keputusan owner setelah C6): jam di luar shift orang itu = lembur,
 * dan masuk pada hari liburnya sendiri (libur / cuti / izin / sakit) = semua jam lembur.
 *
 * Hari Libur nasional bukan "libur pribadi": jam normalnya tetap shift dari jadwal tetap orang itu, supaya aturan
 * hari libur lama (jam di dalam shift × 2) tetap berlaku.
 * Orang yang belum punya jadwal sama sekali: sama dengan sebelumnya, shift otomatis dari jam mulai laporan
 * (ShiftKerja::cocokUntuk) atau jam normal bawaan.
 */
class ShiftOrang
{
    /**
     * @return array{jenis: string, batas: ?array{0: int, 1: int}, shift: ?ShiftKerja, label: string, status: ?string}
     *  jenis : shift (mulai di dalam jam kerjanya) | luar (mulai di luar jam kerjanya) | libur (hari libur pribadi) | tanpa_jadwal
     *  batas : jam normal dalam bingkai detik rumus lama, yaitu strtotime(jam mulai orang) + selisih detik.
     *          null untuk libur / luar tanpa jam kerja hari itu (semua jam lembur), atau tanpa_jadwal tanpa shift (jam normal bawaan).
     */
    public static function untuk(LaporanKerja $laporan, int $uid, Carbon $mulai, Carbon $selesai): array
    {
        $bingkai = fn (Carbon $t) => strtotime($mulai->format('H:i:s')) + ($t->getTimestamp() - $mulai->getTimestamp());

        // jadwal belum diatur (orangnya, atau tanggal itu): sama seperti sebelum revisi, shift otomatis dari jam mulai laporan
        $bawaan = function (string $alasan) use ($laporan, $mulai) {
            $s = ShiftKerja::cocokUntuk($laporan->jam_mulai);

            return ['jenis' => 'tanpa_jadwal', 'batas' => $s ? $s->jendela(strtotime($mulai->format('H:i:s'))) : null, 'shift' => $s,
                'label' => $s ? $s->label() : 'jam normal ' . PengaturanTagihan::get('jam_normal_mulai') . '–' . PengaturanTagihan::get('jam_normal_selesai'),
                'status' => null, 'alasan' => $alasan];
        };
        if (! JadwalKerja::punyaJadwal($uid)) {
            return $bawaan('belum punya jadwal shift');
        }

        // jam kerja di sekitar laporan (shift malam kemarin bisa masih berjalan), ditambah jadwal tetap pada Hari Libur nasional
        $jendela = JadwalKerja::rentang($uid, $mulai->copy()->subDay()->startOfDay(), $selesai->copy()->addDay()->endOfDay());
        foreach ([$mulai->copy()->subDay(), $mulai->copy()] as $d) {
            $r = JadwalKerja::rincianHari($uid, $d);
            if ($r && ($r['sumber'] ?? null) === 'hari_libur' && ($j = JadwalKerja::jendelaPolaHari($uid, $d))) {
                $jendela[] = $j;
            }
        }
        usort($jendela, fn ($a, $b) => $a[0] <=> $b[0]);

        $hari = JadwalKerja::rincianHari($uid, $mulai);
        $shift = $hari['shift'] ?? null;
        $memuat = collect($jendela)->first(fn ($w) => $w[0]->lte($mulai) && $w[1]->gt($mulai));
        $kena = $memuat ?? collect($jendela)->first(fn ($w) => $w[0]->lt($selesai) && $w[1]->gt($mulai));
        $label = fn ($w) => ($shift ? $shift->nama . ' ' : '') . $w[0]->format('H:i') . '–' . $w[1]->format('H:i');

        // Tanggal itu diatur bila ada isian per tanggal (admin / pengajuan / absensi), atau orangnya punya jadwal tetap mingguan
        // (form jadwal tetap menyimpan hari libur mingguan sebagai hari kosong). Tanpa keduanya = BELUM diatur, bukan libur.
        $sumber = $hari['sumber'] ?? null;
        $diatur = $hari && (! in_array($sumber, ['pola', 'hari_libur'], true) || JadwalKerja::punyaPolaTetap($uid));

        if ($memuat) {
            return ['jenis' => 'shift', 'batas' => [$bingkai($memuat[0]), $bingkai($memuat[1])], 'shift' => $shift, 'label' => $label($memuat), 'status' => 'kerja'];
        }
        if (! $diatur) {
            return $bawaan('jadwal tanggal ' . $mulai->format('d-m-Y') . ' belum diatur');
        }
        if ($kena) { // datang sebelum jam kerjanya: jam di dalam shift = normal, di luar = lembur (ShiftOrang::pisah)
            return ['jenis' => 'luar', 'batas' => [$bingkai($kena[0]), $bingkai($kena[1])], 'shift' => $shift, 'label' => $label($kena), 'status' => 'kerja'];
        }
        // libur pribadi: isian libur/cuti/izin/sakit, atau hari kosong di jadwal tetap. Hari Libur nasional yang jatuh pada hari kerja
        // tetapnya bukan libur pribadi (jendelanya sudah ikut di $jendela, aturan hari libur lama tetap berlaku).
        if ($hari && $hari['status'] !== 'kerja' && ! ($sumber === 'hari_libur' && JadwalKerja::jendelaPolaHari($uid, $mulai))) {
            return ['jenis' => 'libur', 'batas' => null, 'shift' => null, 'label' => $hari['status'], 'status' => $hari['status']];
        }

        return ['jenis' => 'luar', 'batas' => null, 'shift' => $shift,
            'label' => $hari && $hari['mulai'] ? $label([$hari['mulai'], $hari['selesai']]) : 'tidak ada jam kerja', 'status' => $hari['status'] ?? null];
    }

    /** Detik kerja di dalam jam normal [mulai, selesai] dan di luarnya (sebelum + sesudah), dikurangi waktu tunda ($jeda). */
    public static function pisah(int $mulai, int $selesai, array $batas, array $jeda = []): array
    {
        [$a, $b] = [max($mulai, $batas[0]), min($selesai, $batas[1])];
        $dalam = $b > $a ? max(0, JedaLaporan::bersih($a, $b, $jeda)) : 0;

        return [$dalam, max(0, JedaLaporan::bersih($mulai, $selesai, $jeda) - $dalam)];
    }

    /**
     * Lama lembur seseorang di laporan (detik, belum dibulatkan), dikurangi tunda. Batasnya sama dengan rumus tagihan
     * (KalkulatorTagihan::hitungJam / rumus lama); tagihan membulatkannya ke atas per jam. null = gagal dihitung.
     */
    public static function lembur(LaporanKerja $laporan, $uid): ?int
    {
        try {
            [$a, $b] = KehadiranLaporan::jamUntuk($laporan, $uid);
            $so = self::untuk($laporan, (int) $uid, $a, $b);
            $jeda = JedaLaporan::bingkai($laporan, $uid, $a, $b);
            $mulai = strtotime($a->format('H:i:s'));
            $selesai = $mulai + ($b->getTimestamp() - $a->getTimestamp());
            $semua = max(0, JedaLaporan::bersih($mulai, $selesai, $jeda));
            if ($so['batas'] === null && $so['jenis'] !== 'tanpa_jadwal') {
                return $semua; // hari liburnya sendiri / tidak ada jam kerja hari itu
            }
            if ($so['jenis'] === 'luar') {
                return self::pisah($mulai, $selesai, $so['batas'], $jeda)[1];
            }
            $baru = PengaturanTagihan::mesinBaruAktif();
            [$awal, $akhir] = $so['batas'] ?? [strtotime($baru ? PengaturanTagihan::get('jam_normal_mulai') : '06:00'),
                strtotime($baru ? PengaturanTagihan::get('jam_normal_selesai') : '17:00')];
            if ($mulai < $awal || $mulai > $akhir) {
                return $semua;
            }

            return $selesai > $akhir ? max(0, JedaLaporan::bersih($akhir, $selesai, $jeda)) : 0;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::info('Jam lembur ' . $uid . ' di laporan ' . $laporan->id . ' gagal dihitung: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Keterangan untuk card approval: anggota tim yang bekerja di luar shift-nya atau masuk saat hari liburnya,
     * dan yang belum punya jadwal. Anggota yang bekerja di dalam shift tidak ditulis.
     *
     * @return array<int, array{nama: string, jenis: string, teks: string}>
     */
    public static function keteranganTim(LaporanKerja $laporan): array
    {
        $hasil = [];
        try {
            $laporan->loadMissing('teknisi');
            $ids = collect([(int) $laporan->user_id])->merge($laporan->teknisi->pluck('teknisi_id')->map(fn ($x) => (int) $x))->unique();
            foreach ($ids as $uid) {
                [$a, $b] = KehadiranLaporan::jamUntuk($laporan, $uid);
                $s = self::untuk($laporan, $uid, $a, $b);
                $nama = KehadiranLaporan::nama($uid);
                $teks = match ($s['jenis']) {
                    'libur' => 'masuk saat ' . $s['label'] . ' → semua jam dihitung lembur',
                    'luar' => 'bekerja di luar shift-nya (' . $s['label'] . ') → jam di luar shift dihitung lembur',
                    'tanpa_jadwal' => ($s['alasan'] ?? 'belum punya jadwal shift') . ', dipakai ' . $s['label'],
                    default => null,
                };
                if ($teks) {
                    $hasil[] = ['nama' => $nama, 'jenis' => $s['jenis'], 'teks' => $teks];
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::info('Keterangan shift laporan ' . $laporan->id . ' gagal: ' . $e->getMessage());
        }

        return $hasil;
    }
}

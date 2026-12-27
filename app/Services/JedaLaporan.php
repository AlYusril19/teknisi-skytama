<?php

namespace App\Services;

use App\Models\LaporanJeda;
use App\Models\LaporanKerja;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Waktu tunda / break laporan kerja: mengurangi jam kerja (tagihan mitra, statistik).
 *
 * - Baris tanpa user_id = tunda PIC (pembuat laporan). Rekan yang tidak mengisi jamnya sendiri mengikuti jam dan tunda PIC.
 * - Orang yang mengisi jamnya sendiri (konfirmasi "Beda jam" / gabung) hanya memakai tundanya sendiri.
 * - Tunda dipotong di tempatnya: di dalam jam normal mengurangi jam normal, di jam lembur mengurangi lembur.
 * - Tunda di luar jam hadir seseorang tidak memotong jamnya; tunda yang tumpang tindih dihitung sekali.
 */
class JedaLaporan
{
    public const ALASAN = [
        'istirahat' => 'Istirahat',
        'cuaca' => 'Cuaca / hujan',
        'menunggu' => 'Menunggu barang / akses',
        'lainnya' => 'Lainnya',
    ];

    /** Batas jumlah tunda per isian. */
    public const MAKS = 20;

    /** Sumber jam (laporan_kehadiran.sumber) yang tundanya diisi orang itu sendiri. */
    public const SUMBER_SENDIRI = ['sendiri', 'gabung'];

    public static function tersedia(): bool
    {
        static $ada = null;
        if ($ada === null) {
            try {
                $ada = Schema::hasTable('laporan_jeda');
            } catch (\Throwable $e) {
                $ada = false;
            }
        }

        return $ada;
    }

    /** Semua baris tunda laporan (relasi di-cache; panggil unsetRelation('jeda') setelah mengubah data). */
    public static function baris(LaporanKerja $laporan): Collection
    {
        if (! $laporan->id || ! self::tersedia()) {
            return collect();
        }
        try {
            return $laporan->loadMissing('jeda')->jeda;
        } catch (\Throwable $e) {
            Log::info('Tunda laporan ' . $laporan->id . ' tidak terbaca: ' . $e->getMessage());

            return collect();
        }
    }

    /** Baris tunda yang berlaku untuk seseorang. */
    public static function milik(LaporanKerja $laporan, $userId): Collection
    {
        $semua = self::baris($laporan);
        if ($semua->isEmpty()) {
            return $semua;
        }
        $sumber = KehadiranLaporan::baris($laporan)->get((string) $userId)->sumber ?? null;
        $sendiri = in_array($sumber, self::SUMBER_SENDIRI, true) && (string) $userId !== (string) $laporan->user_id;

        return $semua->filter(fn ($j) => $sendiri ? (string) $j->user_id === (string) $userId : $j->user_id === null)->values();
    }

    /**
     * Tunda seseorang di dalam [mulai, selesai]: digabung bila tumpang tindih.
     *
     * @return array<int, array{0: int, 1: int}> pasangan timestamp
     */
    public static function rentang(LaporanKerja $laporan, $userId, Carbon $mulai, Carbon $selesai): array
    {
        return self::satukan(self::milik($laporan, $userId)->map(fn ($j) => [$j->mulai->getTimestamp(), $j->selesai->getTimestamp()])->all(),
            $mulai->getTimestamp(), $selesai->getTimestamp());
    }

    /** Lama tunda seseorang (detik) di dalam [mulai, selesai]. */
    public static function detik(LaporanKerja $laporan, $userId, Carbon $mulai, Carbon $selesai): int
    {
        return self::jumlah(self::rentang($laporan, $userId, $mulai, $selesai));
    }

    /**
     * Sama dengan rentang(), dalam bingkai detik rumus tagihan (strtotime(jam mulai orang) + selisih).
     *
     * @return array<int, array{0: int, 1: int}>
     */
    public static function bingkai(LaporanKerja $laporan, $userId, Carbon $mulai, Carbon $selesai): array
    {
        $geser = strtotime($mulai->format('H:i:s')) - $mulai->getTimestamp();

        return array_map(fn ($r) => [$r[0] + $geser, $r[1] + $geser], self::rentang($laporan, $userId, $mulai, $selesai));
    }

    /** Detik kerja dari $a ke $b setelah dikurangi tunda; tanpa tunda = $b - $a persis. */
    public static function bersih(int $a, int $b, array $jeda): int
    {
        $potong = 0;
        foreach ($jeda as [$m, $s]) {
            $potong += max(0, min($b, $s) - max($a, $m));
        }

        return $b - $a - $potong;
    }

    public static function jumlah(array $rentang): int
    {
        return array_sum(array_map(fn ($r) => $r[1] - $r[0], $rentang));
    }

    /** Potong ke [awal, akhir], urutkan, dan gabungkan yang tumpang tindih. */
    private static function satukan(array $rentang, int $awal, int $akhir): array
    {
        $rentang = array_map(fn ($r) => [max($awal, $r[0]), min($akhir, $r[1])], $rentang);
        $rentang = array_values(array_filter($rentang, fn ($r) => $r[1] > $r[0]));
        usort($rentang, fn ($a, $b) => $a[0] <=> $b[0]);
        $hasil = [];
        foreach ($rentang as $r) {
            $n = count($hasil) - 1;
            if ($n >= 0 && $r[0] <= $hasil[$n][1]) {
                $hasil[$n][1] = max($hasil[$n][1], $r[1]);
            } else {
                $hasil[] = $r;
            }
        }

        return $hasil;
    }

    // ===================== isian form =====================

    /**
     * Baca jeda[n][mulai|selesai|tanggal|alasan|catatan] dari form dan periksa terhadap jam kerja.
     * tanggal hanya diisi bila pekerjaan lebih dari 24 jam (jam yang sama bisa muncul beberapa kali).
     *
     * @return array{0: array, 1: ?string} [baris siap simpan, pesan kesalahan]
     */
    public static function bacaForm($input, Carbon $mulai, Carbon $selesai): array
    {
        $baris = [];
        foreach (is_array($input) ? $input : [] as $kunci => $j) {
            if ($kunci === '_' || ! is_array($j)) {
                continue;
            }
            $a = is_string($j['mulai'] ?? null) ? trim($j['mulai']) : '';
            $b = is_string($j['selesai'] ?? null) ? trim($j['selesai']) : '';
            if ($a === '' && $b === '') {
                continue; // baris kosong
            }
            $label = 'Waktu tunda ' . ($a ?: '?') . '–' . ($b ?: '?');
            $dari = KehadiranLaporan::petakan($a, $mulai, $selesai);
            if ($dari && ! empty($j['tanggal']) && is_string($j['tanggal']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $j['tanggal'])) {
                $dari = Carbon::parse($j['tanggal'] . ' ' . $a);
            }
            $sampai = $dari ? KehadiranLaporan::petakan($b, $mulai, $selesai, $dari) : null;
            if (! $dari || ! $sampai) {
                return [[], $label . ' belum lengkap. Isi jam mulai dan jam selesainya, atau hapus barisnya.'];
            }
            if ($dari->lt($mulai) || $sampai->gt($selesai)) {
                return [[], $label . ' di luar jam kerja ' . $mulai->format('H:i') . '–' . $selesai->format('H:i') . '.'];
            }
            $alasan = is_string($j['alasan'] ?? null) && isset(self::ALASAN[$j['alasan']]) ? $j['alasan'] : 'lainnya';
            $catatan = is_string($j['catatan'] ?? null) ? trim($j['catatan']) : '';
            $baris[] = ['mulai' => $dari, 'selesai' => $sampai, 'alasan' => $alasan, 'catatan' => $catatan === '' ? null : mb_substr($catatan, 0, 250)];
        }
        if (count($baris) > self::MAKS) {
            return [[], 'Waktu tunda maksimal ' . self::MAKS . ' kali.'];
        }
        $total = self::jumlah(self::satukan(array_map(fn ($b) => [$b['mulai']->getTimestamp(), $b['selesai']->getTimestamp()], $baris), $mulai->getTimestamp(), $selesai->getTimestamp()));
        if ($baris && $total >= $selesai->getTimestamp() - $mulai->getTimestamp()) {
            return [[], 'Waktu tunda menghabiskan seluruh jam kerja. Periksa lagi jamnya.'];
        }

        return [$baris, null];
    }

    /** Ganti seluruh tunda milik $userId (null = PIC) pada laporan. */
    public static function simpan(LaporanKerja $laporan, ?string $userId, array $baris, ?string $olehId): void
    {
        if (! self::tersedia()) {
            return;
        }
        LaporanJeda::where('laporan_id', $laporan->id)
            ->when($userId === null, fn ($q) => $q->whereNull('user_id'), fn ($q) => $q->where('user_id', $userId))
            ->delete();
        foreach ($baris as $b) {
            LaporanJeda::create($b + ['laporan_id' => $laporan->id, 'user_id' => $userId, 'diinput_oleh' => $olehId]);
        }
        $laporan->unsetRelation('jeda');
    }

    /** Isian awal form dari baris tersimpan. */
    public static function untukForm(Collection $baris): array
    {
        return $baris->sortBy('mulai')->map(fn ($j) => [
            'tanggal' => $j->mulai->toDateString(), 'mulai' => $j->mulai->format('H:i'), 'selesai' => $j->selesai->format('H:i'),
            'alasan' => $j->alasan, 'catatan' => $j->catatan,
        ])->values()->all();
    }

    // ===================== tampilan =====================

    /**
     * Daftar tunda untuk tampilan. $internal = sertakan nama orang & catatan (jangan untuk portal mitra).
     *
     * @return array<int, array{jam: string, alasan: string, lama: string, nama?: ?string, catatan?: ?string}>
     */
    public static function daftar(LaporanKerja $laporan, bool $internal = true): array
    {
        $lewatHari = $laporan->lewatHari() > 0;

        return self::baris($laporan)->sortBy('mulai')->map(function ($j) use ($internal, $lewatHari, $laporan) {
            $data = [
                'jam' => $j->mulai->format($lewatHari ? 'd/m H:i' : 'H:i') . '–' . $j->selesai->format('H:i'),
                'alasan' => self::ALASAN[$j->alasan] ?? $j->alasan,
                'lama' => self::teksDurasi($j->selesai->getTimestamp() - $j->mulai->getTimestamp()),
            ];

            return $internal ? $data + ['nama' => KehadiranLaporan::nama($j->user_id ?? $laporan->user_id), 'catatan' => $j->catatan] : $data;
        })->unique()->values()->all();
    }

    /** Jam kerja bersih PIC (jam laporan dikurangi tundanya), atau null bila PIC tidak punya tunda. */
    public static function teksBersih(LaporanKerja $laporan): ?string
    {
        $bersih = $laporan->durasiBersihDetik();

        return $bersih < $laporan->durasiDetik() ? self::teksDurasi($bersih) : null;
    }

    public static function teksDurasi(int $detik): string
    {
        $menit = intdiv(max(0, $detik), 60);
        $teks = array_filter([intdiv($menit, 60) ? intdiv($menit, 60) . ' jam' : '', $menit % 60 ? $menit % 60 . ' menit' : '']);

        return $teks ? implode(' ', $teks) : '0 menit';
    }
}

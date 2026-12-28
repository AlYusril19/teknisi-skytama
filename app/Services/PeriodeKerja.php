<?php

namespace App\Services;

use App\Models\AturanPeriode;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Periode kerja (mis. 27-26) untuk dashboard admin & teknisi. Tanggal mulainya diajukan pemegang izin `shift` dan berlaku
 * setelah disetujui superadmin / owner (perubahan mereka sendiri langsung berlaku). Lihat docs/DOKUMENTASI.md §5e.
 *
 * - Belum ada aturan yang disetujui = periode lama: TEKNISI (29-28) dan ADMIN (27-26).
 * - Aturan berlaku mulai satu bulan periode; periode sebelumnya tidak berubah.
 * - Awal periode = sehari setelah akhir periode sebelumnya, jadi pergantian aturan tidak meninggalkan celah atau hari ganda.
 * - Nama bulan: mulai tanggal 1-15 = bulan dimulainya (5 Jan - 4 Feb = Januari); 16-31 = bulan berakhirnya (27 Des - 26 Jan = Januari).
 * Tidak dipakai KPI, absensi, gaji, maupun tagihan (semuanya per bulan kalender / per laporan).
 */
class PeriodeKerja
{
    public const TEKNISI = 29;

    public const ADMIN = 27;

    /** Lama periode peralihan yang masih wajar (hari). */
    private const HARI = [10, 50];

    private const MEMO = 'periode_kerja:aturan';

    public static function tersedia(): bool
    {
        static $ada = false;
        try {
            return $ada = $ada || Schema::hasTable('periode_kerja');
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ================================================================ hitungan

    /** Aturan yang disetujui, terbaru dulu: [[berlaku 'Y-m-d', tanggal mulai], ...]. Dibaca sekali per permintaan. */
    private static function aturan(): array
    {
        $memo = request()->attributes;
        if (! $memo->has(self::MEMO)) {
            $isi = [];
            try {
                $isi = self::tersedia() ? self::susun(AturanPeriode::where('status', 'disetujui')->get()) : [];
            } catch (\Throwable $e) {
                // gagal dibaca: pakai periode lama
            }
            $memo->set(self::MEMO, $isi);
        }

        return $memo->get(self::MEMO);
    }

    private static function susun(Collection $baris): array
    {
        // bulan yang sama: yang diputus terakhir menang
        return $baris->sortBy([['berlaku', 'desc'], ['diputus_at', 'desc'], ['id', 'desc']])
            ->map(fn ($a) => [$a->berlaku->toDateString(), (int) $a->tanggal_mulai])->values()->all();
    }

    public static function reset(): void
    {
        request()->attributes->remove(self::MEMO);
    }

    /** Tanggal mulai yang berlaku untuk periode bulan ini. */
    public static function mulai(Carbon $bulan, int $bawaan, ?array $aturan = null): int
    {
        $b = $bulan->copy()->startOfMonth()->toDateString();
        foreach ($aturan ?? self::aturan() as [$berlaku, $tanggal]) {
            if ($berlaku <= $b) {
                return $tanggal;
            }
        }

        return $bawaan;
    }

    private static function akhir(Carbon $bulan, int $bawaan, ?array $aturan = null): Carbon
    {
        $n = self::mulai($bulan, $bawaan, $aturan);
        $b = $bulan->copy()->startOfMonth();
        if ($n === 1) {
            return $b->endOfMonth();
        }
        if ($n <= 15) {
            $b->addMonth();
        }

        return $b->day(min($n - 1, $b->daysInMonth))->endOfDay();
    }

    /** @return array{dari: Carbon, sampai: Carbon} */
    public static function rentang(Carbon $bulan, int $bawaan, ?array $aturan = null): array
    {
        $lalu = self::akhir($bulan->copy()->startOfMonth()->subMonth(), $bawaan, $aturan);

        return ['dari' => $lalu->addDay()->startOfDay(), 'sampai' => self::akhir($bulan, $bawaan, $aturan)];
    }

    /** Bulan periode (tanggal 1) yang memuat tanggal ini. */
    public static function memuat(Carbon $tanggal, int $bawaan): Carbon
    {
        $b = $tanggal->copy()->startOfMonth()->subMonths(2);
        while (self::akhir($b, $bawaan)->lt($tanggal)) {
            $b->addMonth();
        }

        return $b;
    }

    /** "27–26" atau "1–akhir bulan". */
    public static function teks(int $mulai): string
    {
        return $mulai === 1 ? '1–akhir bulan' : $mulai . '–' . ($mulai - 1);
    }

    /** Contoh beberapa periode bila aturan ini dipakai, untuk pratinjau: [[nama, dari, sampai, hari], ...]. */
    public static function contoh(int $mulai, Carbon $berlaku, int $jumlah = 3): array
    {
        $aturan = self::dengan($mulai, $berlaku);
        $hasil = [];
        for ($i = 0; $i < $jumlah; $i++) {
            $b = $berlaku->copy()->startOfMonth()->addMonths($i);
            $r = self::rentang($b, self::ADMIN, $aturan);
            $hasil[] = [$b, $r['dari'], $r['sampai'], $r['dari']->diffInDays($r['sampai']) + 1];
        }

        return $hasil;
    }

    private static function dengan(int $mulai, Carbon $berlaku): array
    {
        $b = $berlaku->copy()->startOfMonth()->toDateString();
        $semua = array_filter(self::aturan(), fn ($a) => $a[0] !== $b);
        $semua[] = [$b, $mulai];
        usort($semua, fn ($x, $y) => strcmp($y[0], $x[0]));

        return $semua;
    }

    // ================================================================ pengajuan

    public static function pemutus(): bool
    {
        return PersetujuanGaji::pemutus();
    }

    /** Ajukan (admin) atau terapkan langsung (superadmin / owner). */
    public static function ajukan(int $mulai, Carbon $berlaku, string $alasan): string
    {
        self::pastikan(self::tersedia(), 'Tabel periode kerja belum ada. Jalankan migrasi dulu.');
        $langsung = self::pemutus();
        $a = DB::transaction(function () use ($mulai, $berlaku, $alasan, $langsung) {
            self::pastikan(! AturanPeriode::where('status', 'menunggu')->lockForUpdate()->exists(),
                'Masih ada pengajuan yang menunggu persetujuan. Putuskan atau tarik dulu pengajuan itu.');
            self::periksa($mulai, $berlaku);
            $a = AturanPeriode::create([
                'tanggal_mulai' => $mulai, 'berlaku' => $berlaku->copy()->startOfMonth()->toDateString(), 'status' => $langsung ? 'disetujui' : 'menunggu',
                'alasan' => mb_substr(trim($alasan), 0, 255), 'diajukan_oleh' => session('user_id'), 'diajukan_nama' => session('user_name'),
            ] + ($langsung ? ['diputus_oleh' => session('user_id'), 'diputus_nama' => session('user_name'), 'diputus_at' => now()] : []));
            Audit::catat($langsung ? 'periode_kerja.ubah' : 'periode_kerja.ajukan', $a, null, $a->judul() . " ({$a->alasan})");

            return $a;
        });
        self::reset();
        if ($langsung) {
            return 'Periode kerja diperbarui.';
        }
        PembayaranTagihan::kabari(fn () => PersetujuanPembayaran::kirim(PersetujuanGaji::penerimaPemutus('shift'), "<b>Perubahan periode kerja perlu persetujuan</b>\n"
            . e($a->judul()) . "\nDiajukan: " . e($a->diajukan_nama) . "\nAlasan: " . e($a->alasan) . "\n" . route('periode-kerja.index'), true));

        return 'Perubahan diajukan ke superadmin / owner. Periode lama tetap berlaku sampai disetujui.';
    }

    public static function setujui(int $id): void
    {
        self::pastikan(self::pemutus(), 'Hanya superadmin / owner yang bisa memutuskan.');
        self::putuskan($id, 'disetujui', null, fn (AturanPeriode $a) => self::periksa($a->tanggal_mulai, $a->berlaku));
    }

    public static function tolak(int $id, string $catatan): void
    {
        self::pastikan(self::pemutus(), 'Hanya superadmin / owner yang bisa memutuskan.');
        self::putuskan($id, 'ditolak', trim($catatan));
    }

    /** Pengaju menarik pengajuannya sendiri sebelum diputus. */
    public static function tarik(int $id): void
    {
        self::putuskan($id, 'ditarik', null, fn (AturanPeriode $a) => self::pastikan((int) $a->diajukan_oleh === (int) session('user_id'),
            'Hanya pengaju yang bisa menarik pengajuan ini.'));
    }

    private static function putuskan(int $id, string $status, ?string $catatan, ?callable $syarat = null): void
    {
        $a = DB::transaction(function () use ($id, $status, $catatan, $syarat) {
            $a = AturanPeriode::whereKey($id)->lockForUpdate()->firstOrFail();
            self::pastikan($a->status === 'menunggu', 'Pengajuan ini sudah diputus sebelumnya.');
            if ($syarat) {
                $syarat($a);
            }
            $a->update(['status' => $status, 'catatan_putusan' => $catatan ? mb_substr($catatan, 0, 255) : null,
                'diputus_oleh' => session('user_id'), 'diputus_nama' => session('user_name'), 'diputus_at' => now()]);
            Audit::catat('periode_kerja.' . $status, $a, null, $a->judul() . ' ' . $status . ($catatan ? " ({$catatan})" : ''));

            return $a;
        });
        self::reset();
        if ($status !== 'ditarik') {
            PembayaranTagihan::kabari(fn () => PersetujuanPembayaran::kirim(User::whereKey($a->diajukan_oleh)->get(['id', 'id_telegram']),
                "<b>Pengajuan periode kerja {$status}</b>\n" . e($a->judul()) . "\nDiputus: " . e($a->diputus_nama)
                . ($catatan ? "\nAlasan: " . e($catatan) : '') . "\n" . route('periode-kerja.index')));
        }
    }

    public static function jumlahMenunggu(): int
    {
        return self::tersedia() ? AturanPeriode::where('status', 'menunggu')->count() : 0;
    }

    /** Aturan harus mengubah sesuatu, dan tidak boleh menghasilkan periode peralihan yang terlalu pendek / panjang. */
    private static function periksa(int $mulai, Carbon $berlaku): void
    {
        self::pastikan($mulai >= 1 && $mulai <= 31, 'Tanggal mulai harus 1 sampai 31.');
        self::pastikan(self::mulai($berlaku, self::ADMIN) !== $mulai || self::mulai($berlaku, self::TEKNISI) !== $mulai,
            'Periode itu sudah memakai tanggal mulai ' . $mulai . '.');
        $aturan = self::dengan($mulai, $berlaku);
        $titik = array_map(fn ($a) => Carbon::parse($a[0]), $aturan); // periode pertama tiap aturan = periode peralihan
        foreach ([self::ADMIN, self::TEKNISI] as $bawaan) {
            foreach ($titik as $b) {
                $r = self::rentang($b, $bawaan, $aturan);
                $hari = $r['dari']->diffInDays($r['sampai']) + 1;
                self::pastikan($r['sampai']->gt($r['dari']) && $hari >= self::HARI[0] && $hari <= self::HARI[1],
                    'Periode ' . $b->copy()->locale('id')->translatedFormat('F Y') . ' akan menjadi ' . $hari . ' hari karena peralihan. Pilih tanggal mulai atau bulan berlaku yang lain.');
            }
        }
    }

    private static function pastikan(bool $syarat, string $pesan): void
    {
        if (! $syarat) {
            throw ValidationException::withMessages(['periode' => $pesan]);
        }
    }
}

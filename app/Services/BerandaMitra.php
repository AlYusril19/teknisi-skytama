<?php

namespace App\Services;

use App\Models\AduanMitra;
use App\Models\BookingMitra;
use App\Models\LaporanKerja;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\SaldoMitra;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Isi beranda mitra (/mitra). Hanya membaca DB lokal dan hanya untuk pelanggan milik mitra ($ids dari PelangganMitra).
 * Rumus tagihan sama dengan halaman Tagihan Saya (Penagihan::totalNominal / totalDibayar).
 */
class BerandaMitra
{
    /** Jumlah baris di tiap daftar; selebihnya lewat "Lihat semua". */
    public const BARIS = 3;

    /** Kabar yang sudah selesai (booking ditolak, pembayaran dibatalkan, aduan diputuskan) tampil selama ini. */
    public const HARI_KABAR = 7;

    public static function data(Collection $ids, int $userId): array
    {
        return [
            'tagihan' => self::aman(fn () => self::tagihan($ids)),
            'berjalan' => self::aman(fn () => self::belumDitagih($ids)) ?? [],
            'saldo' => (int) self::aman(fn () => SaldoMitraLayanan::aktif() ? SaldoMitra::whereIn('customer_id', $ids)->sum('saldo') : 0),
            'kabar' => array_merge(
                self::aman(fn () => self::kabarPembayaran($ids)) ?? [],
                self::aman(fn () => self::kabarBooking($ids)) ?? [],
                self::aman(fn () => self::kabarAduan($userId)) ?? [],
            ),
            'booking' => self::aman(fn () => self::booking($ids)),
            'pekerjaan' => self::aman(fn () => self::pekerjaan($ids)),
        ];
    }

    /** Tagihan yang belum lunas, terlama di atas. sisa = belum dibayar, menunggu = sudah dikirim tetapi belum dikonfirmasi admin. */
    private static function tagihan(Collection $ids): array
    {
        $semua = Penagihan::with('laporan_kerja.tagihan', 'penjualan', 'pembayaran')
            ->whereIn('customer_id', $ids)->where('status', '<>', 'lunas')
            ->orderBy('tanggal_tagihan')->orderBy('id')->get()
            ->map(function (Penagihan $p) {
                $nominal = $p->totalNominal();

                return [
                    'model' => $p,
                    'nominal' => $nominal,
                    'menunggu' => $p->totalMenunggu(),
                    'sisa' => max(0, $nominal - $p->totalDibayar()),
                    'persen' => $nominal > 0 ? min(100, (int) round($p->totalDikonfirmasi() / $nominal * 100)) : 0,
                ];
            });
        // yang masih harus dibayar lebih dulu; yang tinggal menunggu konfirmasi di bawah
        $urut = $semua->sortBy(fn ($t) => $t['sisa'] > 0 ? 0 : 1)->values();

        return [
            'sisa' => $semua->sum('sisa'),
            'menunggu' => $semua->sum('menunggu'),
            'harusBayar' => $semua->where('sisa', '>', 0)->count(),
            'jumlah' => $semua->count(),
            'daftar' => $urut->take(self::BARIS),
        ];
    }

    /**
     * Pekerjaan selesai yang belum masuk invoice, per tahun seperti halaman Tagihan Mendatang.
     * Januari-Februari menyertakan tahun lalu, supaya pekerjaan Desember tidak hilang dari beranda.
     */
    private static function belumDitagih(Collection $ids): array
    {
        $tahun = now()->month <= 2 ? [now()->year, now()->year - 1] : [now()->year];

        return collect($tahun)->map(function ($t) use ($ids) {
            return ['tahun' => $t, 'jumlah' => LaporanKerja::where('status', 'selesai')->whereNull('penagihan_id')
                ->whereIn('customer_id', $ids)->whereYear('tanggal_kegiatan', $t)->count()];
        })->where('jumlah', '>', 0)->values()->all();
    }

    private static function booking(Collection $ids): ?array
    {
        if (! BookingMitra::tersedia()) {
            return null;
        }
        $aktif = BookingMitra::with('workOrder')->whereIn('customer_id', $ids)->whereIn('status', ['menunggu', 'diterima'])->get()
            ->sortBy(fn ($b) => $b->jadwal_setuju ?? $b->jadwal_minta);

        return ['jumlah' => $aktif->count(), 'daftar' => $aktif->take(self::BARIS)->values()];
    }

    /**
     * Pekerjaan selesai: jumlah bulan ini dan beberapa yang terbaru. Sengaja tanpa nominal: beranda hanya menampilkan
     * uang yang perlu dibayar, rekap biaya ada di halaman Tagihan Saya (permintaan owner).
     */
    private static function pekerjaan(Collection $ids): array
    {
        $selesai = fn () => LaporanKerja::where('status', 'selesai')->whereIn('customer_id', $ids);

        return [
            'bulanIni' => $selesai()->whereBetween('tanggal_kegiatan', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])->count(),
            'daftar' => $selesai()->with(JedaLaporan::tersedia() ? ['jeda', 'kehadiran'] : [])
                ->orderByDesc('tanggal_kegiatan')->orderByDesc('id')->limit(self::BARIS)->get(),
        ];
    }

    private static function kabarPembayaran(Collection $ids): array
    {
        return Pembayaran::where('status', 'cancel')->where('dibatalkan_at', '>=', now()->subDays(self::HARI_KABAR))
            ->whereIn('penagihan_id', Penagihan::whereIn('customer_id', $ids)->where('status', '<>', 'lunas')->select('id'))
            ->orderByDesc('dibatalkan_at')->limit(self::BARIS)->get()
            ->map(fn ($p) => ['ikon' => 'bx-x-circle', 'warna' => 'danger', 'judul' => 'Pembayaran ' . formatRupiah($p->jumlah_dibayar) . ' dibatalkan',
                'ket' => $p->alasan_batal ?: 'Buka untuk melihat riwayat pembayarannya', 'url' => route('pembayaran-mitra.show', $p->penagihan_id)])->all();
    }

    private static function kabarBooking(Collection $ids): array
    {
        if (! BookingMitra::tersedia()) {
            return [];
        }

        return BookingMitra::whereIn('customer_id', $ids)->where('status', 'ditolak')->where('diproses_at', '>=', now()->subDays(self::HARI_KABAR))
            ->orderByDesc('diproses_at')->limit(self::BARIS)->get()
            ->map(fn ($b) => ['ikon' => 'bx-calendar-x', 'warna' => 'danger', 'judul' => 'Booking ' . $b->labelJenis() . ' ditolak',
                'ket' => 'Permintaan ' . $b->jadwal_minta->locale('id')->translatedFormat('j M H:i') . '. Buka untuk melihat alasannya',
                'url' => route('booking-mitra.index', ['status' => 'ditolak'])])->all();
    }

    private static function kabarAduan(int $userId): array
    {
        $kabar = AduanMitra::where('mitra_id', $userId)->whereIn('status', ['diterima', 'ditolak'])
            ->where('diputuskan_at', '>=', now()->subDays(self::HARI_KABAR))->orderByDesc('diputuskan_at')->limit(self::BARIS)->get()
            ->map(fn ($a) => ['ikon' => 'bx-message-check', 'warna' => 'info', 'judul' => 'Aduan sudah diputuskan',
                'ket' => (AduanMitra::KATEGORI[$a->kategori] ?? 'Aduan') . ': ' . (AduanMitra::STATUS[$a->status] ?? $a->status), 'url' => route('aduan-mitra.index')])->all();
        $terbuka = AduanMitra::where('mitra_id', $userId)->whereIn('status', ['baru', 'diproses'])->count();
        if ($terbuka) {
            $kabar[] = ['ikon' => 'bx-message-dots', 'warna' => 'warning', 'judul' => $terbuka . ' aduan sedang ditangani', 'ket' => 'Menunggu keputusan admin', 'url' => route('aduan-mitra.index')];
        }

        return $kabar;
    }

    /** Satu bagian gagal (mis. tabel belum dimigrasi) = bagian itu kosong, beranda tetap terbuka. */
    private static function aman(callable $isi)
    {
        try {
            return $isi();
        } catch (\Throwable $e) {
            Log::warning('Beranda mitra: satu bagian gagal dimuat', ['error' => $e->getMessage()]);

            return null;
        }
    }
}

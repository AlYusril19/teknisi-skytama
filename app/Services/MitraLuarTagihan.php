<?php

namespace App\Services;

use App\Models\Biaya;
use App\Models\LaporanKerja;
use App\Models\Penagihan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Tagihan mitra tidak terdaftar. Rumusnya SAMA dengan mitra terdaftar (mesin hitung aktif),
 * bedanya: tidak ada baris Biaya customer, jadi dibuat "Biaya sementara" dari Pengaturan Tagihan
 * + isian admin saat Accept (markup & jarak tempuh lokasi). Tagihan terbit per laporan.
 */
class MitraLuarTagihan
{
    /** Markup default mitra tidak terdaftar (kosong di pengaturan = ikut markup umum). */
    public static function markupDefault(): float
    {
        $nilai = PengaturanTagihan::get('mitra_luar_markup_persen');

        return ($nilai === null || $nilai === '') ? PengaturanTagihan::angka('markup_persen') : (float) str_replace(',', '.', (string) $nilai);
    }

    /** Markup & jarak dari form Accept (kosong = default / tanpa biaya perjalanan). */
    public static function isianAdmin(Request $request): array
    {
        return [
            'markup' => $request->filled('markup_luar') ? (float) $request->input('markup_luar') : null,
            'jarak' => $request->filled('jarak_luar') ? (float) $request->input('jarak_luar') : null,
        ];
    }

    /** Biaya sementara (tidak disimpan) yang dipakai rumus seperti baris Biaya customer. */
    public static function biaya(?float $markup = null, ?float $jarak = null): Biaya
    {
        return new Biaya([
            'customer_id' => 0,
            'transport' => PengaturanTagihan::angka('mitra_luar_transport'),
            'jarak_tempuh' => $jarak !== null && $jarak > 0 ? $jarak : null,
            'markup_persen' => $markup ?? self::markupDefault(),
        ]);
    }

    /**
     * Terbitkan tagihan satu laporan (dipanggil setelah laporan di-Accept). Aman dipanggil ulang:
     * laporan yang sudah punya penagihan tidak diterbitkan lagi.
     */
    public static function terbitkan(LaporanKerja $laporan, $userId = null): ?Penagihan
    {
        if (! $laporan->isMitraLuar() || $laporan->status !== 'selesai') {
            return null;
        }

        return DB::transaction(fn () => self::terbitkanTerkunci($laporan, $userId));
    }

    private static function terbitkanTerkunci(LaporanKerja $laporan, $userId): Penagihan
    {
        // tombol tertekan dua kali: baca ulang dari baris terkunci supaya tidak terbit dua tagihan
        $laporan->penagihan_id = LaporanKerja::whereKey($laporan->id)->lockForUpdate()->value('penagihan_id');
        $laporan->syncOriginalAttribute('penagihan_id');
        if ($laporan->penagihan_id && Penagihan::whereKey($laporan->penagihan_id)->exists()) {
            return Penagihan::find($laporan->penagihan_id);
        }

        $penagihan = Penagihan::create([
            'customer_id' => null,
            'mitra_luar_id' => $laporan->mitra_luar_id,
            'user_id' => $userId ?? session('user_id') ?? $laporan->user_id,
            'tanggal_tagihan' => now()->toDateString(),
            'status' => 'baru',
            'diskon' => $laporan->diskon ?: 0,
            'keterangan' => 'Laporan #' . $laporan->id . ' · ' . \Carbon\Carbon::parse($laporan->tanggal_kegiatan)->translatedFormat('d M Y'),
        ]);
        $laporan->forceFill(['penagihan_id' => $penagihan->id])->save();
        DiskonTagihan::bekukan($penagihan); // total invoice dibekukan untuk finance

        return $penagihan;
    }

    public const RELASI_INVOICE = ['laporan_kerja.tagihan', 'pembayaran', 'penjualan', 'mitraLuar'];

    /**
     * Tautan invoice untuk dikirim ke mitra (tanpa login). Ditandatangani (signed) & relatif:
     * nomornya tidak bisa diganti-ganti, dan tetap sah walau web diakses lewat domain/https proxy.
     */
    public static function tautanInvoice(Penagihan $penagihan): string
    {
        return url(URL::signedRoute('invoice-mitra-luar', ['penagihan' => $penagihan->id], null, false));
    }

    /** No. HP lokal (08xx / +62 / 62 / 8xx) -> format wa.me (62xxx). Null bila kosong/tidak valid. */
    public static function nomorWa(?string $telepon): ?string
    {
        $angka = preg_replace('/\D/', '', (string) $telepon);
        if (str_starts_with($angka, '0')) {
            $angka = '62' . substr($angka, 1);
        } elseif (str_starts_with($angka, '8')) {
            $angka = '62' . $angka;
        }

        return strlen($angka) >= 10 ? $angka : null;
    }

    /** Pesan WhatsApp: ringkasan tagihan + tautan invoice. */
    public static function pesanWhatsApp(Penagihan $penagihan): string
    {
        $penagihan->loadMissing(self::RELASI_INVOICE);
        $total = $penagihan->totalNominal();
        $sisa = max(0, $total - $penagihan->totalDibayar());
        $baris = [
            'Halo ' . ($penagihan->mitraLuar->nama ?? 'Bapak/Ibu') . ',',
            '',
            'Berikut invoice pekerjaan dari ' . (PengaturanTagihan::get('invoice_nama_usaha') ?: 'Skytama') . ':',
            'No. invoice: *' . $penagihan->nomorInvoice() . '*',
            'Tanggal: ' . Carbon::parse($penagihan->tanggal_tagihan)->translatedFormat('d M Y'),
            'Total: *' . formatRupiah($total) . '*',
        ];
        if ($sisa < $total) {
            $baris[] = $sisa > 0 ? 'Sisa tagihan: *' . formatRupiah($sisa) . '*' : 'Status: *LUNAS*, terima kasih.';
        }
        array_push($baris, '', 'Rincian & cara pembayaran:', self::tautanInvoice($penagihan), '', 'Terima kasih.');

        return implode("\n", $baris);
    }

    /** Tautan wa.me siap kirim; tanpa nomor, WhatsApp meminta admin memilih kontak sendiri. */
    public static function tautanWhatsApp(Penagihan $penagihan): string
    {
        $penagihan->loadMissing('mitraLuar');

        return 'https://wa.me/' . (self::nomorWa($penagihan->mitraLuar->telepon ?? null) ?? '') . '?text=' . rawurlencode(self::pesanWhatsApp($penagihan));
    }

    /** Status penagihan dari total tagihan & pembayaran yang belum dibatalkan (aturan sama dengan pembayaran mitra). */
    public static function perbaruiStatus(Penagihan $penagihan): void
    {
        $penagihan->load('laporan_kerja.tagihan', 'penjualan', 'pembayaran');
        $dibayar = $penagihan->totalDibayar();
        $total = $penagihan->totalNominal();
        if ($dibayar <= 0) {
            $penagihan->update(['status' => 'baru', 'tanggal_lunas' => null]);
        } elseif ($dibayar < $total) {
            $penagihan->update(['status' => 'angsur', 'tanggal_lunas' => null]);
        } else {
            $penagihan->update(['status' => 'lunas', 'tanggal_lunas' => $penagihan->tanggal_lunas ?: now()]);
        }
    }
}

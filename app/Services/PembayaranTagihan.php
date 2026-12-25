<?php

namespace App\Services;

use App\Models\Pembayaran;
use App\Models\Penagihan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Aturan uang masuk (integrasi finance tahap 2):
 * - pembayaran tidak pernah dihapus; "hapus" = batal (status cancel + dibatalkan_*), baris tetap ada untuk finance;
 * - status tagihan dihitung dari total pembayaran sah, tanpa menimpa status pembayaran lain;
 * - konfirmasi & pembatalan tercatat (siapa, kapan) dan masuk audit log;
 * - semua perubahan memakai transaksi + kunci baris, jadi kiriman bersamaan tidak tercatat ganda / melebihi tagihan.
 */
class PembayaranTagihan
{
    /**
     * Simpan pembayaran baru (admin, mitra, mitra tidak terdaftar). Sisa tagihan dihitung di dalam kunci baris penagihan.
     * $lebihKeSaldo: uang di atas sisa tagihan masuk saldo mitra (SaldoMitraLayanan); tanpa itu ditolak.
     * Form yang terkirim dua kali (kunci_kirim sama) mengembalikan baris yang sudah ada: wasRecentlyCreated = false.
     *
     * @throws ValidationException bila melebihi sisa, atau kunci_kirim dipakai ulang dengan isi berbeda
     */
    public static function simpan(Penagihan $penagihan, array $isi, ?string $kunci = null, ?UploadedFile $bukti = null, string $pesanLebih = 'pembayaran melebihi tagihan', bool $lebihKeSaldo = false): Pembayaran
    {
        return DB::transaction(function () use ($penagihan, $isi, $kunci, $bukti, $pesanLebih, $lebihKeSaldo) {
            $tagihan = Penagihan::whereKey($penagihan->id)->lockForUpdate()->firstOrFail();
            $lama = $kunci ? Pembayaran::withTrashed()->where('kunci_kirim', $kunci)->first() : null;
            if ($lama) {
                self::pastikan((int) $lama->penagihan_id === (int) $tagihan->id && in_array((float) $isi['jumlah_dibayar'], [(float) $lama->jumlah_dibayar, $lama->diterima()], true),
                    'Form ini sudah pernah dikirim. Muat ulang halaman, lalu isi lagi.');

                return $lama;
            }

            $tagihan->load('laporan_kerja.tagihan', 'penjualan', 'pembayaran');
            $sisa = $tagihan->totalNominal() - $tagihan->totalDibayar();
            if ($lebihKeSaldo && SaldoMitraLayanan::aktif()) {
                $isi = self::bagi((float) $isi['jumlah_dibayar'], $sisa) + $isi;
            }
            self::pastikan((float) $isi['jumlah_dibayar'] <= $sisa || ($isi['kelebihan'] ?? 0) > 0, str_replace(':sisa', formatRupiah(max(0, $sisa)), $pesanLebih));

            $pembayaran = Pembayaran::create($isi + [
                'penagihan_id' => $tagihan->id,
                'customer_id' => $tagihan->customer_id,
                'kunci_kirim' => $kunci,
                'bukti_bayar' => $bukti?->store('bukti_bayar', BerkasBukti::DISK) ?: null,
            ]);
            if ($pembayaran->sudahSah()) {
                self::perbaruiStatus($tagihan);
                SaldoMitraLayanan::ubah($tagihan, SaldoMitraLayanan::dampak($pembayaran));
            }

            return $pembayaran;
        });
    }

    /** Uang yang diterima dibagi: sisa tagihan dipenuhi dulu, lebihnya masuk saldo. */
    private static function bagi(float $diterima, float $sisa): array
    {
        $tagihan = min($diterima, max(0, $sisa));

        return ['jumlah_dibayar' => $tagihan, 'kelebihan' => $diterima - $tagihan];
    }

    /** Kunci pembayaran beserta tagihannya. Panggil di dalam transaksi, sebelum pembacaan lain. */
    public static function kunci(int $id): Pembayaran
    {
        $pembayaran = Pembayaran::whereKey($id)->lockForUpdate()->firstOrFail();
        Penagihan::withTrashed()->whereKey($pembayaran->penagihan_id)->lockForUpdate()->first();

        return $pembayaran;
    }

    private static function pastikan(bool $syarat, string $pesan): void
    {
        if (! $syarat) {
            throw ValidationException::withMessages(['pembayaran' => $pesan]);
        }
    }

    /** Status penagihan dari pembayaran sah: baru / angsur / lunas. Tanggal lunas lama dipertahankan. */
    public static function perbaruiStatus(Penagihan $penagihan): void
    {
        $penagihan->load('laporan_kerja.tagihan', 'penjualan', 'pembayaran');
        $status = self::statusSeharusnya($penagihan);
        $penagihan->update(['status' => $status, 'tanggal_lunas' => $status === 'lunas' ? ($penagihan->tanggal_lunas ?: now()) : null]);
    }

    /** baru / angsur / lunas menurut pembayaran sah. Relasi laporan_kerja.tagihan, penjualan & pembayaran harus termuat. */
    public static function statusSeharusnya(Penagihan $penagihan): string
    {
        $dibayar = $penagihan->totalDikonfirmasi();

        return match (true) {
            $dibayar <= 0 => 'baru',
            $dibayar < $penagihan->totalNominal() => 'angsur',
            default => 'lunas',
        };
    }

    /**
     * Konfirmasi pembayaran mitra (pending -> transfer). Isian admin hanya melengkapi: data pengirim, dan
     * metode / bank_id / kas_id yang belum diisi mitra (uang tunai selalu butuh kas).
     * jumlah_diterima (saldo mitra aktif): uang yang benar-benar masuk bila lebih dari kiriman mitra.
     */
    public static function konfirmasi(Pembayaran $pembayaran, array $isian = []): void
    {
        DB::transaction(function () use ($pembayaran, $isian) {
            $pembayaran = self::kunci($pembayaran->id);
            self::pastikan($pembayaran->status === 'pending', 'Pembayaran ini tidak sedang menunggu konfirmasi.');
            self::terapkanKonfirmasi($pembayaran, $isian);
        });
    }

    private static function terapkanKonfirmasi(Pembayaran $pembayaran, array $isian): void
    {
        $tujuan = CaraBayar::tujuan($pembayaran->metode ?: ($isian['metode'] ?? null), $pembayaran->bank_id ?: ($isian['bank_id'] ?? null),
            $pembayaran->kas_id ?: ($isian['kas_id'] ?? null));
        $kurang = CaraBayar::kurang($tujuan);
        self::pastikan($kurang === null, (string) $kurang);
        $diterima = (float) ($isian['jumlah_diterima'] ?? 0);
        if ($diterima > 0 && $diterima !== (float) $pembayaran->jumlah_dibayar) {
            self::pastikan(SaldoMitraLayanan::aktif() && $diterima > (float) $pembayaran->jumlah_dibayar,
                'Uang yang diterima kurang dari kiriman mitra. Batalkan, lalu minta mitra mengirim ulang.');
            $tagihan = Penagihan::with('laporan_kerja.tagihan', 'penjualan', 'pembayaran')->findOrFail($pembayaran->penagihan_id);
            $bagian = self::bagi($diterima, $tagihan->totalNominal() - $tagihan->totalDibayar() + (float) $pembayaran->jumlah_dibayar);
            self::pastikan($bagian['kelebihan'] <= 0 || ! empty($isian['kelebihan_ke']), 'Uang yang diterima melebihi sisa tagihan. Pilih kelebihannya untuk apa.');
            $pembayaran->fill($bagian);
        }
        $pengirim = array_filter(Pembayaran::isianPengirim($isian), fn ($v) => $v !== null);
        $pembayaran->fill($pengirim + $tujuan + [
            'status' => 'transfer',
            'tanggal_konfirmasi' => now(),
            'dikonfirmasi_oleh' => session('user_id'),
            'dikonfirmasi_at' => now(),
        ]);
        [$sebelum, $sesudah] = Audit::perubahan($pembayaran);
        $pembayaran->save();
        $tagihan = Penagihan::findOrFail($pembayaran->penagihan_id);
        self::perbaruiStatus($tagihan);
        SaldoMitraLayanan::ubah($tagihan, SaldoMitraLayanan::dampak($pembayaran));
        Audit::catat('pembayaran.konfirmasi', $pembayaran, null, 'Konfirmasi pembayaran ' . formatRupiah($pembayaran->jumlah_dibayar)
            . ' inv ' . self::inv($pembayaran), $sebelum, $sesudah);
    }

    /**
     * Batalkan pembayaran (pengganti hapus permanen). Baris & bukti bayar tetap disimpan.
     * $hanyaMenunggu: tolak bila admin baru saja mengonfirmasinya (dipakai mitra).
     */
    public static function batalkan(Pembayaran $pembayaran, ?string $alasan = null, string $aksi = 'pembayaran.batal', bool $hanyaMenunggu = false): void
    {
        DB::transaction(function () use ($pembayaran, $alasan, $aksi, $hanyaMenunggu) {
            $pembayaran = self::kunci($pembayaran->id);
            self::pastikan($pembayaran->status !== 'cancel', 'Pembayaran ini sudah dibatalkan.');
            self::pastikan(! $hanyaMenunggu || $pembayaran->status === 'pending', 'pembayaran gagal dibatalkan (telah di konfirmasi atau dibatalkan)');
            // menolak kiriman mitra yang belum sah: alasan opsional
            self::pastikan(trim((string) $alasan) !== '' || ! $pembayaran->sudahSah(), 'Alasan pembatalan wajib diisi.');
            self::terapkanBatal($pembayaran, $alasan, $aksi);
        });
    }

    private static function terapkanBatal(Pembayaran $pembayaran, ?string $alasan, string $aksi): void
    {
        $alasan = trim((string) $alasan) ?: null;
        $dampak = $pembayaran->sudahSah() ? SaldoMitraLayanan::dampak($pembayaran) : 0;
        $terpakai = 'Kelebihan pembayaran ini sudah dipakai atau dicairkan dari saldo. Batalkan itu dulu.';
        self::pastikan($dampak <= 0 || SaldoMitraLayanan::dikembalikan($pembayaran) === 0, $terpakai);
        $pembayaran->fill([
            'status' => 'cancel',
            'tanggal_konfirmasi' => null, // perilaku lama: pembatalan mengosongkan tanggal konfirmasi
            'dibatalkan_oleh' => session('user_id'),
            'dibatalkan_at' => now(),
            'alasan_batal' => $alasan ? mb_substr($alasan, 0, 255) : null,
        ]);
        [$sebelum, $sesudah] = Audit::perubahan($pembayaran);
        $pembayaran->save();
        $tagihan = Penagihan::findOrFail($pembayaran->penagihan_id);
        self::perbaruiStatus($tagihan);
        SaldoMitraLayanan::ubah($tagihan, -$dampak, $terpakai);
        Audit::catat($aksi, $pembayaran, null, 'Batalkan pembayaran ' . formatRupiah($pembayaran->jumlah_dibayar)
            . ' inv ' . self::inv($pembayaran) . ($alasan ? ' (' . $alasan . ')' : ''), $sebelum, $sesudah);
    }

    /** Pembayaran yang langsung dicatat admin (manual / mitra luar) dianggap sudah dikonfirmasi oleh pencatatnya. */
    public static function kolomDicatatAdmin(): array
    {
        return [
            'tanggal_konfirmasi' => now(),
            'dikonfirmasi_oleh' => session('user_id'),
            'dikonfirmasi_at' => now(),
        ];
    }

    /** Notifikasi setelah data tersimpan: gagal kirim tidak boleh menjadi error, agar pembayaran tidak dicatat / dikirim dua kali. */
    public static function kabari(callable $kirim): void
    {
        try {
            $kirim();
        } catch (\Throwable $e) {
            Log::warning('Notifikasi pembayaran gagal: ' . $e->getMessage());
        }
    }

    private static function inv(Pembayaran $pembayaran): string
    {
        $penagihan = Penagihan::withTrashed()->find($pembayaran->penagihan_id);

        return $penagihan ? $penagihan->nomorInvoice() : (string) $pembayaran->penagihan_id;
    }
}

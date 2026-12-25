<?php

namespace App\Services;

use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\PencairanSaldo;
use App\Models\SaldoMitra;
use App\Models\User;
use App\Models\UserApi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Saldo mitra (keputusan owner 24 Des 2026, docs/RANCANGAN-SALDO-MITRA.md):
 * - masuk  : kelebihan pembayaran, dicatat admin tanpa persetujuan;
 * - dipakai: membayar tagihan teknisi pemiliknya (pembayaran bermetode "saldo", bukan uang masuk baru);
 * - keluar : dicairkan (tanggal bayar 25-30) atau ditransfer kembali (kapan saja), keduanya disetujui superadmin.
 * Saldo berkurang sejak pencairan diajukan. Urutan kunci: pembayaran / pencairan -> penagihan -> saldo.
 */
class SaldoMitraLayanan
{
    public const SAKLAR = 'saldo_mitra';

    /** Pencairan saldo hanya boleh dibayar pada tanggal ini setiap bulan. Transfer kembali tidak dibatasi. */
    public const TANGGAL_AWAL = 25;
    public const TANGGAL_AKHIR = 30;

    public static function tersedia(): bool
    {
        static $ada = null;
        if ($ada) {
            return true;
        }
        try {
            return $ada = Schema::hasTable('pencairan_saldo');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function aktif(): bool
    {
        return (string) PengaturanTagihan::get(self::SAKLAR) === '1' && self::tersedia();
    }

    // ------------------------------------------------------------------ pemilik & saldo

    public static function milik(Penagihan $p): ?SaldoMitra
    {
        $pemilik = self::pemilik($p);

        return $pemilik && self::tersedia() ? SaldoMitra::where($pemilik)->first() : null;
    }

    /** Mitra tidak terdaftar memakai izin penagihan, lainnya izin pembayaran (sama dengan PersetujuanPembayaran::bolehKelola). */
    public static function bolehKelola(SaldoMitra $s): bool
    {
        return punyaIzin($s->customer_id ? 'pembayaran' : 'penagihan');
    }

    /** Pengaruh satu pembayaran sah terhadap saldo: dibayar dari saldo = berkurang, kelebihan = bertambah. */
    public static function dampak(Pembayaran $b): int
    {
        return $b->dariSaldo() ? -(int) $b->jumlah_dibayar : (int) $b->kelebihan;
    }

    /** Tambah / kurangi saldo pemilik tagihan. Panggil di dalam transaksi, setelah tagihannya dikunci. */
    public static function ubah(Penagihan $p, int $selisih, string $pesanKurang = 'Saldo mitra tidak cukup.'): void
    {
        if ($selisih === 0) {
            return;
        }
        $pemilik = self::pemilik($p);
        self::pastikan($pemilik !== null, 'Pemilik tagihan ini tidak dikenal.');
        if (! SaldoMitra::where($pemilik)->exists()) {
            DB::table('saldo_mitra')->insertOrIgnore($pemilik + ['nama' => self::namaPemilik($p), 'saldo' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        self::geser(SaldoMitra::where($pemilik)->lockForUpdate()->firstOrFail(), $selisih, $pesanKurang);
    }

    private static function geser(SaldoMitra $terkunci, int $selisih, string $pesanKurang): void
    {
        self::pastikan($terkunci->saldo + $selisih >= 0, $pesanKurang);
        $terkunci->update(['saldo' => $terkunci->saldo + $selisih]);
    }

    /** Saldo menurut riwayatnya; harus sama dengan kolom saldo (diperiksa finance:cek). */
    public static function hitung(SaldoMitra $s): int
    {
        return (int) self::pembayaranBersaldo($s)->whereNotIn('status', Pembayaran::STATUS_BELUM_SAH)->get()->sum(fn ($b) => self::dampak($b))
            - (int) $s->pencairan()->whereIn('status', PencairanSaldo::MEMAKAI_SALDO)->sum('total');
    }

    private static function pembayaranBersaldo(SaldoMitra $s)
    {
        return Pembayaran::query()->where(fn ($q) => $q->where('kelebihan', '>', 0)->orWhere('metode', Pembayaran::SALDO))
            ->when($s->customer_id, fn ($q) => $q->where('customer_id', $s->customer_id))
            ->unless($s->customer_id, fn ($q) => $q->whereNull('customer_id')->whereHas('penagihan', fn ($p) => $p->where('mitra_luar_id', $s->mitra_luar_id)));
    }

    /** Riwayat terbaru dulu: [['waktu', 'teks', 'nilai', 'batal']]. $untukAdmin = sebut hal yang belum / tidak jadi. */
    public static function riwayat(SaldoMitra $s, int $batas = 50): Collection
    {
        $bayar = self::pembayaranBersaldo($s)->with('penagihan')->latest('id')->limit($batas)->get()
            ->filter(fn ($b) => $b->status !== 'pending')->map(fn ($b) => [
                'waktu' => $b->created_at,
                'teks' => ($b->dariSaldo() ? 'Dipakai membayar tagihan ' : 'Kelebihan pembayaran tagihan ') . ($b->penagihan?->nomorInvoice() ?? $b->penagihan_id),
                'nilai' => self::dampak($b), 'batal' => ! $b->sudahSah(),
            ]);
        $keluar = $s->pencairan()->latest('id')->limit($batas)->get()->map(fn ($c) => [
            'waktu' => $c->created_at,
            'teks' => PencairanSaldo::JENIS[$c->jenis] . ' · ' . mb_strtolower($c->statusTampil()[0]) . ($c->tanggal_bayar ? ' ' . $c->tanggal_bayar->translatedFormat('d M Y') : ''),
            'nilai' => -$c->total, 'batal' => ! in_array($c->status, PencairanSaldo::MEMAKAI_SALDO, true),
        ]);

        return $bayar->toBase()->merge($keluar)->sortByDesc('waktu')->take($batas)->values();
    }

    // ------------------------------------------------------------------ masuk & dipakai

    /** Pindahkan sebagian / seluruh pembayaran sah ke saldo (salah transfer). Uang yang diterima tetap sama. */
    public static function pindahkan(Pembayaran $pembayaran, int $jumlah, string $alasan): Pembayaran
    {
        $alasan = trim($alasan);
        self::pastikan($alasan !== '', 'Alasan wajib diisi.');

        return DB::transaction(function () use ($pembayaran, $jumlah, $alasan) {
            $b = PembayaranTagihan::kunci($pembayaran->id);
            self::pastikan($b->sudahSah() && ! $b->dariSaldo(), 'Hanya pembayaran yang sudah dikonfirmasi yang bisa dipindah ke saldo.');
            self::pastikan($jumlah >= 1 && $jumlah <= (int) $b->jumlah_dibayar, 'Nominal maksimal ' . formatRupiah($b->jumlah_dibayar) . '.');
            $b->fill(['jumlah_dibayar' => (int) $b->jumlah_dibayar - $jumlah, 'kelebihan' => (int) $b->kelebihan + $jumlah]);
            [$sebelum, $sesudah] = Audit::perubahan($b);
            $b->save();
            $tagihan = Penagihan::findOrFail($b->penagihan_id);
            PembayaranTagihan::perbaruiStatus($tagihan);
            self::ubah($tagihan, $jumlah);
            Audit::catat('saldo_mitra.pindahkan', $b, null, 'Pindahkan ' . formatRupiah($jumlah) . ' dari pembayaran inv ' . $tagihan->nomorInvoice()
                . ' ke saldo (' . $alasan . ')', $sebelum, $sesudah);

            return $b;
        });
    }

    public static function bayarTagihan(Penagihan $penagihan, int $jumlah, ?string $kunci = null): Pembayaran
    {
        $b = PembayaranTagihan::simpan($penagihan, ['tanggal_bayar' => now()->toDateString(), 'jumlah_dibayar' => $jumlah, 'status' => 'manual', 'metode' => Pembayaran::SALDO]
            + PembayaranTagihan::kolomDicatatAdmin(), $kunci, null, 'Nominal melebihi sisa tagihan (:sisa).');
        if ($b->wasRecentlyCreated) {
            Audit::catat('saldo_mitra.bayar_tagihan', $b, null, 'Bayar tagihan ' . $penagihan->nomorInvoice() . ' dari saldo ' . formatRupiah($jumlah));
        }

        return $b;
    }

    // ------------------------------------------------------------------ keluar

    /** Ajukan pencairan / transfer kembali. Diajukan superadmin = langsung disetujui. $isi sudah tervalidasi. */
    public static function ajukan(SaldoMitra $saldo, array $isi): PencairanSaldo
    {
        $langsung = PersetujuanPembayaran::superadmin();
        $transfer = $isi['metode'] === 'transfer';
        $c = DB::transaction(function () use ($saldo, $isi, $langsung, $transfer) {
            $asal = $isi['jenis'] === 'transfer_kembali' ? Pembayaran::whereKey($isi['pembayaran_id'] ?? 0)->lockForUpdate()->first() : null;
            $s = SaldoMitra::whereKey($saldo->id)->lockForUpdate()->firstOrFail();
            $lama = ! empty($isi['kunci_kirim']) ? PencairanSaldo::where('kunci_kirim', $isi['kunci_kirim'])->lockForUpdate()->first() : null;
            if ($lama) {
                return $lama;
            }
            if ($isi['jenis'] === 'transfer_kembali') {
                self::pastikan($asal && $asal->sudahSah() && self::pembayaranBersaldo($s)->whereKey($asal->id)->exists(), 'Pilih pembayaran yang kelebihannya ditransfer kembali.');
                $sisa = (int) $asal->kelebihan - self::dikembalikan($asal);
                self::pastikan($isi['total'] <= $sisa, 'Kelebihan pembayaran itu yang belum dikembalikan ' . formatRupiah(max(0, $sisa)) . '.');
            }
            self::geser($s, -(int) $isi['total'], 'Saldo tidak cukup. Saldo sekarang ' . formatRupiah($s->saldo) . '.');

            return PencairanSaldo::create([
                'saldo_mitra_id' => $s->id, 'pembayaran_id' => $asal?->id, 'jenis' => $isi['jenis'], 'total' => $isi['total'], 'metode' => $isi['metode'],
                'bank_tujuan' => $transfer ? $isi['bank_tujuan'] : null,
                'rekening_tujuan' => $transfer ? preg_replace('/[\s.\-]+/', '', $isi['rekening_tujuan']) : null,
                'atas_nama_tujuan' => $transfer ? $isi['atas_nama_tujuan'] : null,
                'alasan' => $isi['alasan'], 'kunci_kirim' => $isi['kunci_kirim'] ?? null,
                'status' => $langsung ? 'disetujui' : 'menunggu', 'diajukan_oleh' => session('user_id'), 'diajukan_nama' => session('user_name'),
            ] + ($langsung ? self::pemutus() : []));
        });
        if ($c->wasRecentlyCreated) {
            self::audit('ajukan', $c, 'Ajukan');
            if (! $langsung) {
                PembayaranTagihan::kabari(fn () => PersetujuanPembayaran::kirim(User::aktif()->where('role', HakAkses::SUPERADMIN)->get(['id', 'id_telegram']),
                    "<b>Pencairan saldo mitra perlu persetujuan</b>\n" . self::ringkas($c) . "\nDiajukan: " . e($c->diajukan_nama) . "\nAlasan: " . e($c->alasan) . "\n" . self::tautan($c), true));
            }
        }

        return $c;
    }

    public static function setujui(PencairanSaldo $c): void
    {
        $c = self::ubahStatus($c, ['menunggu'], fn ($c) => $c->update(['status' => 'disetujui'] + self::pemutus()));
        self::audit('setujui', $c, 'Setujui');
        self::kabariPengaju($c, 'disetujui');
    }

    public static function tolak(PencairanSaldo $c, string $catatan): void
    {
        $c = self::ubahStatus($c, ['menunggu'], function ($c, $s) use ($catatan) {
            $c->update(['status' => 'ditolak', 'catatan_putusan' => $catatan] + self::pemutus());
            self::geser($s, $c->total, '');
        });
        self::audit('tolak', $c, 'Tolak', $catatan);
        self::kabariPengaju($c, 'ditolak');
    }

    /** Catat uangnya sudah dibayar. $isi: tanggal_bayar, rekening_sumber_id / kas_id, nomor_referensi, waktu_transfer. */
    public static function cairkan(PencairanSaldo $c, array $isi, ?UploadedFile $bukti = null): void
    {
        $tanggal = Carbon::parse($isi['tanggal_bayar']);
        $path = null;
        $c = self::ubahStatus($c, ['disetujui'], function ($c) use ($isi, $tanggal, $bukti, &$path) {
            self::pastikan($c->jenis !== 'pencairan' || self::tanggalBoleh($tanggal),
                'Pencairan saldo hanya dibayar tanggal ' . self::TANGGAL_AWAL . '–' . self::TANGGAL_AKHIR . '.');
            $transfer = $c->metode === 'transfer';
            self::pastikan(! $transfer || ! empty($isi['rekening_sumber_id']), 'Pilih rekening yang dipakai mentransfer.');
            self::pastikan($transfer || ! empty($isi['kas_id']), 'Pilih kas yang dipakai membayar.');
            $path = $bukti ? KendaraanLaporan::kompresGambar($bukti, 'bukti_pencairan', BerkasBukti::DISK) : null;
            $c->update([
                'status' => 'dicairkan', 'tanggal_bayar' => $tanggal->toDateString(),
                'rekening_sumber_id' => $transfer ? $isi['rekening_sumber_id'] : null, 'kas_id' => $transfer ? null : $isi['kas_id'],
                'nomor_referensi' => trim((string) ($isi['nomor_referensi'] ?? '')) ?: null,
                'waktu_transfer' => $transfer ? ($isi['waktu_transfer'] ?? null) : null,
                'bukti_transfer' => $path, 'dicairkan_oleh' => session('user_id'), 'dicairkan_at' => now(),
            ]);
        });
        self::audit('cairkan', $c, 'Bayar');
        self::kabariMitra($c, 'Saldo Anda sebesar ' . formatRupiah($c->total) . ' sudah ' . ($c->metode === 'transfer' ? 'ditransfer' : 'dibayarkan tunai') . '.');
    }

    /** Batalkan pengajuan, atau pencairan yang salah catat. Saldo kembali; barisnya tetap ada. */
    public static function batal(PencairanSaldo $c, string $alasan): void
    {
        $dibayar = $c->status === 'dicairkan';
        $c = self::ubahStatus($c, PencairanSaldo::MEMAKAI_SALDO, function ($c, $s) use ($alasan) {
            $c->update(['status' => 'dibatalkan', 'alasan_batal' => $alasan, 'dibatalkan_oleh' => session('user_id'), 'dibatalkan_at' => now()]);
            self::geser($s, $c->total, '');
        });
        self::audit('batal', $c, 'Batalkan', $alasan);
        if ($dibayar) {
            self::kabariMitra($c, 'Catatan pencairan saldo ' . formatRupiah($c->total) . ' dibatalkan admin dan saldonya dikembalikan. Alasan: ' . e($alasan));
        }
    }

    public static function tanggalBoleh(Carbon $t): bool
    {
        return $t->day >= self::TANGGAL_AWAL && $t->day <= self::TANGGAL_AKHIR;
    }

    /** Kelebihan pembayaran ini yang sudah / sedang ditransfer kembali. */
    public static function dikembalikan(Pembayaran $b): int
    {
        return (int) PencairanSaldo::where('pembayaran_id', $b->id)->whereIn('status', PencairanSaldo::MEMAKAI_SALDO)->sum('total');
    }

    /** Pembayaran yang kelebihannya masih bisa ditransfer kembali: [['id', 'teks', 'sisa']]. */
    public static function bisaDikembalikan(SaldoMitra $s): Collection
    {
        return self::pembayaranBersaldo($s)->with('penagihan')->where('kelebihan', '>', 0)->whereNotIn('status', Pembayaran::STATUS_BELUM_SAH)->latest('id')->get()
            ->map(fn ($b) => ['id' => $b->id, 'sisa' => min($s->saldo, (int) $b->kelebihan - self::dikembalikan($b)),
                'teks' => Carbon::parse($b->tanggal_bayar)->translatedFormat('d M Y') . ' · inv ' . $b->penagihan?->nomorInvoice()])
            ->filter(fn ($b) => $b['sisa'] > 0)->values();
    }

    public static function jumlahStatus(string $status): int
    {
        return self::tersedia() ? PencairanSaldo::where('status', $status)->count() : 0;
    }

    // ------------------------------------------------------------------ bantu

    private static function ubahStatus(PencairanSaldo $c, array $dari, callable $aksi): PencairanSaldo
    {
        return DB::transaction(function () use ($c, $dari, $aksi) {
            $c = PencairanSaldo::whereKey($c->id)->lockForUpdate()->firstOrFail();
            self::pastikan(in_array($c->status, $dari, true), 'Tidak bisa: pencairan ini berstatus "' . $c->statusTampil()[0] . '".');
            $aksi($c, SaldoMitra::whereKey($c->saldo_mitra_id)->lockForUpdate()->firstOrFail());

            return $c;
        });
    }

    /** @return array<string, int>|null */
    private static function pemilik(Penagihan $p): ?array
    {
        return match (true) {
            (bool) $p->customer_id => ['customer_id' => (int) $p->customer_id],
            (bool) $p->mitra_luar_id => ['mitra_luar_id' => (int) $p->mitra_luar_id],
            default => null,
        };
    }

    private static function namaPemilik(Penagihan $p): ?string
    {
        $nama = $p->customer_id ? ($p->pelanggan_nama ?: (ApiFinance::namaPelanggan()[(int) $p->customer_id]['nama'] ?? null)) : $p->mitraLuar?->nama;

        return $nama ? mb_substr($nama, 0, 150) : null;
    }

    private static function pemutus(): array
    {
        return ['diputus_oleh' => session('user_id'), 'diputus_nama' => session('user_name'), 'diputus_at' => now()];
    }

    private static function pastikan(bool $syarat, string $pesan): void
    {
        if (! $syarat) {
            throw ValidationException::withMessages(['saldo' => $pesan]);
        }
    }

    private static function audit(string $aksi, PencairanSaldo $c, string $kata, ?string $alasan = null): void
    {
        Audit::catat('saldo_mitra.' . $aksi, $c, null, $kata . ' ' . mb_strtolower(PencairanSaldo::JENIS[$c->jenis]) . ' ' . formatRupiah($c->total) . ' '
            . $c->saldoMitra->label() . ($alasan ? ' (' . $alasan . ')' : ''));
    }

    public static function tautan(PencairanSaldo $c): string
    {
        return route('saldo-mitra.show', $c->saldo_mitra_id) . '#pencairan-' . $c->id;
    }

    private static function ringkas(PencairanSaldo $c): string
    {
        return 'Mitra: ' . e($c->saldoMitra->label()) . ' · ' . formatRupiah($c->total) . ' · ' . PencairanSaldo::JENIS[$c->jenis];
    }

    private static function kabariPengaju(PencairanSaldo $c, string $hasil): void
    {
        PembayaranTagihan::kabari(fn () => PersetujuanPembayaran::kirim(User::whereKey($c->diajukan_oleh)->get(['id', 'id_telegram']),
            "<b>Pencairan saldo mitra {$hasil}</b>\n" . self::ringkas($c) . "\nDiputus: " . e($c->diputus_nama)
            . ($c->catatan_putusan ? "\nAlasan: " . e($c->catatan_putusan) : '') . "\n" . self::tautan($c)));
    }

    private static function kabariMitra(PencairanSaldo $c, string $pesan): void
    {
        PembayaranTagihan::kabari(function () use ($c, $pesan) {
            $mitra = $c->saldoMitra->customer_id ? getMitraId($c->saldoMitra->customer_id)->first() : null;
            $chat = $mitra ? (UserApi::getUserById($mitra)['id_telegram'] ?? null) : null;
            if ($chat) {
                sendMessage($pesan, $chat);
            }
        });
    }
}

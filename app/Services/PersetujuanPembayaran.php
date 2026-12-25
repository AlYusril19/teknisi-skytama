<?php

namespace App\Services;

use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\PengajuanPembayaran;
use App\Models\User;
use ApiResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Persetujuan superadmin untuk ubah / batal pembayaran (keputusan owner 23 Des 2026):
 * - edit pembayaran sah        : admin mengajukan, data lama berlaku sampai superadmin menyetujui;
 * - batal pada tagihan lunas   : sama, admin mengajukan;
 * - batal pada tagihan belum lunas & semua tindakan superadmin: langsung berlaku, alasan wajib;
 * - pembayaran pending (kiriman mitra) tetap diterima / ditolak admin langsung seperti dulu.
 * Aktif hanya bila saklar `pembayaran_perlu_persetujuan` = 1 dan tabelnya ada; selain itu perilaku lama.
 */
class PersetujuanPembayaran
{
    public const SAKLAR = 'pembayaran_perlu_persetujuan';

    public static function tersedia(): bool
    {
        static $ada = null;
        if ($ada) {
            return true;
        }
        try {
            return $ada = Schema::hasTable('pengajuan_pembayaran');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function aktif(): bool
    {
        return (string) PengaturanTagihan::get(self::SAKLAR) === '1' && self::tersedia();
    }

    public static function superadmin(): bool
    {
        return session('user_role') === HakAkses::SUPERADMIN;
    }

    /** Boleh mengelola pembayaran ini: mitra tidak terdaftar memakai izin penagihan, lainnya izin pembayaran. */
    public static function bolehKelola(Pembayaran $pembayaran): bool
    {
        return punyaIzin($pembayaran->customer_id ? 'pembayaran' : 'penagihan');
    }

    public static function perluPersetujuanBatal(Pembayaran $pembayaran): bool
    {
        if (self::superadmin() || ! $pembayaran->sudahSah()) {
            return false;
        }
        $penagihan = $pembayaran->penagihan;

        return $pembayaran->status === 'lunas' || ($penagihan && $penagihan->totalDikonfirmasi() >= $penagihan->totalNominal());
    }

    /** Batalkan langsung atau ajukan. Mengembalikan pesan sukses. */
    public static function batal(Pembayaran $pembayaran, ?string $alasan, string $aksi = 'pembayaran.batal'): string
    {
        $alasan = trim((string) $alasan);
        $pengajuan = DB::transaction(function () use ($pembayaran, $alasan, $aksi) {
            $pembayaran = PembayaranTagihan::kunci($pembayaran->id);
            self::pastikan($pembayaran->status !== 'cancel', 'Pembayaran ini sudah dibatalkan.');
            // menolak kiriman mitra yang masih pending: alur lama, alasan opsional
            self::pastikan($alasan !== '' || ! $pembayaran->sudahSah(), 'Alasan pembatalan wajib diisi.');
            self::pastikanTidakMenunggu($pembayaran);
            if (! self::perluPersetujuanBatal($pembayaran)) {
                PembayaranTagihan::batalkan($pembayaran, $alasan, $aksi);

                return null;
            }

            return self::simpan($pembayaran, 'batal', $alasan, null, null);
        });
        if (! $pengajuan) {
            return 'Pembayaran dibatalkan (data tetap tersimpan).';
        }
        self::kabariSuperadmin($pengajuan);

        return 'Pembatalan diajukan ke superadmin. Pembayaran tetap berlaku sampai disetujui.';
    }

    /** Ajukan perubahan (admin) atau terapkan langsung (superadmin). $isian sudah tervalidasi. */
    public static function edit(Pembayaran $pembayaran, array $isian, string $alasan): string
    {
        $alasan = trim($alasan);
        self::pastikan($alasan !== '', 'Alasan perubahan wajib diisi.');
        $langsung = self::superadmin();
        $pengajuan = DB::transaction(function () use ($pembayaran, $isian, $alasan, $langsung) {
            $pembayaran = PembayaranTagihan::kunci($pembayaran->id);
            self::pastikan($pembayaran->sudahSah(), 'Hanya pembayaran yang sudah dikonfirmasi yang bisa diubah.');
            self::pastikan(! $pembayaran->dariSaldo(), 'Pembayaran dari saldo tidak bisa diubah. Batalkan lalu catat ulang.');
            self::pastikanTidakMenunggu($pembayaran);

            $lama = self::nilai($pembayaran);
            $baru = self::rapikan($isian);
            $sesudah = array_filter($baru, fn ($v, $k) => (string) $v !== (string) $lama[$k], ARRAY_FILTER_USE_BOTH);
            self::pastikan($sesudah !== [], 'Tidak ada data yang diubah.');
            // data lama boleh tetap kosong, tetapi yang sudah lengkap tidak boleh dikosongkan
            $kurang = CaraBayar::kurang($baru);
            self::pastikan($kurang === null || ($kurang === CaraBayar::kurang($lama) && $baru['metode'] === $lama['metode']), (string) $kurang);
            $sebelum = array_intersect_key($lama, $sesudah);
            self::pastikanNominal($pembayaran, $sesudah);

            $p = self::simpan($pembayaran, 'edit', $alasan, $sebelum, $sesudah, $langsung);
            if ($langsung) {
                self::terapkan($pembayaran, $p);
            }

            return $p;
        });
        if ($langsung) {
            return 'Pembayaran diperbarui.';
        }
        self::kabariSuperadmin($pengajuan);

        return 'Perubahan diajukan ke superadmin. Data lama tetap berlaku sampai disetujui.';
    }

    public static function setujui(PengajuanPembayaran $pengajuan): void
    {
        $pengajuan = DB::transaction(function () use ($pengajuan) {
            [$p, $pembayaran] = self::kunciPengajuan($pengajuan);
            self::pastikan($pembayaran->sudahSah(), 'Pembayaran ini sudah dibatalkan. Tolak saja pengajuannya.');
            if ($p->jenis === 'batal') {
                PembayaranTagihan::batalkan($pembayaran, $p->alasan);
            } else {
                $kini = array_intersect_key(self::nilai($pembayaran), $p->sebelum ?? []);
                foreach ($p->sebelum ?? [] as $k => $v) {
                    self::pastikan((string) $v === (string) $kini[$k], 'Data pembayaran sudah berubah sejak diajukan. Tolak lalu minta diajukan ulang.');
                }
                self::pastikanNominal($pembayaran, $p->sesudah);
                self::terapkan($pembayaran, $p);
            }

            return self::putuskan($p, 'disetujui');
        });
        self::kabariPengaju($pengajuan);
    }

    public static function tolak(PengajuanPembayaran $pengajuan, string $catatan): void
    {
        self::pastikan(trim($catatan) !== '', 'Alasan penolakan wajib diisi.');
        $pengajuan = DB::transaction(fn () => self::putuskan(self::kunciPengajuan($pengajuan)[0], 'ditolak', trim($catatan)));
        self::kabariPengaju($pengajuan);
    }

    /** Pengaju menarik pengajuannya sendiri sebelum diputus. */
    public static function tarik(PengajuanPembayaran $pengajuan): void
    {
        DB::transaction(function () use ($pengajuan) {
            $p = self::kunciPengajuan($pengajuan)[0];
            self::pastikan((int) $p->diajukan_oleh === (int) session('user_id'), 'Hanya pengaju yang bisa menarik pengajuan ini.');
            self::putuskan($p, 'ditarik');
        });
    }

    /** Pengajuan untuk ditampilkan di halaman tagihan: semua yang menunggu + beberapa riwayat terakhir. */
    public static function untukTagihan(iterable $penagihanIds): Collection
    {
        if (! self::tersedia()) {
            return collect();
        }
        $dasar = fn () => PengajuanPembayaran::with('pembayaran', 'penagihan')->whereIn('penagihan_id', $penagihanIds)->latest('id');

        return $dasar()->where('status', 'menunggu')->get()->concat($dasar()->where('status', '!=', 'menunggu')->limit(10)->get());
    }

    public static function menunggu(): Collection
    {
        return self::tersedia()
            ? PengajuanPembayaran::with('pembayaran', 'penagihan')->where('status', 'menunggu')->oldest('id')->get()
            : collect();
    }

    public static function jumlahMenunggu(): int
    {
        return self::tersedia() ? PengajuanPembayaran::where('status', 'menunggu')->count() : 0;
    }

    /** Halaman tagihan tempat pengajuan ini diputus. */
    public static function tautan(PengajuanPembayaran $p): string
    {
        $tagihan = $p->penagihan;
        $url = $tagihan && ! $tagihan->customer_id
            ? route('mitra-luar.show', $tagihan->id)
            : route('penagihan-admin.show', $tagihan->customer_id ?? $p->pembayaran->customer_id ?? 0);

        return $url . '#pengajuan-' . $p->id;
    }

    /** Nilai isian form edit saat ini (juga dipakai tombol Edit di tampilan). */
    public static function nilai(Pembayaran $b): array
    {
        return self::rapikan($b->only(array_keys(PengajuanPembayaran::KOLOM)));
    }

    private static function rapikan(array $d): array
    {
        $hasil = [];
        foreach (array_keys(PengajuanPembayaran::KOLOM) as $k) {
            $v = $d[$k] ?? null;
            $v = is_string($v) ? trim($v) : $v;
            $hasil[$k] = $v === '' || $v === null ? null : match ($k) {
                'jumlah_dibayar', 'bank_id', 'kas_id' => (int) $v,
                'tanggal_bayar' => Carbon::parse($v)->format('Y-m-d'),
                'waktu_transfer' => Carbon::parse($v)->format('Y-m-d H:i'),
                'rekening_pengirim' => preg_replace('/[\s.\-]+/', '', $v),
                default => (string) $v,
            };
        }
        if ($hasil['metode'] === 'tunai') { // sama dengan pencatatan: data rekening hanya untuk transfer
            foreach (['bank_id', 'nama_pengirim', 'bank_pengirim', 'rekening_pengirim', 'waktu_transfer'] as $k) {
                $hasil[$k] = null;
            }
        } else {
            $hasil['kas_id'] = null;
        }

        return $hasil;
    }

    /** Nominal baru + pembayaran lain yang belum dibatalkan tidak boleh melebihi tagihan. */
    private static function pastikanNominal(Pembayaran $pembayaran, array $sesudah): void
    {
        if (! isset($sesudah['jumlah_dibayar'])) {
            return;
        }
        self::pastikan($pembayaran->kelebihan <= 0, 'Sebagian uangnya sudah masuk saldo mitra, jadi nominalnya tidak bisa diubah. Batalkan lalu catat ulang.');
        $tagihan = Penagihan::with('laporan_kerja.tagihan', 'penjualan', 'pembayaran')->findOrFail($pembayaran->penagihan_id);
        $maks = $tagihan->totalNominal() - $tagihan->pembayaran->where('status', '!=', 'cancel')->where('id', '!=', $pembayaran->id)->sum('jumlah_dibayar');
        self::pastikan($sesudah['jumlah_dibayar'] <= $maks, 'Nominal melebihi tagihan. Maksimal ' . formatRupiah(max(0, $maks)) . '.');
    }

    private static function terapkan(Pembayaran $pembayaran, PengajuanPembayaran $p): void
    {
        $pembayaran->fill($p->sesudah);
        [$sebelum, $sesudah] = Audit::perubahan($pembayaran);
        $pembayaran->save();
        $tagihan = Penagihan::findOrFail($pembayaran->penagihan_id);
        PembayaranTagihan::perbaruiStatus($tagihan);
        Audit::catat('pembayaran.edit', $pembayaran, null, 'Ubah pembayaran inv ' . $tagihan->nomorInvoice()
            . ' diajukan ' . $p->diajukan_nama . ' (' . $p->alasan . ')', $sebelum, $sesudah);
    }

    private static function simpan(Pembayaran $b, string $jenis, string $alasan, ?array $sebelum, ?array $sesudah, bool $langsung = false): PengajuanPembayaran
    {
        $p = PengajuanPembayaran::create([
            'pembayaran_id' => $b->id,
            'penagihan_id' => $b->penagihan_id,
            'jenis' => $jenis,
            'status' => $langsung ? 'disetujui' : 'menunggu',
            'alasan' => mb_substr($alasan, 0, 255),
            'sebelum' => $sebelum,
            'sesudah' => $sesudah,
            'diajukan_oleh' => session('user_id'),
            'diajukan_nama' => session('user_name'),
        ] + ($langsung ? ['diputus_oleh' => session('user_id'), 'diputus_nama' => session('user_name'), 'diputus_at' => now()] : []));
        if (! $langsung) {
            Audit::catat('pembayaran.ajukan_' . $jenis, $b, null, 'Ajukan ' . ($jenis === 'batal' ? 'pembatalan' : 'perubahan') . ' pembayaran '
                . formatRupiah($b->jumlah_dibayar) . ' (' . $alasan . ')', $sebelum, $sesudah);
        }

        return $p;
    }

    private static function putuskan(PengajuanPembayaran $p, string $status, ?string $catatan = null): PengajuanPembayaran
    {
        $p->update(['status' => $status, 'catatan_putusan' => $catatan ? mb_substr($catatan, 0, 255) : null,
            'diputus_oleh' => session('user_id'), 'diputus_nama' => session('user_name'), 'diputus_at' => now()]);
        Audit::catat('pembayaran.pengajuan_' . $status, $p, null, 'Pengajuan ' . $p->jenis . ' pembayaran #' . $p->pembayaran_id . ' ' . $status
            . ($catatan ? ' (' . $catatan . ')' : ''));

        return $p;
    }

    /** @return array{0: PengajuanPembayaran, 1: Pembayaran} terkunci; hanya yang masih menunggu */
    private static function kunciPengajuan(PengajuanPembayaran $pengajuan): array
    {
        $pembayaran = PembayaranTagihan::kunci($pengajuan->pembayaran_id);
        $p = PengajuanPembayaran::whereKey($pengajuan->id)->lockForUpdate()->firstOrFail();
        self::pastikan($p->status === 'menunggu', 'Pengajuan ini sudah diputus sebelumnya.');

        return [$p, $pembayaran];
    }

    private static function pastikanTidakMenunggu(Pembayaran $b): void
    {
        self::pastikan(! PengajuanPembayaran::where('pembayaran_id', $b->id)->where('status', 'menunggu')->exists(),
            'Pembayaran ini masih punya pengajuan yang menunggu persetujuan.');
    }

    private static function pastikan(bool $syarat, string $pesan): void
    {
        if (! $syarat) {
            throw ValidationException::withMessages(['pengajuan' => $pesan]);
        }
    }

    private static function kabariSuperadmin(PengajuanPembayaran $p): void
    {
        PembayaranTagihan::kabari(function () use ($p) {
            $pesan = '<b>' . ($p->jenis === 'batal' ? 'Pembatalan' : 'Perubahan') . " pembayaran perlu persetujuan</b>\n"
                . 'Invoice: ' . e($p->penagihan?->nomorInvoice()) . ' · ' . formatRupiah($p->pembayaran->jumlah_dibayar) . "\n"
                . implode('', array_map(fn ($r) => e("{$r[0]}: {$r[1]} → {$r[2]}") . "\n", $p->perubahan()))
                . 'Diajukan: ' . e($p->diajukan_nama) . "\nAlasan: " . e($p->alasan) . "\n" . self::tautan($p);
            self::kirim(User::aktif()->where('role', HakAkses::SUPERADMIN)->get(['id', 'id_telegram']), $pesan, true);
        });
    }

    private static function kabariPengaju(PengajuanPembayaran $p): void
    {
        PembayaranTagihan::kabari(function () use ($p) {
            $pesan = '<b>Pengajuan ' . ($p->jenis === 'batal' ? 'pembatalan' : 'perubahan') . ' pembayaran ' . $p->status . "</b>\n"
                . 'Invoice: ' . e($p->penagihan?->nomorInvoice()) . "\nDiputus: " . e($p->diputus_nama)
                . ($p->catatan_putusan ? "\nAlasan: " . e($p->catatan_putusan) : '') . "\n" . self::tautan($p);
            self::kirim(User::whereKey($p->diajukan_oleh)->get(['id', 'id_telegram']), $pesan);
        });
    }

    /** Telegram per chat (ikut tercatat di pusat notifikasi); akun tanpa Telegram tetap mendapat riwayatnya. */
    public static function kirim(Collection $penerima, string $pesan, bool $cadanganGudang = false): void
    {
        if ($penerima->isEmpty() && $cadanganGudang) { // cermin user lokal belum terisi
            $penerima = collect(ApiResponse::get('/api/get-user-admin')->json())
                ->filter(fn ($u) => ($u['role'] ?? null) === HakAkses::SUPERADMIN && adminAktif($u))->map(fn ($u) => (object) $u);
        }
        foreach ($penerima->groupBy(fn ($u) => trim((string) ($u->id_telegram ?? ''))) as $chat => $akun) {
            $ids = $akun->pluck('id')->all();
            if ((string) $chat !== '') {
                sendMessage($pesan, (string) $chat, $ids);
            } else {
                [$judul, $isi, $url] = PusatNotifikasi::uraiPesan($pesan);
                PusatNotifikasi::catat($ids, 'sistem', $judul, $isi, $url);
            }
        }
    }
}

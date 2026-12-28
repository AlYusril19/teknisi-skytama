<?php

namespace App\Services;

use App\Models\GajiDetailDefault;
use App\Models\ItemGaji;
use App\Models\PengajuanGaji;
use App\Models\PeranUser;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Satu pintu perubahan gaji (`gaji_detail_default`) dan sifat item gaji, karena keduanya menentukan tarif tagihan.
 * - superadmin & owner: langsung berlaku;
 * - pemegang izin gaji lainnya: diajukan, gaji lama berlaku sampai superadmin / owner menyetujui.
 * Persetujuan aktif hanya bila saklar `gaji_perlu_persetujuan` = 1 dan tabelnya ada; selain itu semua langsung berlaku.
 * Tabel `pengajuan_gaji` juga mencatat perubahan langsung (riwayat). Nominal tidak ditulis ke audit log dan Telegram,
 * karena keduanya bisa dibaca orang tanpa izin gaji.
 */
class PersetujuanGaji
{
    public const SAKLAR = 'gaji_perlu_persetujuan';

    /** Role yang memutuskan pengajuan dan boleh mengubah saklarnya. */
    public const PEMUTUS = [HakAkses::SUPERADMIN, 'owner'];

    private const LANGSUNG = [
        'tambah' => 'Item gaji berhasil ditambahkan.',
        'ubah' => 'Gaji berhasil diubah.',
        'hapus' => 'Item gaji berhasil dihapus dari pemiliknya.',
        'kosongkan' => 'Gaji berhasil dikosongkan.',
        'item' => 'item gaji berhasil diedit',
    ];

    public static function tersedia(): bool
    {
        static $ada = null;
        if ($ada) {
            return true;
        }
        try {
            return $ada = Schema::hasTable('pengajuan_gaji');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function aktif(): bool
    {
        return (string) PengaturanTagihan::get(self::SAKLAR) === '1' && self::tersedia();
    }

    public static function pemutus(?string $role = null): bool
    {
        return in_array($role ?? session('user_role'), self::PEMUTUS, true);
    }

    /** User yang login harus mengajukan dulu? */
    public static function perlu(): bool
    {
        return self::aktif() && ! self::pemutus();
    }

    public static function tambah(?int $teknisiId, ?string $role, int $itemId, int $jumlah, bool $aktif, ?string $alasan): string
    {
        return self::proses($alasan, function () use ($teknisiId, $role, $itemId, $jumlah, $aktif) {
            $item = self::kunciItem($itemId);

            return self::susun('tambah', $teknisiId, $role, $item, null, null,
                ['jenis' => $item?->jenis, 'jumlah' => $jumlah, 'aktif' => (int) $aktif]);
        });
    }

    public static function ubah(int $barisId, int $jumlah, bool $aktif, ?string $alasan): string
    {
        return self::proses($alasan, function () use ($barisId, $jumlah, $aktif) {
            [$b, $item] = self::kunciBaris($barisId);
            $lama = ['jumlah' => (int) $b->jumlah, 'aktif' => (int) $b->aktif];
            $baru = ['jumlah' => $jumlah, 'aktif' => (int) $aktif];
            self::pastikan($lama !== $baru, 'Tidak ada data yang diubah.');

            return self::susun('ubah', $b->teknisi_id, $b->role, $item, $b->id, $lama, $baru);
        });
    }

    public static function hapus(int $barisId, ?string $alasan): string
    {
        return self::proses($alasan, function () use ($barisId) {
            [$b, $item] = self::kunciBaris($barisId);

            return self::susun('hapus', $b->teknisi_id, $b->role, $item, $b->id, self::potret($b), null);
        });
    }

    /** Hapus semua baris gaji satu pemilik, termasuk yang nonaktif dan bernilai 0. */
    public static function kosongkan(?int $teknisiId, ?string $role, ?string $alasan): string
    {
        return self::proses($alasan, function () use ($teknisiId, $role) {
            $baris = self::kunciMilik($teknisiId, $role);
            self::pastikan($baris->isNotEmpty(), 'Gaji ini sudah kosong.');

            return self::susun('kosongkan', $teknisiId, $role, null, null, $baris->map(fn ($b) => self::potret($b))->all(), null);
        });
    }

    /**
     * Edit master item gaji. Hanya perubahan SIFAT pada item yang sedang dipakai yang memengaruhi tagihan,
     * jadi hanya itu yang perlu persetujuan; nama, status, dan nominal contoh langsung berlaku.
     */
    public static function ubahItem(int $itemId, array $data, ?string $alasan): string
    {
        $pengaruh = false;

        return self::proses($alasan, function () use ($itemId, $data, &$pengaruh) {
            $item = self::kunciItem($itemId) ?? abort(404);
            $item->fill($data);
            $baru = array_intersect_key($item->getAttributes(), $item->getDirty());
            $lama = array_intersect_key($item->getRawOriginal(), $baru);
            $pengaruh = array_intersect_key($baru, ItemGaji::SIFAT) !== []
                && GajiDetailDefault::where('item_gaji_id', $itemId)->exists();
            $item->discardChanges();

            return self::susun('item', null, null, $item, null, $lama, $baru);
        }, function () use (&$pengaruh) {
            return $pengaruh;
        });
    }

    public static function setujui(int $id): void
    {
        $p = DB::transaction(function () use ($id) {
            $p = self::kunciPengajuan($id);
            self::terapkan($p);

            return self::putuskan($p, 'disetujui');
        });
        self::kabariPengaju($p);
    }

    public static function tolak(int $id, string $catatan): void
    {
        self::pastikan(trim($catatan) !== '', 'Alasan penolakan wajib diisi.');
        $p = DB::transaction(fn () => self::putuskan(self::kunciPengajuan($id), 'ditolak', trim($catatan)));
        self::kabariPengaju($p);
    }

    /** Pengaju menarik pengajuannya sendiri sebelum diputus. */
    public static function tarik(int $id): void
    {
        DB::transaction(function () use ($id) {
            $p = self::kunciPengajuan($id);
            self::pastikan((int) $p->diajukan_oleh === (int) session('user_id'), 'Hanya pengaju yang bisa menarik pengajuan ini.');
            self::putuskan($p, 'ditarik');
        });
    }

    /** Semua yang menunggu + beberapa riwayat terakhir. $saring = pembatas query (satu pemilik, satu jenis). */
    public static function daftar(?callable $saring = null): Collection
    {
        if (! self::tersedia()) {
            return collect();
        }
        $dasar = function () use ($saring) {
            $q = PengajuanGaji::query();
            if ($saring) {
                $saring($q);
            }

            return $q;
        };

        return $dasar()->where('status', 'menunggu')->oldest('id')->get()
            ->concat($dasar()->where('status', '!=', 'menunggu')->latest('id')->limit(10)->get());
    }

    public static function jumlahMenunggu(): int
    {
        return self::tersedia() ? PengajuanGaji::where('status', 'menunggu')->count() : 0;
    }

    /** Pengajuan menunggu yang menyebut item ini (item tidak boleh dihapus dulu). */
    public static function menungguItem(int $itemId): int
    {
        return self::tersedia() ? PengajuanGaji::where('status', 'menunggu')->where('item_gaji_id', $itemId)->count() : 0;
    }

    // ---------- alur bersama ----------

    /**
     * Susun perubahan di dalam transaksi (baris terkunci), lalu terapkan langsung atau simpan sebagai pengajuan.
     *
     * @param  callable(): PengajuanGaji  $susun
     * @param  (callable(): bool)|null  $memengaruhiTagihan  false = tidak perlu persetujuan
     */
    private static function proses(?string $alasan, callable $susun, ?callable $memengaruhiTagihan = null): string
    {
        $alasan = trim((string) $alasan) ?: null;
        $p = DB::transaction(function () use ($alasan, $susun, $memengaruhiTagihan) {
            $p = $susun();
            $p->alasan = $alasan ? mb_substr($alasan, 0, 255) : null;
            $p->diajukan_oleh = session('user_id');
            $p->diajukan_nama = session('user_name');
            self::pastikanTidakMenunggu($p);

            if (self::perlu() && (! $memengaruhiTagihan || $memengaruhiTagihan())) {
                self::pastikan($alasan !== null, 'Alasan wajib diisi karena perubahan ini perlu persetujuan superadmin / owner.');
                self::pastikanBisa($p);
                $p->status = 'menunggu';
                $p->save();
                Audit::catat('gaji.ajukan', $p, null, 'Ajukan: ' . $p->judul() . " ({$alasan})");

                return $p;
            }
            self::terapkan($p);
            $p->status = 'disetujui';
            if (self::tersedia() && ($p->sebelum || $p->sesudah)) {
                $p->fill(['diputus_oleh' => session('user_id'), 'diputus_nama' => session('user_name'), 'diputus_at' => now()])->save();
            }

            return $p;
        });
        if ($p->status !== 'menunggu') {
            return self::LANGSUNG[$p->jenis];
        }
        self::kabariPemutus($p);

        return 'Perubahan diajukan ke superadmin / owner. Gaji lama tetap berlaku sampai disetujui.';
    }

    private static function susun(string $jenis, $teknisiId, ?string $role, ?ItemGaji $item, ?int $barisId, ?array $sebelum, ?array $sesudah): PengajuanGaji
    {
        return new PengajuanGaji([
            'jenis' => $jenis,
            'teknisi_id' => $teknisiId,
            'role' => $role,
            'pemilik_nama' => $jenis === 'item' ? null : PemilikGaji::nama($teknisiId === null ? null : (int) $teknisiId, $role),
            'baris_id' => $barisId,
            'item_gaji_id' => $item?->id,
            'item_nama' => $item?->nama,
            'sebelum' => $sebelum,
            'sesudah' => $sesudah,
        ]);
    }

    /** Tolak bila keadaan sekarang sudah tidak cocok dengan perubahan ini. Mengembalikan baris yang terkena. */
    private static function pastikanBisa(PengajuanGaji $p)
    {
        $usang = 'Data gaji sudah berubah sejak diajukan. Tolak lalu minta diajukan ulang.';
        switch ($p->jenis) {
            case 'tambah':
                $item = self::kunciItem((int) $p->item_gaji_id);
                self::pastikan($item !== null, 'Item gaji ini sudah dihapus.');
                self::pastikan((bool) $item->aktif, "Item gaji {$item->nama} nonaktif. Aktifkan dulu di menu Item Gaji.");
                self::pastikan(! PemilikGaji::baris($p->teknisi_id ? (int) $p->teknisi_id : null, $p->role)->where('item_gaji_id', $item->id)->exists(),
                    'Item gaji ini sudah ditambahkan untuk ' . $p->pemilik_nama . '.');

                return null;
            case 'ubah':
            case 'hapus':
                $b = GajiDetailDefault::whereKey($p->baris_id)->lockForUpdate()->first();
                self::pastikan($b !== null, $usang);
                $kini = self::potret($b);
                foreach (array_diff_key($p->sebelum, ['nama' => 1]) as $k => $v) {
                    self::pastikan($kini[$k] == $v, $usang);
                }

                return $b;
            case 'kosongkan':
                $baris = self::kunciMilik($p->teknisi_id ? (int) $p->teknisi_id : null, $p->role);
                $inti = fn (array $semua) => collect($semua)->map(fn ($b) => [$b['id'], $b['item_gaji_id'], $b['jenis'], $b['jumlah'], $b['aktif']])->sortBy(0)->values()->all();
                self::pastikan($inti($p->sebelum) == $inti($baris->map(fn ($b) => self::potret($b))->all()), $usang);

                return $baris;
            default:
                $item = self::kunciItem((int) $p->item_gaji_id);
                self::pastikan($item !== null, 'Item gaji ini sudah dihapus.');
                foreach ($p->sebelum ?? [] as $k => $v) {
                    self::pastikan($item->getRawOriginal($k) == $v, $usang);
                }

                return $item;
        }
    }

    private static function terapkan(PengajuanGaji $p): void
    {
        $sasaran = self::pastikanBisa($p);
        switch ($p->jenis) {
            case 'tambah':
                GajiDetailDefault::create(['teknisi_id' => $p->teknisi_id, 'role' => $p->role, 'item_gaji_id' => $p->item_gaji_id] + $p->sesudah);
                break;
            case 'ubah':
            case 'item':
                $sasaran->update($p->sesudah ?? []);
                break;
            case 'hapus':
                $sasaran->delete();
                break;
            case 'kosongkan':
                GajiDetailDefault::whereIn('id', $sasaran->pluck('id'))->delete();
        }
        if ($p->sebelum || $p->sesudah) {
            Audit::catat('gaji.' . $p->jenis, $p->jenis === 'item' ? 'ItemGaji' : 'GajiDetailDefault', $p->jenis === 'item' ? $p->item_gaji_id : $p->baris_id,
                $p->judul() . ($p->diajukan_oleh != session('user_id') ? " (diajukan {$p->diajukan_nama})" : ''));
        }
    }

    private static function putuskan(PengajuanGaji $p, string $status, ?string $catatan = null): PengajuanGaji
    {
        $p->update(['status' => $status, 'catatan_putusan' => $catatan ? mb_substr($catatan, 0, 255) : null,
            'diputus_oleh' => session('user_id'), 'diputus_nama' => session('user_name'), 'diputus_at' => now()]);
        Audit::catat('gaji.pengajuan_' . $status, $p, null, $p->judul() . ' ' . $status . ($catatan ? " ({$catatan})" : ''));

        return $p;
    }

    /** Satu item milik satu orang hanya boleh punya satu pengajuan menunggu; "kosongkan" bentrok dengan semuanya. */
    private static function pastikanTidakMenunggu(PengajuanGaji $p): void
    {
        if (! self::tersedia()) {
            return;
        }
        $q = PengajuanGaji::where('status', 'menunggu');
        if ($p->jenis === 'item') {
            $q->where('jenis', 'item')->where('item_gaji_id', $p->item_gaji_id);
        } else {
            $q->where('jenis', '!=', 'item')->where('teknisi_id', $p->teknisi_id)->where('role', $p->role);
            if ($p->jenis !== 'kosongkan') {
                $q->where(fn ($w) => $w->where('jenis', 'kosongkan')->orWhere('item_gaji_id', $p->item_gaji_id));
            }
        }
        self::pastikan(! $q->exists(), 'Masih ada pengajuan yang menunggu persetujuan untuk data ini. Putuskan atau tarik dulu pengajuannya.');
    }

    // ---------- kunci baris: semua perubahan mengunci baris item_gaji-nya, jadi tidak ada dua perubahan bersamaan ----------

    private static function kunciItem(int $id): ?ItemGaji
    {
        return ItemGaji::whereKey($id)->lockForUpdate()->first();
    }

    /** @return array{0: GajiDetailDefault, 1: ?ItemGaji} */
    private static function kunciBaris(int $id): array
    {
        $item = self::kunciItem((int) GajiDetailDefault::findOrFail($id)->item_gaji_id);

        return [GajiDetailDefault::whereKey($id)->lockForUpdate()->firstOrFail(), $item];
    }

    private static function kunciMilik(?int $teknisiId, ?string $role): Collection
    {
        ItemGaji::whereIn('id', PemilikGaji::baris($teknisiId, $role)->pluck('item_gaji_id'))->orderBy('id')->lockForUpdate()->get();

        return PemilikGaji::baris($teknisiId, $role)->with('itemGaji')->orderBy('id')->lockForUpdate()->get();
    }

    private static function kunciPengajuan(int $id): PengajuanGaji
    {
        $p = PengajuanGaji::whereKey($id)->lockForUpdate()->firstOrFail();
        self::pastikan($p->status === 'menunggu', 'Pengajuan ini sudah diputus sebelumnya.');

        return $p;
    }

    private static function potret(GajiDetailDefault $b): array
    {
        return ['id' => (int) $b->id, 'item_gaji_id' => (int) $b->item_gaji_id, 'nama' => $b->itemGaji?->nama,
            'jenis' => $b->jenis, 'jumlah' => (int) $b->jumlah, 'aktif' => (int) $b->aktif];
    }

    private static function pastikan(bool $syarat, string $pesan): void
    {
        if (! $syarat) {
            throw ValidationException::withMessages(['gaji' => $pesan]);
        }
    }

    // ---------- kabar ----------

    /** Akun aktif dengan role efektif superadmin / owner (role di web ini bisa berbeda dari Gudang). */
    public static function penerimaPemutus(string $izin = 'gaji'): Collection
    {
        return User::aktif()->where(fn ($q) => $q->whereIn('role', self::PEMUTUS)
            ->orWhereIn('id', PeranUser::whereIn('peran_kode', self::PEMUTUS)->select('user_id')))->get()
            ->filter(function ($u) use ($izin) {
                $role = HakAkses::peranUntuk($u->id, $u->role);

                return self::pemutus($role) && HakAkses::punya($izin, $role);
            })->values();
    }

    private static function kabariPemutus(PengajuanGaji $p): void
    {
        PembayaranTagihan::kabari(function () use ($p) {
            PersetujuanPembayaran::kirim(self::penerimaPemutus(), "<b>Perubahan gaji perlu persetujuan</b>\n" . e($p->judul())
                . "\nDiajukan: " . e($p->diajukan_nama) . "\nAlasan: " . e($p->alasan) . "\n" . self::tautan($p), true);
        });
    }

    private static function kabariPengaju(PengajuanGaji $p): void
    {
        PembayaranTagihan::kabari(function () use ($p) {
            PersetujuanPembayaran::kirim(User::whereKey($p->diajukan_oleh)->get(['id', 'id_telegram']), "<b>Pengajuan gaji {$p->status}</b>\n"
                . e($p->judul()) . "\nDiputus: " . e($p->diputus_nama)
                . ($p->catatan_putusan ? "\nAlasan: " . e($p->catatan_putusan) : '') . "\n" . self::tautan($p));
        });
    }

    public static function tautan(PengajuanGaji $p): string
    {
        return route('gaji-default.index') . '#pengajuan-' . $p->id;
    }
}

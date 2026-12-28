<?php

namespace App\Services;

use App\Models\LaporanKerja;
use App\Models\MitraLuar;
use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\Tiket;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pencarian data di navbar admin (public/js/cari-global.js). Lihat docs/DOKUMENTASI.md §5c.
 *
 * - Hanya membaca DB lokal, jadi cepat. Pelanggan Billing diambil browser terpisah lewat pelanggan-billing.cari
 *   supaya Billing yang lambat tidak menahan hasil lain. Menu dicari di browser.
 * - Tiap kelompok hanya dicari bila role punya izinnya, sama dengan izin halaman tujuannya.
 * - Semua kata harus cocok, boleh di kolom berbeda. Kelompok yang gagal dilewati, yang lain tetap tampil.
 */
class PencarianAdmin
{
    /** Izin yang membuat pencarian data berguna; dipakai juga di route cari.index. */
    public const IZIN = ['laporan.lihat', 'work_order', 'tiket', 'penagihan', 'pembayaran'];

    public const MIN_HURUF = 2;

    private const PER_KELOMPOK = 5;

    /** Salinan nama mitra, dibaca sekali per pencarian. */
    private static array $mitra = [];

    /** @return array<int, array{judul: string, ikon: string, semua: ?string, isi: array}> */
    public static function cari(string $teks): array
    {
        $teks = trim(preg_replace('/\s+/u', ' ', $teks));
        if (mb_strlen($teks) < self::MIN_HURUF) {
            return [];
        }
        $kata = array_slice(explode(' ', $teks), 0, 6);
        self::$mitra = ApiFinance::namaPelanggan();
        $hasil = [];
        foreach (self::kelompok($teks) as $kunci => [$judul, $ikon, $izin, $semua, $ambil]) {
            if (! HakAkses::punyaSalahSatu($izin)) {
                continue;
            }
            try {
                $isi = $ambil($kata);
            } catch (\Throwable $e) {
                Log::info("Pencarian {$kunci} dilewati: " . $e->getMessage());
                continue;
            }
            if ($isi) {
                $hasil[] = ['judul' => $judul, 'ikon' => $ikon, 'isi' => $isi,
                    // daftar lengkap hanya bila hasil terpotong; halaman daftar mencari teks utuh, jadi hanya untuk satu kata
                    'semua' => count($isi) >= self::PER_KELOMPOK && count($kata) === 1 ? $semua : null];
            }
        }

        return $hasil;
    }

    private static function kelompok(string $teks): array
    {
        return [
            'wo' => ['Work order', 'bx-task', ['work_order'], route('work-order.index', ['status' => 'semua', 'q' => $teks]), fn ($k) => self::workOrder($k)],
            'tiket' => ['Tiket pelanggan', 'bx-support', ['tiket'], route('tiket.index', ['status' => 'semua', 'q' => $teks]), fn ($k) => self::tiket($k)],
            'laporan' => ['Laporan kerja', 'bx-notepad', ['laporan.lihat'], route('laporan-admin.index', ['search' => $teks]), fn ($k) => self::laporan($k)],
            'tagihan' => ['Tagihan', 'bx-receipt', ['penagihan', 'pembayaran'], null, fn ($k) => self::tagihan($k)],
            'pembayaran' => ['Pembayaran', 'bx-wallet', ['pembayaran'], null, fn ($k) => self::pembayaran($k)],
            'staff' => ['Laporan per teknisi', 'bx-user', ['laporan.lihat'], null, fn ($k) => self::staff($k)],
        ];
    }

    private static function workOrder(array $kata): array
    {
        $q = WorkOrder::with(['jenis:id,nama', 'pelanggan']);
        self::semuaKata($q, $kata, fn ($w, $suka) => $w->orWhere('nomor', 'like', $suka)->orWhere('desa', 'like', $suka)->orWhere('alamat', 'like', $suka)->orWhere('deskripsi', 'like', $suka)
            ->orWhereHas('jenis', fn ($j) => $j->where('nama', 'like', $suka))
            ->orWhereHas('pelanggan', fn ($p) => self::json($p, 'snapshot', ['nama', 'alias', 'kode'], $suka)));

        return $q->latest('id')->limit(self::PER_KELOMPOK)->get()->map(fn ($w) => self::baris(
            route('work-order.show', $w->id),
            $w->nomor . ' · ' . ($w->jenis->nama ?? 'Work order'),
            [$w->pelanggan->first()->snapshot['nama'] ?? null, $w->desa, self::tanggal($w->created_at)],
            WorkOrder::STATUS[$w->status] ?? $w->status, WorkOrder::WARNA[$w->status] ?? null))->all();
    }

    private static function tiket(array $kata): array
    {
        $q = Tiket::query();
        self::semuaKata($q, $kata, fn ($w, $suka) => self::json($w, 'pelanggan', ['nama', 'alias', 'kode'], $suka)
            ->orWhere('nomor', 'like', $suka)->orWhere('keluhan', 'like', $suka)->orWhere('desa', 'like', $suka));

        return $q->latest('id')->limit(self::PER_KELOMPOK)->get()->map(fn ($t) => self::baris(
            route('tiket.show', $t->id),
            $t->nomor . ' · ' . ($t->pelanggan['nama'] ?? 'Tanpa pelanggan'),
            [Str::limit((string) $t->keluhan, 70), $t->desa, self::tanggal($t->created_at)],
            Tiket::STATUS[$t->status] ?? $t->status, Tiket::WARNA[$t->status] ?? null))->all();
    }

    private static function laporan(array $kata): array
    {
        $luar = LaporanKerja::adaKolomMitraLuar();
        $q = LaporanKerja::query();
        self::semuaKata($q, $kata, function ($w, $suka, $k) use ($luar) {
            $w->orWhere('jenis_kegiatan', 'like', $suka)->orWhere('keterangan_kegiatan', 'like', $suka)->orWhere('alamat_kegiatan', 'like', $suka)
                ->orWhereIn('user_id', self::idUser($suka))->orWhereIn('customer_id', self::idMitra($k))->atauWorkOrder($k);
            if ($luar) {
                $w->orWhereIn('mitra_luar_id', MitraLuar::where('nama', 'like', $suka)->select('id'));
            }
        });
        $data = $q->orderByDesc('tanggal_kegiatan')->orderByDesc('id')->limit(self::PER_KELOMPOK)->get();
        $nama = User::whereIn('id', $data->pluck('user_id'))->pluck('name', 'id');
        $warna = ['selesai' => 'bg-label-success', 'pending' => 'bg-label-warning', 'reject' => 'bg-label-danger', 'draft' => 'bg-label-secondary', 'ditutup' => 'bg-label-dark'];

        return $data->map(fn ($l) => self::baris(
            route('laporan-admin.show', $l->id),
            Str::limit((string) ($l->keterangan_kegiatan ?: $l->jenis_kegiatan), 80),
            [$nama[$l->user_id] ?? null, Str::ucfirst((string) $l->jenis_kegiatan), self::tanggal($l->tanggal_kegiatan)],
            Str::ucfirst((string) $l->status), $warna[$l->status] ?? null))->all();
    }

    private static function tagihan(array $kata): array
    {
        $punyaPenagihan = HakAkses::punya('penagihan');
        $luar = LaporanKerja::adaKolomMitraLuar();
        $q = Penagihan::query()->when($luar, fn ($x) => $x->with('mitraLuar'));
        if ($luar && ! $punyaPenagihan) {
            $q->whereNull('mitra_luar_id'); // halaman mitra tidak terdaftar hanya untuk izin penagihan
        }
        self::semuaKata($q, $kata, function ($w, $suka, $k) use ($luar) {
            $w->orWhere('keterangan', 'like', $suka)->orWhere('status', 'like', $suka)->orWhereIn('customer_id', self::idMitra($k));
            // nomor invoice tidak disimpan, disusun dari kolom (lihat Penagihan::nomorInvoice)
            if (preg_match('/^(?:ML)?(\d{1,20})$/i', $k, $m)) {
                $w->orWhere('id', $m[1]);
                if (strlen($m[1]) >= 4) {
                    $pemilik = $luar ? 'COALESCE(customer_id, mitra_luar_id)' : 'customer_id';
                    $w->orWhereRaw("CONCAT({$pemilik}, user_id, DATE_FORMAT(tanggal_tagihan, '%y%m'), id) LIKE ?", ['%' . $m[1] . '%']);
                }
            }
            if ($luar) {
                $w->orWhereIn('mitra_luar_id', MitraLuar::where('nama', 'like', $suka)->orWhere('telepon', 'like', $suka)->select('id'));
            }
        });

        return $q->latest('id')->limit(self::PER_KELOMPOK)->get()->map(function ($p) {
            $luar = ! $p->customer_id && $p->mitra_luar_id;

            [$status, $warna] = $p->statusTampil();

            return self::baris($luar ? route('mitra-luar.show', $p->id) : route('penagihan-show.index', $p->id),
                'Invoice ' . $p->nomorInvoice(), [$luar ? $p->mitraLuar?->nama : self::namaMitra($p->customer_id), self::tanggal($p->tanggal_tagihan)],
                $status, 'bg-label-' . $warna);
        })->all();
    }

    private static function pembayaran(array $kata): array
    {
        $q = Pembayaran::query();
        self::semuaKata($q, $kata, fn ($w, $suka, $k) => $w->orWhere('nama_pengirim', 'like', $suka)->orWhere('nomor_referensi', 'like', $suka)
            ->orWhere('catatan', 'like', $suka)->orWhereIn('customer_id', self::idMitra($k))
            ->when(ctype_digit($k) && strlen($k) >= 4, fn ($x) => $x->orWhere('jumlah_dibayar', $k)->orWhereRaw('jumlah_dibayar + kelebihan = ?', [$k])));
        $warna = ['pending' => 'bg-label-warning', 'cancel' => 'bg-label-dark'];
        $tagihanLuar = LaporanKerja::adaKolomMitraLuar() ? Penagihan::withTrashed()->whereNull('customer_id')->whereNotNull('mitra_luar_id') : null;
        if ($tagihanLuar && ! HakAkses::punya('penagihan')) {
            $q->whereNotIn('penagihan_id', (clone $tagihanLuar)->select('id'));
        }
        $data = $q->whereNotNull('penagihan_id')->latest('id')->limit(self::PER_KELOMPOK)->get();
        $luar = $tagihanLuar ? $tagihanLuar->whereIn('id', $data->pluck('penagihan_id'))->pluck('id', 'id') : [];

        return $data->map(fn ($p) => self::baris(
            // pembayaran tidak punya halaman sendiri: buka rincian tagihannya
            isset($luar[$p->penagihan_id]) ? route('mitra-luar.show', $p->penagihan_id) : route('penagihan-show.index', $p->penagihan_id),
            formatRupiah($p->jumlah_dibayar + $p->kelebihan) . ' · ' . ($p->nama_pengirim ?: self::namaMitra($p->customer_id) ?: 'Pembayaran #' . $p->id),
            [self::namaMitra($p->customer_id), $p->nomor_referensi, self::tanggal($p->tanggal_bayar)],
            Str::ucfirst((string) $p->status), $warna[$p->status] ?? 'bg-label-success'))->all();
    }

    private static function staff(array $kata): array
    {
        $q = User::query()->whereNotIn('role', ['mitra']);
        self::semuaKata($q, $kata, fn ($w, $suka) => $w->orWhere('name', 'like', $suka));

        return $q->orderBy('name')->limit(self::PER_KELOMPOK)->get(['id', 'name', 'role'])->map(fn ($u) => self::baris(
            route('laporan-admin.index', ['teknisi' => $u->id]), $u->name, ['Lihat laporan kerjanya', Str::ucfirst((string) $u->role)]))->all();
    }

    // ================================================================ bantuan

    /** Setiap kata wajib cocok di salah satu kolom. $kolom($query, polaLike, kata) */
    private static function semuaKata(Builder $q, array $kata, \Closure $kolom): void
    {
        foreach ($kata as $k) {
            $q->where(function ($w) use ($k, $kolom) {
                $kolom($w, '%' . addcslashes($k, '%_\\') . '%', $k);
            });
        }
    }

    /** LIKE pada isi JSON tanpa membedakan huruf besar/kecil (kolom JSON memakai kolasi biner). */
    public static function json(Builder $q, string $kolom, array $kunci, string $suka): Builder
    {
        // dibungkus where(): "or" yang telanjang di dalam whereHas akan membatalkan syarat relasinya
        return $q->where(function ($w) use ($kolom, $kunci, $suka) {
            foreach ($kunci as $k) {
                $w->orWhereRaw("LOWER(JSON_UNQUOTE(JSON_EXTRACT({$kolom}, '$.{$k}'))) LIKE ?", [mb_strtolower($suka)]);
            }
        });
    }

    private static function idUser(string $suka)
    {
        return User::where('name', 'like', $suka)->select('id');
    }

    /** Id mitra (pelanggan Gudang) yang namanya memuat kata ini, dari salinan nama lokal. Tidak memanggil Gudang. */
    private static function idMitra(string $kata): array
    {
        return array_keys(array_filter(self::$mitra, fn ($c) => mb_stripos((string) ($c['nama'] ?? ''), $kata) !== false));
    }

    private static function namaMitra($id): ?string
    {
        return self::$mitra[(int) $id]['nama'] ?? null;
    }

    private static function tanggal($t): ?string
    {
        return $t ? Carbon::parse($t)->locale('id')->translatedFormat('j M Y') : null;
    }

    private static function baris(string $url, string $judul, array $ket, ?string $status = null, ?string $warna = null): array
    {
        return ['url' => $url, 'judul' => $judul, 'ket' => implode(' · ', array_filter($ket)), 'status' => $status, 'warna' => $warna ?? 'bg-label-secondary'];
    }
}

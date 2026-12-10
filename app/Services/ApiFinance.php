<?php

namespace App\Services;

use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\PencairanReimburse;
use App\Models\Reimburse;
use App\Models\RekeningBank;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Bentuk data API finance v1 (baca saja). Uang = rupiah bulat (int), waktu = ISO-8601 Asia/Jakarta.
 * Daftar memakai urutan updated_at, id dan kursor; filter: dari / sampai (tanggal transaksi) dan diubah_sejak.
 * Data tidak pernah diubah dari sini.
 */
class ApiFinance
{
    public const PER_HALAMAN_DEFAULT = 100;
    public const PER_HALAMAN_MAKS = 500;

    private const KUNCI_PELANGGAN = 'finance_api_pelanggan';

    /** Folder berkas yang boleh dibuka lewat URL bertanda tangan. */
    public const FOLDER_BERKAS = ['bukti_bayar', 'bukti_pencairan', 'nota_reimburse'];

    // ------------------------------------------------------------------ umum

    /** @return array{data: array, kursor_berikut: ?string} */
    public static function halaman(Builder $query, Request $request, string $kolomTanggal, callable $bentuk): array
    {
        $p = self::parameter($request);
        $tabel = $query->getModel()->getTable();
        if ($p['dari']) {
            $query->whereDate("$tabel.$kolomTanggal", '>=', $p['dari']);
        }
        if ($p['sampai']) {
            $query->whereDate("$tabel.$kolomTanggal", '<=', $p['sampai']);
        }
        if ($p['diubah_sejak']) {
            $query->where("$tabel.updated_at", '>=', $p['diubah_sejak']);
        }
        if ($p['kursor']) {
            [$u, $i] = $p['kursor'];
            $query->where(fn ($q) => $q->where("$tabel.updated_at", '>', $u)
                ->orWhere(fn ($q2) => $q2->where("$tabel.updated_at", $u)->where("$tabel.id", '>', $i)));
        }
        $baris = $query->orderBy("$tabel.updated_at")->orderBy("$tabel.id")->limit($p['per_halaman'] + 1)->get();
        $lebih = $baris->count() > $p['per_halaman'];
        $baris = $baris->take($p['per_halaman']);
        $akhir = $baris->last();

        return [
            'data' => $baris->map($bentuk)->values()->all(),
            'kursor_berikut' => $lebih && $akhir ? self::kursor($akhir->updated_at, $akhir->id) : null,
        ];
    }

    public static function parameter(Request $request): array
    {
        $v = validator($request->query(), [
            'dari' => 'nullable|date_format:Y-m-d',
            'sampai' => 'nullable|date_format:Y-m-d|after_or_equal:dari',
            'diubah_sejak' => 'nullable|date',
            'per_halaman' => 'nullable|integer|min:1|max:' . self::PER_HALAMAN_MAKS,
            'kursor' => 'nullable|string|max:200',
        ]);
        $data = $v->validate();
        $kursor = null;
        if (! empty($data['kursor'])) {
            $isi = json_decode((string) base64_decode(strtr($data['kursor'], '-_', '+/'), true), true);
            if (! is_array($isi) || empty($isi['u']) || ! isset($isi['i'])) {
                throw ValidationException::withMessages(['kursor' => 'Kursor tidak valid.']);
            }
            $kursor = [$isi['u'], (int) $isi['i']];
        }

        return [
            'dari' => $data['dari'] ?? null,
            'sampai' => $data['sampai'] ?? null,
            'diubah_sejak' => ! empty($data['diubah_sejak']) ? Carbon::parse($data['diubah_sejak'])->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s') : null,
            'per_halaman' => (int) ($data['per_halaman'] ?? self::PER_HALAMAN_DEFAULT),
            'kursor' => $kursor,
        ];
    }

    public static function kursor($updatedAt, $id): string
    {
        $u = $updatedAt instanceof Carbon ? $updatedAt->format('Y-m-d H:i:s') : (string) $updatedAt;

        return rtrim(strtr(base64_encode(json_encode(['u' => $u, 'i' => (int) $id])), '+/', '-_'), '=');
    }

    public static function waktu($nilai): ?string
    {
        if ($nilai === null || $nilai === '') {
            return null;
        }

        return Carbon::parse($nilai)->setTimezone('Asia/Jakarta')->toIso8601String();
    }

    public static function tanggal($nilai): ?string
    {
        return $nilai ? Carbon::parse($nilai)->toDateString() : null;
    }

    public static function rupiah($nilai): ?int
    {
        return $nilai === null ? null : (int) round((float) $nilai);
    }

    /** URL bertanda tangan (berlaku beberapa menit) untuk bukti / nota; null bila tidak ada berkas. */
    public static function urlBerkas(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return URL::temporarySignedRoute('finance.berkas', now()->addMinutes(config('finance.url_berkas_menit', 10)), ['path' => $path]);
    }

    /** Nama user (admin / teknisi) dari salinan lokal user Gudang. */
    public static function namaUser($id): ?string
    {
        if (! $id) {
            return null;
        }
        static $cache = [];

        return $cache[$id] ??= DB::table('users')->where('id', $id)->value('name');
    }

    // ------------------------------------------------------------------ pelanggan

    /** Dipanggil ApiResponse::get('/api/get-customer'): simpan salinan id → nama pelanggan (7 hari). */
    public static function simpanPelanggan($response): void
    {
        try {
            if (! $response || ! $response->successful()) {
                return;
            }
            $daftar = collect($response->json())->filter(fn ($c) => is_array($c) && isset($c['id']))
                ->mapWithKeys(fn ($c) => [(int) $c['id'] => ['nama' => $c['nama'] ?? ($c['name'] ?? null), 'mitra_id' => $c['mitra_id'] ?? null]])->all();
            if ($daftar) {
                Cache::put(self::KUNCI_PELANGGAN, $daftar, now()->addDays(7));
            }
        } catch (\Throwable $e) {
            // salinan nama hanya pelengkap
        }
    }

    public static function pelanggan(Penagihan $p): array
    {
        if (! $p->customer_id && $p->mitra_luar_id) {
            return ['jenis' => 'mitra_tidak_terdaftar', 'id' => (int) $p->mitra_luar_id, 'nama' => $p->mitraLuar->nama ?? null];
        }
        $c = Cache::get(self::KUNCI_PELANGGAN, [])[(int) $p->customer_id] ?? null;

        return ['jenis' => 'mitra', 'id' => (int) $p->customer_id, 'mitra_id' => isset($c['mitra_id']) ? (int) $c['mitra_id'] : null, 'nama' => $c['nama'] ?? null];
    }

    // ------------------------------------------------------------------ rekening perusahaan

    public static function rekening(?RekeningBank $r, bool $lengkap = true): ?array
    {
        if (! $r) {
            return null;
        }

        return ['id' => $r->id, 'bank' => $r->nama_bank, 'kode_bank' => $r->kode_bank, 'nomor' => $r->nomor_rekening, 'atas_nama' => $r->atas_nama]
            + ($lengkap ? ['cabang' => $r->cabang, 'aktif' => (bool) $r->aktif, 'diubah_at' => self::waktu($r->updated_at)] : []);
    }

    // ------------------------------------------------------------------ invoice

    public static function queryInvoice(): Builder
    {
        return Penagihan::query()->with(['laporan_kerja.tagihan', 'penjualan', 'pembayaran', 'mitraLuar']);
    }

    public static function invoice(Penagihan $p, bool $rinci = false): array
    {
        $dibekukan = $p->total_tagihan !== null;
        $tagihan = $dibekukan ? (float) $p->total_tagihan : $p->totalNominal();
        $sebelum = $p->total_sebelum_diskon;
        $diskon = $p->total_diskon;
        if (! $dibekukan) { // invoice lama belum dibekukan: hitung saat ditarik
            $baris = $p->laporan_kerja->flatMap->tagihan;
            if ($baris->every(fn ($t) => $t->total_sebelum_diskon !== null)) {
                $sebelum = (float) $baris->sum('total_sebelum_diskon') + (float) $p->penjualan->sum('total_biaya');
                $diskon = (float) $baris->sum('potongan_diskon');
            }
        }
        $terbayar = $p->totalDikonfirmasi();

        $data = [
            'id' => $p->id,
            'nomor' => $p->nomorInvoice(),
            'tanggal' => self::tanggal($p->tanggal_tagihan),
            'jatuh_tempo' => self::tanggal($p->tanggal_jatuh_tempo),
            'status' => ['lunas' => 'lunas', 'angsur' => 'diangsur'][$p->status] ?? 'belum_dibayar',
            'status_asli' => $p->status,
            'keterangan' => $p->keterangan,
            'pelanggan' => self::pelanggan($p),
            'total_sebelum_diskon' => self::rupiah($sebelum),
            'total_diskon' => self::rupiah($diskon),
            'total_tagihan' => self::rupiah($tagihan),
            'total_dibekukan' => $dibekukan,
            'terbayar' => self::rupiah($terbayar),
            'menunggu_konfirmasi' => self::rupiah($p->totalMenunggu()),
            'sisa' => self::rupiah(max(0, $tagihan - $terbayar)),
            'lunas_at' => self::waktu($p->tanggal_lunas),
            'dibuat_at' => self::waktu($p->created_at),
            'diubah_at' => self::waktu($p->updated_at),
        ];
        if ($rinci) {
            $data['rincian'] = $p->laporan_kerja->flatMap(fn ($l) => $l->tagihan->map(fn ($t) => [
                'jenis' => 'laporan_kerja', 'laporan_id' => $l->id, 'tagihan_id' => $t->id, 'nama' => $t->nama_biaya,
                'sebelum_diskon' => self::rupiah($t->total_sebelum_diskon), 'potongan_diskon' => self::rupiah($t->potongan_diskon),
                'jumlah' => self::rupiah($t->total_biaya),
            ]))->merge($p->penjualan->map(fn ($j) => [
                'jenis' => 'penjualan_barang', 'penjualan_id' => $j->penjualan_id, 'tanggal' => self::tanggal($j->tanggal_penjualan),
                'nama' => 'Pembelian barang', 'sebelum_diskon' => self::rupiah($j->total_biaya), 'potongan_diskon' => 0,
                'jumlah' => self::rupiah($j->total_biaya),
            ]))->values()->all();
            $data['pembayaran'] = $p->pembayaran->sortBy('id')->map(fn ($b) => [
                'id' => $b->id, 'status' => self::statusUangMasuk($b), 'jumlah' => self::rupiah($b->jumlah_dibayar), 'tanggal_bayar' => self::tanggal($b->tanggal_bayar),
            ])->values()->all();
        }

        return $data;
    }

    // ------------------------------------------------------------------ uang masuk

    public static function queryUangMasuk(): Builder
    {
        return Pembayaran::withTrashed()->with(['rekening', 'penagihan' => fn ($q) => $q->with(['penjualan', 'pembayaran', 'mitraLuar'])]);
    }

    public static function statusUangMasuk(Pembayaran $b): string
    {
        if ($b->trashed() || $b->status === 'cancel') {
            return 'dibatalkan';
        }

        return $b->status === 'pending' ? 'menunggu' : 'dikonfirmasi';
    }

    public static function uangMasuk(Pembayaran $b, bool $rinci = false): array
    {
        $p = $b->penagihan;

        return [
            'id' => $b->id,
            'status' => self::statusUangMasuk($b),
            'status_asli' => $b->status,
            'metode' => $b->metode,
            'invoice' => $p ? array_intersect_key(self::invoice($p), array_flip(['id', 'nomor', 'total_sebelum_diskon', 'total_diskon', 'total_tagihan', 'sisa'])) : ['id' => (int) $b->penagihan_id],
            'pelanggan' => $p ? self::pelanggan($p) : null,
            'rekening_tujuan' => self::rekening($b->rekening, false),
            'pengirim' => ['nama' => $b->nama_pengirim, 'bank' => $b->bank_pengirim, 'rekening' => $b->rekening_pengirim],
            'nomor_referensi' => $b->nomor_referensi,
            'tanggal_bayar' => self::tanggal($b->tanggal_bayar),
            'waktu_transfer' => self::waktu($b->waktu_transfer),
            'jumlah' => self::rupiah($b->jumlah_dibayar),
            'catatan' => $b->catatan,
            'dikonfirmasi' => $b->dikonfirmasi_at || ($b->tanggal_konfirmasi && self::statusUangMasuk($b) === 'dikonfirmasi')
                ? ['oleh_id' => $b->dikonfirmasi_oleh ? (int) $b->dikonfirmasi_oleh : null, 'oleh' => self::namaUser($b->dikonfirmasi_oleh),
                    'pada' => self::waktu($b->dikonfirmasi_at ?? $b->tanggal_konfirmasi)]
                : null,
            'dibatalkan' => self::statusUangMasuk($b) === 'dibatalkan'
                ? ['oleh_id' => $b->dibatalkan_oleh ? (int) $b->dibatalkan_oleh : null, 'oleh' => self::namaUser($b->dibatalkan_oleh),
                    'pada' => self::waktu($b->dibatalkan_at ?? $b->deleted_at), 'alasan' => $b->alasan_batal]
                : null,
            'ada_bukti' => (bool) $b->bukti_bayar,
            'diubah_at' => self::waktu($b->updated_at),
        ] + ($rinci ? ['url_bukti' => self::urlBerkas($b->bukti_bayar)] : []);
    }

    // ------------------------------------------------------------------ uang keluar

    public static function queryUangKeluar(): Builder
    {
        return PencairanReimburse::query()->with('rekeningSumber');
    }

    public static function uangKeluar(PencairanReimburse $c, bool $rinci = false): array
    {
        $rincian = collect($c->rincian ?? []);
        if ($rinci) {
            $nota = Reimburse::whereIn('id', $rincian->pluck('reimburse_id'))->pluck('foto_nota', 'id');
            $rincian = $rincian->map(fn ($r) => $r + ['url_nota' => self::urlBerkas($nota[$r['reimburse_id']] ?? null)]);
        }

        return [
            'id' => $c->id,
            'jenis' => 'pencairan_reimburse',
            'periode' => $c->periode,
            'status' => $c->status,
            'penerima' => [
                'id' => (int) $c->user_id, 'nama' => self::namaUser($c->user_id),
                'bank' => $c->bank_tujuan, 'rekening' => $c->rekening_tujuan, 'atas_nama' => $c->atas_nama_tujuan,
            ],
            'rekening_sumber' => self::rekening($c->rekeningSumber, false),
            'metode' => $c->metode,
            'nomor_referensi' => $c->nomor_referensi,
            'waktu_transfer' => self::waktu($c->waktu_transfer),
            'total' => self::rupiah($c->total),
            'jumlah_reimburse' => (int) $c->jumlah_reimburse,
            'rincian' => $rincian->map(fn ($r) => array_merge($r, [
                'nominal_diajukan' => self::rupiah($r['nominal_diajukan'] ?? null),
                'nominal_disetujui' => self::rupiah($r['nominal_disetujui'] ?? null),
            ]))->values()->all(),
            'catatan' => $c->catatan,
            'dicairkan' => ['oleh_id' => $c->dicairkan_oleh ? (int) $c->dicairkan_oleh : null, 'oleh' => self::namaUser($c->dicairkan_oleh), 'pada' => self::waktu($c->dicairkan_at)],
            'dibatalkan' => $c->status === 'dibatalkan'
                ? ['oleh_id' => $c->dibatalkan_oleh ? (int) $c->dibatalkan_oleh : null, 'oleh' => self::namaUser($c->dibatalkan_oleh), 'pada' => self::waktu($c->dibatalkan_at), 'alasan' => $c->alasan_batal]
                : null,
            'ada_bukti' => (bool) $c->bukti_transfer,
            'diubah_at' => self::waktu($c->updated_at),
        ] + ($rinci ? ['url_bukti' => self::urlBerkas($c->bukti_transfer)] : []);
    }

    // ------------------------------------------------------------------ ringkasan

    public static function ringkasan(?string $dari, ?string $sampai): array
    {
        $rentang = function ($q, string $kolom) use ($dari, $sampai) {
            return $q->when($dari, fn ($q) => $q->whereDate($kolom, '>=', $dari))->when($sampai, fn ($q) => $q->whereDate($kolom, '<=', $sampai));
        };

        /** @var Collection $invoice */
        $invoice = $rentang(self::queryInvoice(), 'tanggal_tagihan')->get()->map(fn ($p) => self::invoice($p));
        $masuk = $rentang(Pembayaran::query()->whereNotIn('status', Pembayaran::STATUS_BELUM_SAH), 'tanggal_bayar')->get();
        $keluar = $rentang(PencairanReimburse::where('status', 'dicairkan'), 'dicairkan_at')->get();
        $rek = RekeningBank::pluck('nama_bank', 'id');

        return [
            'dari' => $dari,
            'sampai' => $sampai,
            'invoice' => [
                'jumlah' => $invoice->count(),
                'total_sebelum_diskon' => (int) $invoice->sum('total_sebelum_diskon'),
                'total_diskon' => (int) $invoice->sum('total_diskon'),
                'total_tagihan' => (int) $invoice->sum('total_tagihan'),
                'tanpa_rincian_diskon' => $invoice->whereNull('total_sebelum_diskon')->count(),
            ],
            'uang_masuk' => [
                'jumlah' => $masuk->count(),
                'total' => self::rupiah($masuk->sum('jumlah_dibayar')),
                'per_rekening' => $masuk->groupBy(fn ($b) => $b->bank_id ?: 0)->map(fn ($g, $id) => [
                    'rekening_id' => $id ?: null, 'bank' => $id ? ($rek[$id] ?? null) : null,
                    'metode' => $id ? 'transfer' : 'tunai / tidak dicatat', 'jumlah' => $g->count(), 'total' => self::rupiah($g->sum('jumlah_dibayar')),
                ])->values()->all(),
            ],
            'uang_keluar' => [
                'jumlah' => $keluar->count(),
                'total' => self::rupiah($keluar->where('metode', '!=', 'sudah_dibayar')->sum('total')),
                'sudah_dibayar_sebelumnya' => self::rupiah($keluar->where('metode', 'sudah_dibayar')->sum('total')),
                'per_rekening' => $keluar->where('metode', '!=', 'sudah_dibayar')->groupBy(fn ($c) => $c->rekening_sumber_id ?: 0)->map(fn ($g, $id) => [
                    'rekening_id' => $id ?: null, 'bank' => $id ? ($rek[$id] ?? null) : null, 'jumlah' => $g->count(), 'total' => self::rupiah($g->sum('total')),
                ])->values()->all(),
            ],
        ];
    }
}

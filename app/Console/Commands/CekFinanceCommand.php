<?php

namespace App\Console\Commands;

use App\Models\Penagihan;
use App\Models\SaldoMitra;
use App\Services\ApiFinance;
use App\Services\PembayaranTagihan;
use App\Services\SaldoMitraLayanan;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Periksa data API finance sebelum / saat dipakai web finance (nama & cara pakai sama dengan billing). Hanya membaca. */
class CekFinanceCommand extends Command
{
    protected $signature = 'finance:cek {--dari= : Tanggal mulai (YYYY-MM-DD), bawaan awal bulan ini} {--sampai= : Tanggal akhir, bawaan hari ini}';

    protected $description = 'Periksa invoice, uang masuk & uang keluar yang akan ditarik web finance (hanya baca)';

    private int $galat = 0;

    private int $peringatan = 0;

    public function handle(): int
    {
        $rentang = ['dari' => $this->option('dari') ?: now()->startOfMonth()->toDateString(), 'sampai' => $this->option('sampai') ?: now()->toDateString()];
        if (validator($rentang, ['dari' => 'date_format:Y-m-d', 'sampai' => 'date_format:Y-m-d|after_or_equal:dari'])->fails()) {
            $this->error('Tanggal harus berformat YYYY-MM-DD dan --sampai tidak boleh sebelum --dari.');

            return self::INVALID;
        }

        $invoice = $this->semua('invoice', $rentang);
        $masuk = $this->semua('uang-masuk', $rentang);
        $keluar = $this->semua('uang-keluar', $rentang);
        $berlaku = $invoice->where('status', '!=', 'dibatalkan');
        $sah = $masuk->where('status', 'dikonfirmasi');
        $cair = $keluar->where('status', 'dicairkan')->where('metode', '!=', 'sudah_dibayar');

        $this->line("Periode {$rentang['dari']} s.d. {$rentang['sampai']}");
        $this->line('Invoice    : ' . formatRupiah($berlaku->sum('total_tagihan')) . ' (' . $berlaku->count() . '), dibatalkan ' . $invoice->where('status', 'dibatalkan')->count());
        $this->line('Uang masuk : ' . formatRupiah($sah->sum('jumlah')) . ' (' . $sah->count() . ' baris), menunggu ' . $masuk->where('status', 'menunggu')->count()
            . ', dibatalkan ' . $masuk->where('status', 'dibatalkan')->count());
        $this->line('Uang keluar: ' . formatRupiah($cair->sum('total')) . ' (' . $cair->count() . ' baris), dibatalkan ' . $keluar->where('status', 'dibatalkan')->count());

        $ringkasan = ApiFinance::ringkasan($rentang['dari'], $rentang['sampai']);
        foreach ([
            'invoice' => [$berlaku->sum('total_tagihan'), $ringkasan['invoice']['total_tagihan']],
            'uang masuk' => [$sah->sum('jumlah'), $ringkasan['uang_masuk']['total']],
            'uang keluar' => [$cair->sum('total'), $ringkasan['uang_keluar']['total']],
        ] as $nama => [$baris, $total]) {
            if ((int) $baris !== (int) $total) {
                $this->galat("Total {$nama} di ringkasan berbeda dengan jumlah baris: " . formatRupiah($total) . ' dan ' . formatRupiah($baris) . '.');
            }
        }

        $this->periksaInvoice($berlaku);
        $this->periksaPenjualan();
        $this->periksaSaldo();

        foreach (['uang masuk' => $masuk, 'uang keluar' => $keluar] as $nama => $baris) {
            foreach ($baris->flatMap(fn ($b) => array_map(fn ($k) => ['kode' => $k, 'id' => $b['id']], $b['perlu_dicek']))->groupBy('kode') as $kode => $daftar) {
                $this->ingatkan("{$kode}: {$daftar->count()} baris {$nama} (id " . $this->ringkas($daftar->pluck('id')) . ')');
            }
        }
        // bisa saja memang dua pembayaran: cukup diingatkan
        foreach ($sah->groupBy(fn ($b) => implode('|', [$b['invoice']['id'], $b['tanggal_bayar'], $b['metode'], $b['jumlah']]))->filter(fn ($g) => $g->count() > 1) as $g) {
            $this->ingatkan('Mirip ganda, cek manual: uang masuk id ' . $this->ringkas($g->pluck('id')) . ', ' . formatRupiah($g->first()['jumlah']));
        }

        if ($this->galat > 0) {
            return self::FAILURE;
        }
        $this->info($this->peringatan ? 'Tidak ada galat; periksa peringatan di atas.' : 'Tidak ada masalah.');

        return self::SUCCESS;
    }

    private function periksaInvoice(Collection $invoice): void
    {
        foreach ($invoice->pluck('id')->chunk(200) as $ids) {
            foreach (Penagihan::with('laporan_kerja.tagihan', 'penjualan', 'pembayaran')->whereIn('id', $ids)->orderBy('id')->get() as $p) {
                $harus = PembayaranTagihan::statusSeharusnya($p);
                $kini = in_array($p->status, ['lunas', 'angsur'], true) ? $p->status : 'baru';
                if ($harus !== $kini) {
                    $this->galat("Status invoice tidak sesuai pembayarannya: {$p->nomorInvoice()} tercatat {$p->status}, seharusnya {$harus}.");
                }
            }
        }
        foreach ($invoice->where('lebih_bayar', '>', 0) as $i) {
            $this->ingatkan("Lebih bayar: invoice {$i['nomor']} sebesar " . formatRupiah($i['lebih_bayar']));
        }
    }

    /** Satu penjualan gudang hanya boleh berada di satu invoice (seluruh data, bukan hanya periode ini). */
    private function periksaPenjualan(): void
    {
        $ganda = DB::table('penjualan')->select('penjualan_id')->groupBy('penjualan_id')->havingRaw('COUNT(*) > 1')->pluck('penjualan_id');
        if ($ganda->isNotEmpty()) {
            $this->galat('Penjualan gudang tercatat di lebih dari satu baris tagihan: id ' . $this->ringkas($ganda) . '.');
        }
        if (DB::select("SHOW INDEX FROM penjualan WHERE Key_name = 'penjualan_penjualan_id_unique'") === []) {
            $this->ingatkan('Index unik penjualan.penjualan_id belum terpasang karena ada data ganda saat migrate. Bereskan datanya, lalu pasang index.');
        }
    }

    /** Saldo mitra yang tersimpan harus sama dengan hasil hitung riwayatnya. */
    private function periksaSaldo(): void
    {
        foreach (SaldoMitraLayanan::tersedia() ? SaldoMitra::orderBy('id')->get() : [] as $s) {
            if ($s->saldo !== ($hitung = SaldoMitraLayanan::hitung($s))) {
                $this->galat("Saldo {$s->label()} tidak sesuai riwayatnya: tercatat " . formatRupiah($s->saldo) . ', seharusnya ' . formatRupiah($hitung) . '.');
            }
        }
    }

    /** Semua halaman, lewat jalur yang sama dengan API. */
    private function semua(string $jenis, array $rentang): Collection
    {
        $hasil = collect();
        $kursor = null;
        do {
            $halaman = ApiFinance::daftar($jenis, Request::create('/', 'GET', array_filter($rentang + ['per_halaman' => ApiFinance::PER_HALAMAN_MAKS, 'kursor' => $kursor])));
            $hasil = $hasil->concat($halaman['data']);
            $kursor = $halaman['kursor_berikut'];
        } while ($kursor !== null);

        return $hasil;
    }

    private function ringkas(Collection $id): string
    {
        return $id->take(10)->implode(', ') . ($id->count() > 10 ? ', ...' : '');
    }

    private function galat(string $pesan): void
    {
        $this->error($pesan);
        $this->galat++;
    }

    private function ingatkan(string $pesan): void
    {
        $this->warn($pesan);
        $this->peringatan++;
    }
}

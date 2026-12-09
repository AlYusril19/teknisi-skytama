<?php

namespace App\Console\Commands;

use App\Models\Penagihan;
use App\Models\Tagihan;
use App\Services\DiskonTagihan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Isi sekali kolom "sebelum diskon" untuk tagihan lama dan bekukan total invoice lama (integrasi finance tahap 1).
 * Hanya mengisi kolom yang masih kosong; total_biaya (nilai yang ditagihkan) tidak pernah diubah. Aman diulang.
 * WAJIB cadangkan database sebelum dijalankan tanpa --coba.
 */
class IsiDiskonTagihanCommand extends Command
{
    protected $signature = 'finance:isi-diskon-tagihan {--coba : hanya hitung & tampilkan ringkasan, tidak menyimpan}';

    protected $description = 'Isi nilai tagihan sebelum diskon untuk data lama & bekukan total invoice lama';

    public function handle(): int
    {
        DiskonTagihan::reset();
        if (! DiskonTagihan::adaKolom() || ! DiskonTagihan::adaKolomPenagihan()) {
            $this->error('Kolom belum ada. Jalankan `php artisan migrate` dulu.');

            return self::FAILURE;
        }
        $coba = (bool) $this->option('coba');

        $n = ['tanpa_diskon' => 0, 'berdiskon' => 0, 'tidak_pasti' => 0];
        $tidakPasti = [];
        $diskonLaporan = DB::table('laporan_kerja')->whereNotNull('diskon')->where('diskon', '>', 0)->pluck('diskon', 'id');

        Tagihan::whereNull('total_sebelum_diskon')->whereNull('potongan_diskon')->orderBy('id')
            ->chunkById(500, function ($baris) use (&$n, &$tidakPasti, $diskonLaporan, $coba) {
                foreach ($baris as $t) {
                    $sebelum = DiskonTagihan::hitungBalik($t, isset($diskonLaporan[$t->laporan_id]) ? (float) $diskonLaporan[$t->laporan_id] : null);
                    if ($sebelum === null) {
                        $n['tidak_pasti']++;
                        $tidakPasti[] = [$t->id, $t->laporan_id, $t->nama_biaya, number_format((float) $t->total_biaya, 0, ',', '.')];
                        continue;
                    }
                    $kolom = DiskonTagihan::kolom((float) $t->total_biaya, $sebelum);
                    $kolom['potongan_diskon'] > 0 ? $n['berdiskon']++ : $n['tanpa_diskon']++;
                    if (! $coba) {
                        // tanpa event model: hanya mengisi dua kolom baru, updated_at tidak disentuh
                        DB::table('tagihan')->where('id', $t->id)->update($kolom);
                    }
                }
            });

        $invoice = 0;
        if (! $coba) {
            Penagihan::whereNull('total_tagihan')->orderBy('id')->chunkById(200, function ($daftar) use (&$invoice) {
                foreach ($daftar as $p) {
                    DiskonTagihan::bekukan($p); // sebab "dibuat": tidak dicatat sebagai perubahan
                    $invoice++;
                }
            });
        } else {
            $invoice = Penagihan::whereNull('total_tagihan')->count();
        }

        $this->info(($coba ? '[COBA, tidak disimpan] ' : '') . 'Baris tagihan:');
        $this->line('  tanpa diskon        : ' . $n['tanpa_diskon']);
        $this->line('  berdiskon (dihitung): ' . $n['berdiskon']);
        $this->line('  tidak bisa dipastikan (dibiarkan kosong): ' . $n['tidak_pasti']);
        $this->line('Invoice ' . ($coba ? 'yang akan ' : '') . 'dibekukan totalnya: ' . $invoice);
        if ($tidakPasti) {
            $this->warn('Baris yang tidak bisa dipastikan (diskon 100%, diubah manual saat berdiskon, atau transport tanpa rincian):');
            $this->table(['id tagihan', 'laporan', 'nama biaya', 'total ditagih'], array_slice($tidakPasti, 0, 50));
            if (count($tidakPasti) > 50) {
                $this->line('... dan ' . (count($tidakPasti) - 50) . ' baris lain.');
            }
        }

        return self::SUCCESS;
    }
}

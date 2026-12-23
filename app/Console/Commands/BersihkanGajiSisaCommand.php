<?php

namespace App\Console\Commands;

use App\Models\GajiDetailDefault;
use App\Models\LaporanKerja;
use App\Models\Teknisi;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Tampilkan semua baris gaji yang mengunci item gaji, lalu hapus yang pasti sisa:
 * baris tanpa pemilik, dan milik akun nonaktif yang tidak lagi ikut laporan yang belum disetujui.
 * Baris lain (role, akun aktif, akun tak dikenal) hanya ditampilkan: masih bisa menentukan tarif tagihan,
 * jadi dihapus sendiri dari menu Gaji Staff (tombol Kosongkan).
 */
class BersihkanGajiSisaCommand extends Command
{
    protected $signature = 'gaji:bersihkan-sisa {--coba : hanya menampilkan, tidak menghapus apa pun}';

    protected $description = 'Tampilkan & hapus baris gaji sisa yang membuat item gaji tidak bisa dihapus';

    public function handle(): int
    {
        $semua = GajiDetailDefault::with('itemGaji')->orderBy('item_gaji_id')->orderBy('id')->get();
        $rekapLama = DB::table('gaji_detail')->count();
        if ($semua->isEmpty()) {
            $this->info('Tabel gaji_detail_default kosong: tidak ada baris yang mengunci item gaji.');
            $this->rekapLama($rekapLama);

            return self::SUCCESS;
        }

        $users = User::whereIn('id', $semua->pluck('teknisi_id')->filter())->get()->keyBy('id');
        $sisa = collect();
        $tabel = [];
        foreach ($semua as $b) {
            [$pemilik, $hapus, $ket] = $this->nilai($b, $users[$b->teknisi_id] ?? null);
            if ($hapus) {
                $sisa->push($b);
            }
            $tabel[] = [$b->id, $b->itemGaji->nama ?? "#{$b->item_gaji_id}", $pemilik, number_format($b->jumlah, 0, ',', '.'),
                $b->aktif ? 'aktif' : 'nonaktif', $hapus ? 'DIHAPUS' : 'dibiarkan', $ket];
        }
        $this->table(['id', 'item', 'pemilik', 'nominal', 'status', 'tindakan', 'keterangan'], $tabel);
        $this->rekapLama($rekapLama);
        $this->line("Total {$semua->count()} baris, sisa yang bisa dihapus: {$sisa->count()}.");

        if ($sisa->isEmpty()) {
            return self::SUCCESS;
        }
        if ($this->option('coba')) {
            $this->info('[COBA] Tidak ada yang dihapus. Jalankan tanpa --coba untuk menghapus.');

            return self::SUCCESS;
        }
        if (! $this->confirm("Hapus {$sisa->count()} baris itu? Salinannya disimpan dulu.")) {
            $this->line('Dibatalkan, tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        $berkas = 'cadangan-gaji/gaji_detail_default-' . now()->format('Ymd-His') . '.json';
        if (! Storage::disk('local')->put($berkas, $sisa->map->getAttributes()->values()->toJson(JSON_PRETTY_PRINT))) {
            $this->error('Salinan gagal disimpan, tidak ada yang dihapus.');

            return self::FAILURE;
        }
        $n = GajiDetailDefault::whereIn('id', $sisa->pluck('id'))->delete();
        Audit::catat('gaji.bersihkan', 'GajiDetailDefault', null, "Hapus {$n} baris gaji sisa lewat perintah gaji:bersihkan-sisa");
        $this->info("{$n} baris dihapus. Salinan: " . Storage::disk('local')->path($berkas));

        return self::SUCCESS;
    }

    /** @return array{0: string, 1: bool, 2: string} [pemilik, boleh dihapus?, keterangan] */
    private function nilai(GajiDetailDefault $b, ?User $u): array
    {
        if ($b->role) {
            return ["role {$b->role}", false, 'gaji default role; kosongkan dari menu Gaji Staff bila tidak dipakai'];
        }
        if (! $b->teknisi_id) {
            return ['-', true, 'tanpa pemilik'];
        }
        if (! $u) {
            return ["User #{$b->teknisi_id}", false, 'akun tidak ada di salinan lokal; periksa di menu Gaji Staff'];
        }
        if ($u->isAktif()) {
            return [$u->name, false, "akun aktif, role {$u->role}"];
        }
        if ($this->punyaLaporanBerjalan((int) $u->id)) {
            return [$u->name, false, 'akun nonaktif, tetapi masih ada laporan yang belum disetujui'];
        }

        return [$u->name, true, 'akun nonaktif'];
    }

    /** Tarifnya masih akan dibaca saat laporan ini di-Accept. */
    private function punyaLaporanBerjalan(int $userId): bool
    {
        return LaporanKerja::where('status', '!=', 'selesai')
            ->where(fn ($q) => $q->where('user_id', $userId)
                ->orWhereIn('id', Teknisi::where('teknisi_id', $userId)->select('laporan_id')))->exists();
    }

    private function rekapLama(int $jumlah): void
    {
        if ($jumlah) {
            $this->warn("Tabel gaji_detail (rekap lama) berisi {$jumlah} baris yang juga mengunci item gaji. Tidak disentuh perintah ini.");
        }
    }
}

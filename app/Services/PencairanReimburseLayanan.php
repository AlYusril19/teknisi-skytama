<?php

namespace App\Services;

use App\Models\PencairanReimburse;
use App\Models\Reimburse;
use App\Models\RekeningUser;
use App\Models\UserApi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Aturan pencairan reimburse akhir bulan (integrasi finance tahap 4).
 * - Draf tidak disimpan: dihitung langsung dari reimburse "disetujui" yang belum dicairkan (tanpa tanggal batas),
 *   jadi mengubah / membatalkan keputusan reimburse otomatis menyusun ulang draf.
 * - "Tandai dicairkan" mencatat satu baris pencairan per teknisi + salinan rekening, reimburse menjadi "dicairkan" (terkunci).
 * - Koreksi = batalkan pencairan (baris tetap ada), reimburse kembali "disetujui".
 */
class PencairanReimburseLayanan
{
    /** Draf per teknisi: [user_id => ['reimburse' => Collection, 'total' => float, 'rekening' => ?RekeningUser]]. */
    public static function draf(): Collection
    {
        $reimburse = Reimburse::with('kendaraan')->where('status', 'disetujui')->whereNull('pencairan_id')
            ->orderBy('tanggal_beli')->orderBy('id')->get();
        $rekening = RekeningUser::whereIn('user_id', $reimburse->pluck('user_id')->unique()->map(fn ($id) => (int) $id))->get()->keyBy('user_id');

        return $reimburse->groupBy(fn ($r) => (int) $r->user_id)->map(fn ($daftar, $uid) => [
            'user_id' => (int) $uid,
            'reimburse' => $daftar,
            'total' => self::total($daftar),
            'rekening' => $rekening->get($uid),
        ])->sortKeys();
    }

    public static function total(iterable $reimburse): float
    {
        return (float) collect($reimburse)->sum(fn ($r) => (float) ($r->nominal_disetujui ?? $r->nominal));
    }

    /**
     * Cairkan draf satu teknisi. $idDraf = id reimburse yang dilihat admin; bila draf berubah sejak halaman dibuka, ditolak.
     * $data: metode (transfer/tunai/sudah_dibayar), rekening_sumber_id, kas_id, tanggal_bayar, nomor_referensi, waktu_transfer, catatan.
     * Kelengkapan sumber uang & tanggal divalidasi di form (PencairanReimburseController).
     */
    public static function cairkan(int $userId, string $periode, array $idDraf, array $data, ?UploadedFile $bukti = null): PencairanReimburse
    {
        $metode = $data['metode'];
        if (! array_key_exists($metode, PencairanReimburse::METODE)) {
            throw new InvalidArgumentException('Metode pencairan tidak dikenal.');
        }
        $rekening = RekeningUser::milik($userId);
        if ($metode === 'transfer' && ! $rekening) {
            throw new InvalidArgumentException('Teknisi belum mengisi rekening. Cairkan tunai atau minta teknisi mengisi rekening dulu.');
        }
        $pathBukti = $bukti ? KendaraanLaporan::kompresGambar($bukti, 'bukti_pencairan', BerkasBukti::DISK) : null;

        $pencairan = DB::transaction(function () use ($userId, $periode, $idDraf, $data, $metode, $rekening, $pathBukti) {
            $daftar = Reimburse::where('user_id', (string) $userId)->where('status', 'disetujui')->whereNull('pencairan_id')
                ->lockForUpdate()->orderBy('id')->get();
            $idSekarang = $daftar->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $idDilihat = collect($idDraf)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
            if ($daftar->isEmpty() || $idSekarang !== $idDilihat) {
                throw new InvalidArgumentException('Draf reimburse teknisi ini berubah sejak halaman dibuka. Muat ulang lalu periksa lagi.');
            }

            $transfer = $metode === 'transfer';
            $pencairan = PencairanReimburse::create([
                'periode' => $periode,
                'user_id' => $userId,
                'jumlah_reimburse' => $daftar->count(),
                'total' => round(self::total($daftar)),
                'rekening_sumber_id' => $transfer ? ($data['rekening_sumber_id'] ?? null) : null,
                'kas_id' => $metode === 'tunai' ? ($data['kas_id'] ?? null) : null,
                'tanggal_bayar' => $data['tanggal_bayar'] ?? ($transfer && ! empty($data['waktu_transfer']) ? $data['waktu_transfer'] : now()),
                'bank_tujuan' => $transfer ? $rekening->nama_bank : null,
                'rekening_tujuan' => $transfer ? $rekening->nomor_rekening : null,
                'atas_nama_tujuan' => $transfer ? $rekening->atas_nama : null,
                'metode' => $metode,
                'nomor_referensi' => $metode === 'sudah_dibayar' ? null : (trim((string) ($data['nomor_referensi'] ?? '')) ?: null),
                'waktu_transfer' => $transfer ? ($data['waktu_transfer'] ?? null) : null,
                'bukti_transfer' => $pathBukti,
                'catatan' => trim((string) ($data['catatan'] ?? '')) ?: null,
                'rincian' => $daftar->map(fn ($r) => [
                    'reimburse_id' => $r->id, 'jenis' => $r->jenis, 'tanggal_beli' => $r->tanggal_beli?->toDateString(),
                    'nominal_diajukan' => (float) $r->nominal, 'nominal_disetujui' => (float) ($r->nominal_disetujui ?? $r->nominal),
                    'laporan_id' => $r->laporan_id,
                ])->values()->all(),
                'status' => 'dicairkan',
                'dicairkan_oleh' => session('user_id'),
                'dicairkan_at' => now(),
            ]);
            Reimburse::whereIn('id', $idSekarang)->update(['status' => 'dicairkan', 'pencairan_id' => $pencairan->id, 'updated_at' => now()]);

            return $pencairan;
        });

        Audit::catat('pencairan_reimburse.cairkan', $pencairan, null, 'Cairkan reimburse ' . $pencairan->namaPeriode() . ' user ' . $userId . ' '
            . formatRupiah($pencairan->total) . ' (' . PencairanReimburse::METODE[$metode] . ($pencairan->tujuanTersamar() ? ' ke ' . $pencairan->tujuanTersamar() : '') . ')',
            null, ['total' => (float) $pencairan->total, 'metode' => $metode, 'reimburse' => collect($pencairan->rincian)->pluck('reimburse_id')->all()]);

        $rp = formatRupiah($pencairan->total);
        $isi = match ($metode) {
            'transfer' => "Reimburse {$pencairan->namaPeriode()} {$rp} sudah ditransfer ke {$pencairan->tujuanTersamar()}.",
            'tunai' => "Reimburse {$pencairan->namaPeriode()} {$rp} sudah dibayarkan tunai.",
            default => "Reimburse {$rp} dicatat sudah dibayar sebelumnya.",
        };
        if ($metode !== 'sudah_dibayar') {
            self::kabari($userId, '💸 Reimburse dicairkan', $isi . ($pencairan->nomor_referensi ? "\nNo. referensi: {$pencairan->nomor_referensi}" : ''));
        }

        return $pencairan;
    }

    /** Batalkan pencairan (koreksi). Baris tetap ada sebagai "dibatalkan"; reimburse di dalamnya kembali "disetujui". */
    public static function batalkan(PencairanReimburse $pencairan, string $alasan): void
    {
        if ($pencairan->status === 'dibatalkan') {
            throw new InvalidArgumentException('Pencairan ini sudah dibatalkan.');
        }
        DB::transaction(function () use ($pencairan, $alasan) {
            Reimburse::where('pencairan_id', $pencairan->id)->where('status', 'dicairkan')
                ->update(['status' => 'disetujui', 'pencairan_id' => null, 'updated_at' => now()]);
            $pencairan->update([
                'status' => 'dibatalkan',
                'dibatalkan_oleh' => session('user_id'),
                'dibatalkan_at' => now(),
                'alasan_batal' => mb_substr(trim($alasan), 0, 255),
            ]);
        });
        Audit::catat('pencairan_reimburse.batal', $pencairan, null, 'Batalkan pencairan reimburse ' . $pencairan->namaPeriode() . ' user ' . $pencairan->user_id
            . ' ' . formatRupiah($pencairan->total) . ': ' . $pencairan->alasan_batal, ['status' => 'dicairkan'], ['status' => 'dibatalkan', 'alasan_batal' => $pencairan->alasan_batal]);
        if ($pencairan->metode !== 'sudah_dibayar') {
            self::kabari((int) $pencairan->user_id, 'Pencairan reimburse dibatalkan', 'Pencairan reimburse ' . $pencairan->namaPeriode() . ' '
                . formatRupiah($pencairan->total) . ' dibatalkan admin. Alasan: ' . $pencairan->alasan_batal . "\nReimburse Anda akan dicairkan ulang.");
        }
    }

    /** Telegram ke teknisi (otomatis tercatat di pusat notifikasi), atau langsung ke pusat notifikasi bila belum punya ID Telegram. */
    private static function kabari(int $userId, string $judul, string $isi): void
    {
        $chatId = trim((string) (UserApi::getUserById($userId)['id_telegram'] ?? ''));
        if ($chatId !== '') {
            sendMessage($judul . "\n" . $isi, $chatId, $userId);

            return;
        }
        PusatNotifikasi::catat([$userId], 'reimburse', $judul, $isi, route('reimburse-saya.index'));
    }
}

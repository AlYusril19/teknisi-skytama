<?php

namespace App\Services;

use App\Models\HariLibur;
use App\Models\ShiftKerja;
use App\Models\Tiket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Billing\BillingClient;
use App\Services\Billing\BillingTidakTersedia;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Prioritas work order (docs/RANCANGAN-FSM.md bagian 11).
 *
 * Urutan antrean:
 *   1. URGEN (terdampak ≥ fsm.ambang_urgen)
 *   2. Gangguan massal (desa / terdampak ≥ fsm.ambang_massal), peringkat blok = Σ rating pelanggan terdampak
 *   3. Diutamakan (saran rating tinggi DITERIMA admin)
 *   4. Prioritas yang dipilih admin
 *   5. Urutan masuk (tiket tertua / WO dibuat), sesuai urutan admin mencatat
 *
 * Saran rating perorangan hanya untuk jenis gangguan (fsm.jenis_saran_rating) dan gugur bila gangguan massal.
 * Semua bacaan Billing aman: Billing mati = rating kosong, WO tetap jalan.
 */
class PrioritasWorkOrder
{
    public const SARAN = [
        'menunggu' => 'Menunggu keputusan admin',
        'diterima' => 'Diterima: diutamakan',
        'ditolak' => 'Ditolak: sesuai urutan masuk',
    ];

    /** Hitung ulang terdampak, rating, blok, urgensi, dan saran. Dipanggil saat WO dibuat / tiket ditautkan. */
    public static function hitung(WorkOrder $wo): void
    {
        try {
            $wo->loadMissing('jenis', 'pelanggan');
            $billing = app(BillingClient::class);
            $rating = null; // null = rating tidak terbaca (Billing mati / belum diatur)

            if ($wo->cakupan === 'desa') {
                $tiketDesa = Tiket::where('work_order_id', $wo->id)->count();
                $terdampak = max((int) $wo->jumlah_pelanggan_desa, $tiketDesa);
                if ($billing->siap() && $wo->desa) {
                    try {
                        $rating = collect($billing->ratingDesa($wo->desa));
                    } catch (BillingTidakTersedia $e) {
                        $rating = null;
                    }
                }
            } else {
                $terdampak = $wo->pelanggan->count();
                $kode = $wo->pelanggan->map(fn ($p) => $p->snapshot['kode'] ?? null)->filter()->values()->all();
                if ($billing->siap() && $kode) {
                    try {
                        $peta = $billing->ratingPelanggan($kode);
                        // simpan rating di snapshot tiap pelanggan (untuk tampilan & bila Billing mati nanti)
                        foreach ($wo->pelanggan as $p) {
                            $k = strtoupper((string) ($p->snapshot['kode'] ?? ''));
                            if ($k !== '' && isset($peta[$k])) {
                                $p->update(['snapshot' => array_merge($p->snapshot ?? [], ['rating' => $peta[$k]])]);
                            }
                        }
                        $rating = collect($peta)->map(fn ($r, $k) => $r + [
                            'kode' => $k,
                            'nama' => (string) ($wo->pelanggan->first(fn ($p) => strtoupper((string) ($p->snapshot['kode'] ?? '')) === $k)?->snapshot['nama'] ?? $k),
                        ])->sortByDesc('score_raw')->sortByDesc('score')->values();
                    } catch (BillingTidakTersedia $e) {
                        $rating = null;
                    }
                }
            }

            $massal = $wo->cakupan === 'desa' || $terdampak >= self::ambangMassal();
            $wo->terdampak = $terdampak;
            $wo->massal = $massal;
            $wo->urgen = $terdampak >= self::ambangUrgen();
            $wo->antre_at = $wo->antre_at ?? self::waktuAntre($wo);

            if ($rating !== null) {
                $wo->rating_maks = $rating->max('score');
                $wo->nilai_blok = (int) $rating->sum('score');
                $wo->rating_ringkas = [
                    'dinilai' => $rating->count(),
                    'tinggi' => $rating->where('score', '>=', self::ratingTinggi())->count(),
                    'rata' => $rating->count() ? round($rating->avg('score'), 1) : null,
                    'teratas' => $rating->take(10)->map(fn ($r) => ['kode' => $r['kode'], 'nama' => $r['nama'], 'score' => $r['score']])->values()->all(),
                    'dihitung_at' => now()->toIso8601String(),
                ];
            }

            // saran rating perorangan
            $jenisGangguan = in_array($wo->jenis->kode ?? '', (array) config('fsm.jenis_saran_rating', ['perbaikan']), true);
            if ($massal) {
                if ($wo->saran_prioritas === 'menunggu') { // gugur: diganti peringkat blok
                    $wo->saran_prioritas = null;
                    $wo->saran_alasan = null;
                }
            } elseif ($jenisGangguan && $wo->saran_prioritas === null && $rating && $rating->isNotEmpty()
                && $rating->first()['score'] >= self::ratingTinggi()) {
                $teratas = $rating->first();
                $wo->saran_prioritas = 'menunggu';
                $wo->saran_alasan = 'Pelanggan ' . $teratas['nama'] . ' (' . $teratas['kode'] . ') rating ' . $teratas['score'] . '/10';
            }
            $wo->save();
        } catch (\Throwable $e) {
            Log::warning('Hitung prioritas WO gagal: ' . $e->getMessage(), ['wo' => $wo->id]);
        }
    }

    /** Admin menerima / menolak saran rating tinggi. */
    public static function putuskan(WorkOrder $wo, bool $terima): void
    {
        if ($wo->saran_prioritas !== 'menunggu') {
            throw new InvalidArgumentException('Tidak ada saran prioritas yang menunggu keputusan.');
        }
        if (! in_array($wo->status, WorkOrder::AKTIF, true)) {
            throw new InvalidArgumentException('Work order sudah tidak berjalan.');
        }
        $wo->update([
            'saran_prioritas' => $terima ? 'diterima' : 'ditolak',
            'diutamakan' => $terima,
            'saran_oleh' => session('user_id'),
            'saran_at' => now(),
        ]);
        AlurWorkOrder::catat($wo, $terima ? 'saran_diterima' : 'saran_ditolak', $wo->status, $wo->status,
            ($terima ? 'Diutamakan: ' : 'Tetap sesuai urutan masuk. ') . $wo->saran_alasan);
        Audit::catat('work_order.saran_' . ($terima ? 'terima' : 'tolak'), $wo, null, $wo->nomor . ': ' . $wo->saran_alasan);
    }

    /** Urutan antrean (dipakai daftar teknisi & admin). */
    public static function urutkan(Builder $q): Builder
    {
        return $q->orderByDesc('urgen')
            ->orderByDesc('massal')
            ->orderByRaw('CASE WHEN massal = 1 THEN COALESCE(nilai_blok, 0) + COALESCE(terdampak, 0) ELSE 0 END DESC')
            ->orderByDesc('diutamakan')
            ->orderByRaw("FIELD(prioritas, 'darurat', 'tinggi', 'normal', 'rendah')")
            ->orderByRaw('COALESCE(antre_at, created_at)')
            ->orderBy('id');
    }

    /** Gangguan massal yang masih berjalan, urutan perbaikan (blok paling bernilai dulu). */
    public static function peringkatBlok()
    {
        return self::urutkan(WorkOrder::where('massal', true)->whereIn('status', WorkOrder::AKTIF))->with('jenis')->get();
    }

    /**
     * KPI (persiapan): apakah waktu ini di luar jam kerja = hari libur, atau tidak ada shift aktif yang memuatnya.
     * null = shift belum diatur sehingga tidak bisa dinilai.
     */
    public static function luarJamKerja(?Carbon $waktu = null): ?bool
    {
        $waktu = $waktu ?? now();
        if (HariLibur::pada($waktu)) {
            return true;
        }
        $shift = ShiftKerja::daftarAktif();
        if ($shift->isEmpty()) {
            return null;
        }

        return ! $shift->contains(fn ($s) => $s->memuat($waktu->format('H:i:s')));
    }

    /** Menit dari WO masuk antrean sampai diambil / digabung. */
    public static function menitRespons(WorkOrder $wo, ?Carbon $waktu = null): ?int
    {
        $awal = $wo->antre_at ?? $wo->created_at;

        return $awal ? max(0, (int) $awal->diffInMinutes($waktu ?? now())) : null;
    }

    /** Notifikasi urgensi gangguan massal ke admin (teknisi sudah lewat pengumuman WO). */
    public static function kabariAdminUrgen(WorkOrder $wo): void
    {
        if (! $wo->urgen) {
            return;
        }
        $pesan = "🚨 URGEN: gangguan massal\n{$wo->nomor} · " . $wo->sasaran() . "\n"
            . "±{$wo->terdampak} pelanggan terdampak"
            . ($wo->rating_ringkas ? ', ' . ($wo->rating_ringkas['tinggi'] ?? 0) . ' rating tinggi' : '') . "\n"
            . route('work-order.show', $wo->id);
        self::kirimKeAdmin($pesan);
    }

    /** Saat tiket terbuka dari satu desa mencapai ambang: kabari admin sekali per desa per hari. */
    public static function cekTiketMassal(?string $desa): void
    {
        if (! $desa) {
            return;
        }
        try {
            $jumlah = Tiket::where('status', 'terbuka')->where('desa', $desa)->count();
            $kunci = 'fsm:tiket-massal:' . md5(mb_strtolower($desa)) . ':' . now()->toDateString();
            if ($jumlah >= self::ambangTiket() && Cache::add($kunci, 1, now()->endOfDay())) {
                self::kirimKeAdmin("⚠️ Kemungkinan gangguan massal\n{$jumlah} tiket terbuka dari desa {$desa}.\n"
                    . 'Pertimbangkan satu work order sasaran desa.' . "\n" . route('tiket.index', ['status' => 'terbuka', 'desa' => $desa]));
            }
        } catch (\Throwable $e) {
            Log::warning('Cek tiket massal gagal: ' . $e->getMessage());
        }
    }

    public static function kirimKeAdmin(string $pesan): void
    {
        // jalur yang sama dengan notifikasi admin lain (daftar admin dari Gudang)
        try {
            sendMessageAdmin($pesan);

            return;
        } catch (\Throwable $e) {
            Log::info('sendMessageAdmin gagal, pakai user lokal: ' . $e->getMessage());
        }
        try {
            $chat = User::whereIn('role', ['admin', 'superadmin'])->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'))->whereNotNull('id_telegram')->where('id_telegram', '!=', '')
                ->pluck('id_telegram')->unique();
            foreach ($chat as $id) {
                sendMessage($pesan, $id);
            }
        } catch (\Throwable $e) {
            Log::warning('Notifikasi admin gagal: ' . $e->getMessage());
        }
    }

    private static function waktuAntre(WorkOrder $wo): Carbon
    {
        $tiket = Tiket::where('work_order_id', $wo->id)->min('created_at');

        return $tiket ? Carbon::parse($tiket)->min($wo->created_at ?? now()) : ($wo->created_at ?? now());
    }

    public static function ratingTinggi(): int
    {
        return (int) config('fsm.rating_tinggi', 8);
    }

    public static function ambangMassal(): int
    {
        return max(2, (int) config('fsm.ambang_massal', 5));
    }

    public static function ambangUrgen(): int
    {
        return max(2, (int) config('fsm.ambang_urgen', 20));
    }

    public static function ambangTiket(): int
    {
        return max(2, (int) config('fsm.tiket_massal', 3));
    }
}

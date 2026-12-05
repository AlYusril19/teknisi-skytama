<?php

namespace App\Services;

use App\Models\WorkOrder;
use Illuminate\Support\Collection;

/**
 * C2: cari work order yang MASIH BERJALAN untuk seorang pelanggan Billing, supaya keluhan baru
 * bisa digabungkan ke WO itu dan tidak lahir WO ganda.
 *
 * Cocok bila:
 *  - pelanggan tercatat di WO (work_order_pelanggan.billing_customer_id atau snapshot->kode), atau
 *  - WO bercakupan desa untuk desa pelanggan itu (gangguan massal).
 * Hanya membaca; tidak mengubah data apa pun.
 */
class WoAktifPelanggan
{
    /** @return Collection<int, WorkOrder> */
    public static function cari(?int $billingId, ?string $kode, ?string $desa = null): Collection
    {
        $kode = trim((string) $kode);
        $desa = trim((string) $desa);
        if (! $billingId && $kode === '' && $desa === '') {
            return collect();
        }

        return WorkOrder::with(['jenis', 'penugasan.user'])
            ->whereIn('status', WorkOrder::AKTIF)
            ->where(function ($w) use ($billingId, $kode, $desa) {
                if ($billingId || $kode !== '') {
                    $w->orWhereHas('pelanggan', function ($p) use ($billingId, $kode) {
                        $p->where(function ($x) use ($billingId, $kode) {
                            if ($billingId) {
                                $x->orWhere('billing_customer_id', $billingId);
                            }
                            if ($kode !== '') {
                                $x->orWhere('snapshot->kode', $kode);
                            }
                        });
                    });
                }
                if ($desa !== '') {
                    $w->orWhere(fn ($x) => $x->where('cakupan', 'desa')->where('desa', $desa));
                }
            })
            ->orderByDesc('id')->limit(10)->get();
    }

    /** Apakah WO ini (masih) cocok untuk pelanggan tersebut — dipakai untuk memeriksa ulang di server. */
    public static function cocok(WorkOrder $wo, ?int $billingId, ?string $kode, ?string $desa): bool
    {
        return self::cari($billingId, $kode, $desa)->contains('id', $wo->id);
    }

    /** Bentuk ringkas untuk JSON / tampilan. */
    public static function ringkas(WorkOrder $wo): array
    {
        $teknisi = $wo->penugasan->map(fn ($t) => $t->user?->name ?? ('Teknisi #' . $t->user_id))->values()->all();

        return [
            'id' => $wo->id,
            'nomor' => $wo->nomor,
            'jenis' => $wo->jenis?->nama,
            'status' => $wo->status,
            'status_label' => WorkOrder::STATUS[$wo->status] ?? $wo->status,
            'cakupan' => $wo->cakupan,
            'sasaran' => $wo->sasaran(),
            'teknisi' => $teknisi,
            'jadwal' => $wo->jadwal?->translatedFormat('d M Y H:i'),
            'url' => route('work-order.show', $wo->id),
        ];
    }
}

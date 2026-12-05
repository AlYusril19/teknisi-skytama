<?php

namespace App\Services;

use App\Models\GangguanJaringan;
use App\Models\LaporanKerja;
use App\Models\Tiket;
use App\Models\WorkOrder;
use App\Models\WorkOrderPelanggan;
use Illuminate\Support\Collection;

/**
 * C3: riwayat satu pelanggan Billing dari data LOKAL (tiket, work order, laporan kerja, gangguan) dalam satu linimasa.
 * Hanya membaca. Tetap jalan saat Billing mati (cukup id atau kode dari URL).
 * Tiap jenis hanya diambil bila user punya izin modulnya, jadi tautan tidak pernah membuka halaman yang ditolak.
 */
class RiwayatPelanggan
{
    public const BATAS = 100;

    /**
     * @return Collection<int, array{jenis: string, waktu: ?\Carbon\Carbon, judul: string, status: string, warna: string, ket: ?string, url: ?string, massal?: bool}>
     */
    public static function untuk(?int $billingId, ?string $kode, ?string $desa = null): Collection
    {
        $kode = trim((string) $kode) ?: null;
        [$billingId, $kode] = self::lengkapi($billingId, $kode);
        if (! $billingId && ! $kode) {
            return collect();
        }

        $baris = collect();
        $bisaTiket = HakAkses::punya('tiket');
        $bisaWo = HakAkses::punya('work_order');

        if ($bisaTiket) {
            Tiket::where(function ($w) use ($billingId, $kode) {
                if ($billingId) {
                    $w->orWhere('billing_customer_id', $billingId);
                }
                if ($kode) {
                    $w->orWhere('pelanggan->kode', $kode);
                }
            })->latest('id')->limit(self::BATAS)->get()->each(fn (Tiket $t) => $baris->push([
                'jenis' => 'tiket',
                'waktu' => $t->created_at,
                'judul' => $t->nomor . ' · ' . (Tiket::KATEGORI[$t->kategori] ?? $t->kategori),
                'status' => Tiket::STATUS[$t->status] ?? $t->status,
                'warna' => Tiket::WARNA[$t->status] ?? 'bg-label-secondary',
                'ket' => $t->keluhan,
                'url' => route('tiket.show', $t->id),
            ]));
        }

        // WO milik pelanggan (+ WO desa = gangguan massal); laporan kerja ikut lewat work_order.laporan_kerja_id
        $woIds = WorkOrderPelanggan::where(function ($w) use ($billingId, $kode) {
            if ($billingId) {
                $w->orWhere('billing_customer_id', $billingId);
            }
            if ($kode) {
                $w->orWhere('snapshot->kode', $kode);
            }
        })->pluck('work_order_id');
        $desa = trim((string) $desa);
        $wo = WorkOrder::with('jenis')
            ->where(fn ($w) => $w->whereIn('id', $woIds)
                ->when($desa !== '', fn ($x) => $x->orWhere(fn ($y) => $y->where('cakupan', 'desa')->where('desa', $desa))))
            ->latest('id')->limit(self::BATAS)->get();

        if ($bisaWo) {
            foreach ($wo as $w) {
                $baris->push([
                    'jenis' => 'work_order',
                    'waktu' => $w->created_at,
                    'judul' => $w->nomor . ' · ' . ($w->jenis?->nama ?? '-'),
                    'status' => WorkOrder::STATUS[$w->status] ?? $w->status,
                    'warna' => WorkOrder::WARNA[$w->status] ?? 'bg-label-secondary',
                    'ket' => $w->catatan_teknisi ?: $w->deskripsi,
                    'url' => route('work-order.show', $w->id),
                    'massal' => $w->cakupan === 'desa',
                ]);
            }
        }

        if (HakAkses::punya('laporan.lihat')) {
            $laporanIds = $wo->pluck('laporan_kerja_id')->filter()->unique();
            LaporanKerja::whereIn('id', $laporanIds)->get()->each(fn (LaporanKerja $l) => $baris->push([
                'jenis' => 'laporan',
                'waktu' => $l->created_at,
                'judul' => 'Laporan kerja ' . optional($l->tanggal_kegiatan ? \Carbon\Carbon::parse($l->tanggal_kegiatan) : null)?->format('d/m/Y') . ' · ' . $l->jenis_kegiatan,
                'status' => ucfirst((string) $l->status),
                'warna' => 'bg-label-' . LaporanKerja::warnaStatus($l->status),
                'ket' => $l->keterangan_kegiatan,
                // tanpa tautan: laporan-admin.show hanya JSON untuk modal Riwayat Laporan, bukan halaman
                'url' => null,
            ]));
        }

        if ($bisaTiket && $kode) {
            GangguanJaringan::where('customer_code', $kode)->latest('id')->limit(self::BATAS)->get()
                ->each(fn (GangguanJaringan $g) => $baris->push([
                    'jenis' => 'gangguan',
                    'waktu' => $g->down_at ?? $g->created_at,
                    'judul' => 'Gangguan terdeteksi' . ($g->router_nama ? ' · ' . $g->router_nama : ''),
                    'status' => $g->status === 'down' ? 'Masih down' : 'Pulih',
                    'warna' => $g->status === 'down' ? 'bg-label-danger' : 'bg-label-success',
                    'ket' => $g->tindakan ? (GangguanJaringan::TINDAKAN[$g->tindakan] ?? $g->tindakan) . ($g->tindakan_catatan ? ': ' . $g->tindakan_catatan : '') : 'Belum ditindak',
                    'url' => route('gangguan.index', ['tab' => 'semua', 'q' => $kode]),
                ]));
        }

        return $baris->sortByDesc(fn ($b) => $b['waktu']?->getTimestamp() ?? 0)->take(self::BATAS)->values();
    }

    /** Lengkapi id/kode yang kosong dari data lokal (mis. Billing mati dan URL hanya membawa salah satunya). */
    private static function lengkapi(?int $billingId, ?string $kode): array
    {
        if ($billingId && ! $kode) {
            $kode = Tiket::where('billing_customer_id', $billingId)->latest('id')->limit(20)->get()->pluck('pelanggan.kode')->filter()->first()
                ?? WorkOrderPelanggan::where('billing_customer_id', $billingId)->latest('id')->limit(20)->get()->pluck('snapshot.kode')->filter()->first();
        }
        if ($kode && ! $billingId) {
            $billingId = Tiket::where('pelanggan->kode', $kode)->whereNotNull('billing_customer_id')->latest('id')->value('billing_customer_id')
                ?? WorkOrderPelanggan::where('snapshot->kode', $kode)->whereNotNull('billing_customer_id')->latest('id')->value('billing_customer_id');
        }

        return [$billingId ? (int) $billingId : null, $kode ? (string) $kode : null];
    }
}

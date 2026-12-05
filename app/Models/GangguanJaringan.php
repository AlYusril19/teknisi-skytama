<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pelanggan / router yang terdeteksi down dari API Billing (MikroTik).
 * down_at = pertama kali terdeteksi offline oleh pemantau (paling lambat ±10 menit setelah benar-benar putus).
 */
class GangguanJaringan extends Model
{
    protected $table = 'gangguan_jaringan';

    protected $guarded = ['id'];

    protected $casts = [
        'down_at' => 'datetime',
        'terlihat_at' => 'datetime',
        'up_at' => 'datetime',
        'tindakan_at' => 'datetime',
        'jadwal_at' => 'datetime',
        'respon_at' => 'datetime',
    ];

    public const TINDAKAN = [
        'tiket' => 'Dibuatkan tiket',
        'work_order' => 'Dibuatkan / ditautkan work order',
        'bukan_gangguan' => 'Bukan gangguan',
        'sengaja' => 'Sengaja dimatikan',
        'dikecualikan' => 'Dikecualikan otomatis',
    ];

    public function tiket()
    {
        return $this->belongsTo(Tiket::class, 'tiket_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    /** Dijadwalkan tindak lanjut (pelanggan tidak di rumah) dan jadwalnya belum tiba. */
    /** Ditandai "bukan gangguan" tetapi masih down: boleh dibuatkan tiket / ditautkan WO (revisi C6). */
    public function bisaDitindakLanjut(): bool
    {
        return $this->tindakan === 'bukan_gangguan' && $this->status === 'down';
    }

    public function menungguJadwal(): bool
    {
        return ! $this->tindakan && $this->jadwal_at && $this->jadwal_at->isFuture();
    }

    public function sasaran(): string
    {
        return $this->jenis === 'router'
            ? 'Router ' . $this->router_nama
            : trim(($this->nama ?? '-') . ' ' . ($this->customer_code ? '(' . $this->customer_code . ')' : ''));
    }

    public function lamaDown(): string
    {
        $menit = (int) $this->down_at?->diffInMinutes($this->up_at ?? now());

        return $menit >= 60 ? intdiv($menit, 60) . ' jam ' . ($menit % 60) . ' mnt' : $menit . ' mnt';
    }
}

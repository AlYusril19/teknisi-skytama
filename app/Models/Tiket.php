<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tiket keluhan pelanggan. Diselesaikan lewat work order; satu WO bisa menampung banyak tiket (gangguan massal). */
class Tiket extends Model
{
    protected $table = 'tiket';

    protected $guarded = ['id'];

    protected $casts = [
        'pelanggan' => 'array',
        'pelanggan_manual' => 'boolean',
        'rating' => 'integer',
        'ditutup_at' => 'datetime',
        'ditangani_at' => 'datetime',
        'tutup_otomatis_at' => 'datetime',
        'batas_tutup_at' => 'datetime',
    ];

    public const STATUS = [
        'terbuka' => 'Terbuka',
        'diproses' => 'Diproses (ada WO)',
        'selesai' => 'Selesai',
        'ditutup' => 'Ditutup',
    ];

    public const WARNA = [
        'terbuka' => 'bg-label-danger',
        'diproses' => 'bg-label-primary',
        'selesai' => 'bg-label-success',
        'ditutup' => 'bg-label-secondary',
    ];

    public const KANAL = [
        'telepon' => 'Telepon',
        'whatsapp' => 'WhatsApp',
        'datang' => 'Datang ke kantor',
        'pemantau' => 'Pemantau jaringan (MikroTik)',
        'lainnya' => 'Lainnya',
    ];

    public const KATEGORI = [
        'mati' => 'Internet mati',
        'lambat' => 'Lambat',
        'putus' => 'Putus-putus',
        'perangkat' => 'Perangkat rusak / ganti',
        'pindah' => 'Pindah lokasi',
        'lainnya' => 'Lainnya',
    ];

    public const AKTIF = ['terbuka', 'diproses'];

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function namaPelanggan(): string
    {
        return $this->pelanggan['nama'] ?? '-';
    }

    /** Lencana rating 1–10 (kosong bila belum dinilai Billing). */
    public function badgeRating(): string
    {
        if (! $this->rating) {
            return '';
        }
        $tinggi = $this->rating >= (int) config('fsm.rating_tinggi', 8);

        return '<span class="badge ' . ($tinggi ? 'bg-warning text-dark' : 'bg-label-secondary') . '" title="Rating pelanggan dari Billing">★ ' . $this->rating . '</span>';
    }

    public function badgeStatus(): string
    {
        return '<span class="badge ' . (self::WARNA[$this->status] ?? 'bg-label-secondary') . '">' . e(self::STATUS[$this->status] ?? $this->status) . '</span>';
    }
}

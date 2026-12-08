<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Booking order jasa dari portal mitra. Jam dari mitra hanya permintaan (jadwal_minta);
 * admin menetapkan jadwal_setuju saat menerima, lalu booking dijadikan Work Order.
 * Booking selesai saat laporan kerja dari Work Order itu disetujui admin.
 */
class BookingMitra extends Model
{
    protected $table = 'booking_mitra';

    protected $guarded = ['id'];

    protected $casts = [
        'jadwal_minta' => 'datetime',
        'jadwal_setuju' => 'datetime',
        'diproses_at' => 'datetime',
        'selesai_at' => 'datetime',
        'foto' => 'array',
    ];

    public const STATUS = [
        'menunggu' => 'Menunggu konfirmasi',
        'diterima' => 'Diterima',
        'ditolak' => 'Ditolak',
        'dibatalkan' => 'Dibatalkan',
        'selesai' => 'Selesai',
    ];

    public const WARNA = [
        'menunggu' => 'warning',
        'diterima' => 'info',
        'ditolak' => 'danger',
        'dibatalkan' => 'secondary',
        'selesai' => 'success',
    ];

    /** Jenis pekerjaan mitra -> kode master jenis_pekerjaan (Work Order). */
    public const JENIS_WO = [
        'perbaikan' => 'perbaikan',
        'pemasangan' => 'instalasi',
        'migrasi' => 'migrasi',
        'pemutusan' => 'pemutusan',
    ];

    public const MAKS_FOTO = 3;

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    /** Tabel sudah dimigrasi (false sebelum migrate di production). */
    public static function tersedia(): bool
    {
        static $ada = null;
        if ($ada === null) {
            try {
                $ada = Schema::hasTable('booking_mitra');
            } catch (\Throwable $e) {
                $ada = false;
            }
        }

        return $ada;
    }

    /** Kolom dibuat_oleh (booking dicatat admin) sudah dimigrasi. */
    public static function adaKolomDibuatOleh(): bool
    {
        static $ada = null;
        if ($ada === null) {
            try {
                $ada = self::tersedia() && Schema::hasColumn('booking_mitra', 'dibuat_oleh');
            } catch (\Throwable $e) {
                $ada = false;
            }
        }

        return $ada;
    }

    /** Dicatat admin atas permintaan mitra (telepon), bukan dari portal mitra. */
    public function dicatatAdmin(): bool
    {
        return ! empty($this->attributes['dibuat_oleh'] ?? null);
    }

    /** Booking yang menjadi asal sebuah Work Order (null bila WO biasa / tabel belum ada). */
    public static function untukWorkOrder(?int $workOrderId): ?self
    {
        if (! $workOrderId || ! self::tersedia()) {
            return null;
        }
        try {
            return self::where('work_order_id', $workOrderId)->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Status untuk ditampilkan ke mitra: selama diterima, ikuti kemajuan Work Order
     * (belum diambil / dikerjakan / selesai dikerjakan, menunggu verifikasi).
     *
     * @return array{0:string,1:string} [label, warna]
     */
    public function statusTampil(): array
    {
        if ($this->status === 'diterima' && $this->workOrder) {
            return match ($this->workOrder->status) {
                'baru' => ['Diterima · menunggu teknisi', 'info'],
                'ditugaskan' => ['Teknisi sudah ditentukan', 'info'],
                'dikerjakan' => ['Sedang dikerjakan', 'primary'],
                'tertunda' => ['Tertunda', 'warning'],
                'selesai' => ['Selesai dikerjakan · menunggu verifikasi', 'primary'],
                'dibatalkan' => ['Dibatalkan admin', 'secondary'],
                default => [self::STATUS['diterima'], 'info'],
            };
        }

        return [self::STATUS[$this->status] ?? $this->status, self::WARNA[$this->status] ?? 'secondary'];
    }

    public function labelJenis(): string
    {
        return LaporanKerja::labelJenisMitra($this->jenis_pekerjaan);
    }

    /** Jadwal yang berlaku: yang disetujui admin, atau permintaan mitra bila belum diproses. */
    public function jadwalBerlaku(): ?\Carbon\Carbon
    {
        return $this->jadwal_setuju ?? $this->jadwal_minta;
    }

    /** Link Maps hanya http(s) agar aman dipakai di href. */
    public function linkMapsAman(): ?string
    {
        $link = trim((string) $this->link_maps);
        if ($link === '') {
            return null;
        }
        if (preg_match('/^-?\d{1,2}(\.\d+)?\s*,\s*-?\d{1,3}(\.\d+)?$/', $link)) {
            return 'https://www.google.com/maps?q=' . urlencode(preg_replace('/\s+/', '', $link));
        }

        return preg_match('#^https?://#i', $link) ? $link : null;
    }
}

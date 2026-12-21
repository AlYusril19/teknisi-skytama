<?php

namespace App\Nms\Models;

use Illuminate\Database\Eloquent\Model;

/** Riwayat down/up dan kejadian jaringan lain. selesai = null berarti masih berlangsung. */
class Kejadian extends Model
{
    protected $table = 'nms_kejadian';

    protected $guarded = ['id'];

    public const JENIS = [
        'down' => 'Down',
        'terdampak' => 'Tak terjangkau (terdampak)',
        'peringatan' => 'Latensi / loss tinggi',
        'tautan_putus' => 'Link putus',
        'isp_down' => 'ISP down',
        'failover' => 'Berjalan di ISP backup',
        'internet_putus' => 'Internet putus',
        'mitra_down' => 'Mitra dedicated down',
        // peta pelanggan (titik_id): akar gangguan jalur pelanggan
        'olt_down' => 'OLT down',
        'pon_down' => 'PON down',
        'odc_down' => 'ODC down',
        'odp_down' => 'ODP down',
    ];

    protected $casts = ['mulai' => 'datetime', 'selesai' => 'datetime', 'notif_buka_at' => 'datetime', 'notif_tutup_at' => 'datetime'];

    public function perangkat()
    {
        return $this->belongsTo(Perangkat::class, 'perangkat_id');
    }

    public function tautan()
    {
        return $this->belongsTo(Tautan::class, 'tautan_id');
    }

    public function mitra()
    {
        return $this->belongsTo(Mitra::class, 'mitra_id');
    }

    public function titik()
    {
        return $this->belongsTo(Titik::class, 'titik_id');
    }

    /** Nama yang ditampilkan: perangkat, link, mitra, atau titik OLT/PON/ODC/ODP. */
    public function namaObjek(): string
    {
        if ($this->perangkat_id && $this->perangkat) {
            return $this->perangkat->nama;
        }
        if ($this->tautan_id && $this->tautan) {
            return $this->tautan->nama();
        }
        if ($this->mitra_id && $this->mitra) {
            return 'Mitra ' . $this->mitra->namaTampil();
        }

        if (! empty($this->titik_id) && $this->titik) {
            return $this->titik->namaLengkap();
        }

        return $this->jenis === 'internet_putus' ? 'Acuan internet' : 'Jaringan';
    }

    public function scopeTerbuka($q)
    {
        return $q->whereNull('selesai');
    }

    public function labelJenis(): string
    {
        return self::JENIS[$this->jenis] ?? $this->jenis;
    }

    public function durasiDetik(): int
    {
        return (int) $this->mulai->diffInSeconds($this->selesai ?? now());
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ItemGaji extends Model
{
    use HasFactory;
    protected $table = 'item_gaji';

    /** Sifat item untuk mesin tagihan (dibaca KalkulatorTagihan): mengubahnya mengubah tarif tagihan. */
    public const SIFAT = [
        'dasar_tarif_jam' => 'Dasar tarif jam kerja',
        'dasar_lembur' => 'Dasar tarif lembur',
        'dasar_libur' => 'Dasar tarif hari libur',
        'transport_harian' => 'Uang transport harian',
    ];

    protected $fillable = [
        'nama',
        'jenis',
        'jumlah',
        'aktif',
        'metode',
        'dasar_tarif_jam',
        'dasar_lembur',
        'dasar_libur',
        'transport_harian',
    ];

    protected $casts = [
        'aktif' => 'boolean',
        'dasar_tarif_jam' => 'boolean',
        'dasar_lembur' => 'boolean',
        'dasar_libur' => 'boolean',
        'transport_harian' => 'boolean',
    ];
    public function detailGaji()
    {
        return $this->hasMany(GajiDetail::class);
    }
    // Relasi ke default gaji teknisi
    public function defaultDetails()
    {
        return $this->hasMany(GajiDetailDefault::class);
    }
}

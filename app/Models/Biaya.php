<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Biaya extends Model
{
    use HasFactory;
    protected $table = 'biaya';

    protected $fillable = [
        'customer_id', 
        'jam_kerja', 
        'jam_lembur', 
        'kabel', 
        'transport',
        'jarak_tempuh',
        'transport_min_km',
        'transport_max_km',
        'markup_persen',
        'lat',
        'lng',
    ];

    /** Jarak dari kantor cabang (kantor pusat = jarak_tempuh). */
    public function jarakKantor()
    {
        return $this->hasMany(BiayaJarakKantor::class, 'biaya_id');
    }
}

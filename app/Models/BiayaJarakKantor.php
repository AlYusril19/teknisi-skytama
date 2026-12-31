<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jarak jalan sekali jalan dari satu kantor cabang ke satu mitra. Kantor pusat memakai biaya.jarak_tempuh. */
class BiayaJarakKantor extends Model
{
    protected $table = 'biaya_jarak_kantor';

    protected $fillable = ['biaya_id', 'area_id', 'jarak_km', 'diubah_oleh'];

    protected $casts = ['biaya_id' => 'integer', 'area_id' => 'integer', 'jarak_km' => 'float'];
}

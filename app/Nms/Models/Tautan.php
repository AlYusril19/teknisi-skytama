<?php

namespace App\Nms\Models;

use Illuminate\Database\Eloquent\Model;

/** Link antar simpul (ring / uplink) untuk peta jaringan & analisis jalur. */
class Tautan extends Model
{
    protected $table = 'nms_tautan';

    protected $guarded = ['id'];

    public const JENIS = ['ring' => 'Ring', 'uplink' => 'Uplink'];

    protected $casts = ['status_sejak' => 'datetime'];

    public function a()
    {
        return $this->belongsTo(Perangkat::class, 'a_perangkat_id');
    }

    public function b()
    {
        return $this->belongsTo(Perangkat::class, 'b_perangkat_id');
    }

    public function nama(): string
    {
        return $this->label ?: (($this->a->nama ?? '?') . ' ↔ ' . ($this->b->nama ?? '?'));
    }
}

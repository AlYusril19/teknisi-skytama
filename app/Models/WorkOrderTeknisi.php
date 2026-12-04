<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkOrderTeknisi extends Model
{
    protected $table = 'work_order_teknisi';

    protected $guarded = ['id'];

    protected $casts = ['utama' => 'boolean', 'luar_jam_kerja' => 'boolean', 'menit_respons' => 'integer', 'porsi' => 'float', 'porsi_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

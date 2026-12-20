<?php

namespace App\Nms\Models;

use Illuminate\Database\Eloquent\Model;

/** Interface perangkat hasil baca SNMP (IF-MIB). */
class InterfaceNms extends Model
{
    protected $table = 'nms_interface';

    protected $guarded = ['id'];

    protected $casts = [
        'dipantau' => 'boolean',
        'counter_at' => 'datetime',
        'terlihat_at' => 'datetime',
    ];

    public function perangkat()
    {
        return $this->belongsTo(Perangkat::class, 'perangkat_id');
    }

    public function up(): ?bool
    {
        return $this->oper_status === null ? null : (int) $this->oper_status === 1;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Komentar (chat) admin <-> teknisi pada satu pengajuan reimburse. */
class ReimburseKomentar extends Model
{
    protected $table = 'reimburse_komentar';

    protected $fillable = ['reimburse_id', 'user_id', 'isi'];

    public function reimburse()
    {
        return $this->belongsTo(Reimburse::class);
    }
}

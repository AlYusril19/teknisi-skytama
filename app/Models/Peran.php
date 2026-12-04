<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Peran extends Model
{
    protected $table = 'peran';

    protected $fillable = ['kode', 'nama', 'portal', 'izin', 'sistem', 'keterangan'];

    protected $casts = ['izin' => 'array', 'sistem' => 'boolean'];

    public function pengguna()
    {
        return $this->hasMany(PeranUser::class, 'peran_kode', 'kode');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Role yang ditetapkan superadmin untuk user tertentu (menimpa role dari API gudang di web ini). */
class PeranUser extends Model
{
    protected $table = 'peran_user';

    protected $fillable = ['user_id', 'peran_kode', 'diubah_oleh'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatLaporanRead extends Model
{
    protected $table = 'chat_laporan_reads';

    protected $fillable = [
        'laporan_id',
        'user_id',
        'last_read_id',
    ];
}

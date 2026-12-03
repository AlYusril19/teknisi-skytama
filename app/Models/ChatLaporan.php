<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChatLaporan extends Model
{
    use HasFactory;
    protected $table = 'chat_laporan';

    protected $fillable = [
        'laporan_id',
        'user_id',
        'reply_to_id',
        'isi',
        'mentions',
        'is_read'
    ];

    protected $casts = [
        'mentions' => 'array',
        'is_read' => 'boolean',
    ];

    /** Komentar yang dibalas */
    public function replyTo()
    {
        return $this->belongsTo(ChatLaporan::class, 'reply_to_id');
    }
}

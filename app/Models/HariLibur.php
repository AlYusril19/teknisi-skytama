<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HariLibur extends Model
{
    protected $table = 'hari_libur';

    protected $fillable = ['tanggal', 'nama', 'jenis'];

    protected $casts = ['tanggal' => 'date'];

    public const JENIS = [
        'libur_nasional' => 'Libur Nasional',
        'cuti_bersama' => 'Cuti Bersama',
    ];

    /** Data libur pada tanggal tertentu, atau null. Aman jika tabel belum dimigrasi. */
    public static function pada($tanggal): ?self
    {
        try {
            return static::whereDate('tanggal', \Carbon\Carbon::parse($tanggal)->toDateString())->first();
        } catch (\Throwable $e) {
            return null;
        }
    }
}

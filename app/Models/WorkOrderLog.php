<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Riwayat status work order. Append-only. Foto (opsional) dari kamera teknisi saat mengubah status. */
class WorkOrderLog extends Model
{
    protected $table = 'work_order_log';

    public const UPDATED_AT = null;

    public const FOTO_MAKS = 4;

    protected $guarded = ['id'];

    protected $casts = ['created_at' => 'datetime', 'foto' => 'array'];

    /** URL foto (disk public). */
    public function urlFoto(): array
    {
        return collect($this->foto ?? [])->map(fn ($p) => asset('storage/' . $p))->all();
    }
}

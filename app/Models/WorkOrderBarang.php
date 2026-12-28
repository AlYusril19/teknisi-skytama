<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Barang yang dicatat satu teknisi selama work order dikerjakan (App\Services\BarangWorkOrder). */
class WorkOrderBarang extends Model
{
    protected $table = 'work_order_barang';

    protected $fillable = ['work_order_id', 'user_id', 'barang', 'barang_kembali'];

    protected $casts = ['barang' => 'array', 'barang_kembali' => 'array'];
}

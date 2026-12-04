<?php

namespace App\Services\Billing;

use RuntimeException;

/** API Billing tidak bisa dipakai: belum dikonfigurasi, tidak terhubung, ditolak, atau error server. */
class BillingTidakTersedia extends RuntimeException
{
    public function __construct(string $pesan, public readonly string $sebab = 'koneksi', public readonly ?int $status = null)
    {
        parent::__construct($pesan);
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\KondisiServer;
use Illuminate\Support\Facades\Cache;

/** Status Server: apa yang kurang di server agar web berjalan normal (hanya membaca). */
class StatusServerController extends Controller
{
    public function index()
    {
        if (request()->boolean('segarkan')) {
            Cache::forget('sistem:ukuran-folder');
        }
        $hasil = KondisiServer::periksa();

        return view('admin.status_server', [
            'hasil' => $hasil,
            'jumlah' => KondisiServer::ringkas($hasil),
        ]);
    }
}

<?php

namespace App\Http\Middleware;

use App\Nms\EditorPeta;
use App\Nms\Models\Titik;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Simpan titik NMS diproses satu per satu, supaya pemeriksaan (induk melingkar, nama kembar, sudah diubah user lain)
 * tidak dilewati dua simpan yang datang bersamaan. Setelah berhasil, peta user lain diberi tahu lewat EditorPeta.
 */
class KunciTitikNms
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }
        try {
            return Cache::lock('nms:titik:simpan', 20)->block(8, function () use ($request, $next) {
                $titik = $request->route('titik');
                if ($titik instanceof Titik) {
                    $titik->refresh(); // diambil sebelum giliran: bisa sudah diubah / dihapus
                }
                $respon = $next($request);
                if ($respon->getStatusCode() < 400) {
                    EditorPeta::tandaiBerubah();
                }

                return $respon;
            });
        } catch (LockTimeoutException) {
            $pesan = 'Peta sedang disimpan user lain. Coba lagi sebentar.';

            return $request->expectsJson() ? response()->json(['message' => $pesan], 503) : back()->withInput()->with('error', $pesan);
        }
    }
}

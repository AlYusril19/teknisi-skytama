<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RekeningBank;
use App\Services\ApiFinance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * API finance v1: hanya baca (GET). Setiap tarikan dicatat di log_api_finance.
 * Dokumentasi untuk tim finance: docs/API-FINANCE-V1.md
 */
class FinanceController extends Controller
{
    public function invoice(Request $request): JsonResponse
    {
        return $this->kirim($request, 'invoice', ApiFinance::halaman(ApiFinance::queryInvoice(), $request, 'tanggal_tagihan',
            fn ($p) => ApiFinance::invoice($p, $request->boolean('rinci'))));
    }

    public function uangMasuk(Request $request): JsonResponse
    {
        return $this->kirim($request, 'uang-masuk', ApiFinance::halaman(ApiFinance::queryUangMasuk(), $request, 'tanggal_bayar',
            fn ($b) => ApiFinance::uangMasuk($b)));
    }

    public function uangKeluar(Request $request): JsonResponse
    {
        return $this->kirim($request, 'uang-keluar', ApiFinance::halaman(ApiFinance::queryUangKeluar(), $request, 'dicairkan_at',
            fn ($c) => ApiFinance::uangKeluar($c)));
    }

    public function rekening(Request $request): JsonResponse
    {
        $data = RekeningBank::orderBy('urutan')->orderBy('id')->get()->map(fn ($r) => ApiFinance::rekening($r))->values()->all();

        return $this->kirim($request, 'rekening', ['data' => $data, 'kursor_berikut' => null]);
    }

    public function ringkasan(Request $request): JsonResponse
    {
        $p = ApiFinance::parameter($request);

        return $this->kirim($request, 'ringkasan', ['data' => ApiFinance::ringkasan($p['dari'], $p['sampai'])], 1);
    }

    public function satu(Request $request, string $jenis, int $id): JsonResponse
    {
        $data = match ($jenis) {
            'invoice' => ($m = ApiFinance::queryInvoice()->find($id)) ? ApiFinance::invoice($m, true) : null,
            'uang-masuk' => ($m = ApiFinance::queryUangMasuk()->find($id)) ? ApiFinance::uangMasuk($m, true) : null,
            'uang-keluar' => ($m = ApiFinance::queryUangKeluar()->find($id)) ? ApiFinance::uangKeluar($m, true) : null,
            default => null,
        };
        if ($data === null) {
            $this->catat($request, $jenis . '/' . $id, 0, 404);

            return response()->json(['pesan' => 'Data tidak ditemukan.'], 404);
        }

        return $this->kirim($request, $jenis . '/' . $id, ['data' => $data], 1);
    }

    /** Bukti / nota lewat URL bertanda tangan (dibuat oleh endpoint detail, berlaku beberapa menit). */
    public function berkas(Request $request)
    {
        $path = (string) $request->query('path');
        $folder = strtok($path, '/');
        abort_unless($path !== '' && ! str_contains($path, '..') && in_array($folder, ApiFinance::FOLDER_BERKAS, true), 404);
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path);
    }

    private function kirim(Request $request, string $endpoint, array $hasil, ?int $jumlah = null): JsonResponse
    {
        $this->catat($request, $endpoint, $jumlah ?? count($hasil['data'] ?? []), 200);

        return response()->json($hasil, 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function catat(Request $request, string $endpoint, int $jumlah, int $status): void
    {
        try {
            DB::table('log_api_finance')->insert([
                'klien_id' => $request->attributes->get('finance_klien')?->id,
                'token_id' => $request->attributes->get('finance_token')?->id,
                'endpoint' => mb_substr($endpoint, 0, 120),
                'parameter' => json_encode($request->query()),
                'jumlah_baris' => $jumlah,
                'status_http' => $status,
                'ip' => $request->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Log API finance gagal dicatat: ' . $e->getMessage());
        }
    }
}

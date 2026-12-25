<?php

namespace App\Http\Controllers;

use App\Models\Pembayaran;
use App\Models\PencairanReimburse;
use App\Models\PencairanSaldo;
use App\Services\BerkasBukti;
use App\Services\SaldoMitraLayanan;
use Illuminate\Support\Facades\Cache;

/** Bukti bayar & bukti pencairan: hanya admin berizin, atau mitra pemilik pembayaran. */
class BuktiController extends Controller
{
    public function pembayaran(int $id)
    {
        $pembayaran = Pembayaran::withTrashed()->findOrFail($id);
        abort_unless(punyaIzin('pembayaran', 'penagihan') || $this->milikMitra((int) $pembayaran->customer_id), 403);

        return BerkasBukti::kirim($pembayaran->bukti_bayar);
    }

    public function pencairan(int $id)
    {
        abort_unless(punyaIzin('reimburse'), 403);

        return BerkasBukti::kirim(PencairanReimburse::findOrFail($id)->bukti_transfer);
    }

    public function pencairanSaldo(int $id)
    {
        $c = PencairanSaldo::with('saldoMitra')->findOrFail($id);
        abort_unless(SaldoMitraLayanan::bolehKelola($c->saldoMitra) || $this->milikMitra($c->saldoMitra->customer_id), 403);

        return BerkasBukti::kirim($c->bukti_transfer);
    }

    private function milikMitra(?int $customerId): bool
    {
        $user = (int) session('user_id');
        if (session('user_role') !== 'mitra' || ! $customerId) {
            return false;
        }
        // satu halaman memuat banyak bukti: daftar pelanggan cukup diambil sekali per menit
        $milik = Cache::remember('bukti-pelanggan-mitra-' . $user, 60, fn () => getCustomerId($user)->map(fn ($id) => (int) $id)->all());

        return in_array($customerId, $milik, true);
    }
}

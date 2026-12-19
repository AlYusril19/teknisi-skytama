<?php

namespace App\Services;

use App\Services\Billing\BillingClient;

/**
 * Saklar: WO & tiket baru wajib memakai pelanggan Billing (pelanggan "isi manual" disembunyikan dan ditolak server),
 * agar setiap pekerjaan terikat ke pelanggan Billing dan riwayat/garansi tercatat tanpa celah.
 *
 * - Keputusan owner (19 Des 2026): bawaan AKTIF. Bisa dimatikan di Pengaturan Tagihan → "Pelanggan work order & tiket".
 * - Hanya berlaku bila koneksi Billing sudah diatur (.env). Tanpa Billing, isi manual tetap tersedia seperti dulu.
 * - Data lama (tiket/WO dengan pelanggan manual) tetap tampil dan tetap bisa diproses: hanya input BARU yang ditolak.
 */
class WajibPelangganBilling
{
    public const SAKLAR = 'fsm_wajib_pelanggan_billing';

    public static function saklarAktif(): bool
    {
        return (string) PengaturanTagihan::get(self::SAKLAR) === '1';
    }

    /** Berlaku sekarang: saklar aktif DAN Billing terkonfigurasi. */
    public static function berlaku(?BillingClient $billing = null): bool
    {
        $billing ??= app(BillingClient::class);

        return self::saklarAktif() && $billing->siap();
    }
}

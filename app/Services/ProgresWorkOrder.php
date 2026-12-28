<?php

namespace App\Services;

use App\Models\WorkOrder;
use Illuminate\Support\Facades\Schema;

/**
 * Pekerjaan yang lama: tombol "Masih dalam proses" dan pilihan Break saat Tunda (DOKUMENTASI §10.9).
 *
 * - "Masih dalam proses" wajib catatan & foto (sudah sampai mana), dan memperbarui batas tutup otomatis (TutupOtomatis membaca log terakhir ke `dikerjakan`).
 *   Status, jam mulai, dan sesi kerja tidak berubah. Aturan disiplin `lama_kerja` tetap dihitung dari jam mulai.
 * - Catatan dari Mulai sampai Selesai menjadi keterangan laporan, fotonya disalin ke foto laporan (LaporanDariWorkOrder).
 * - Break = tunda dengan `jeda_alasan`; LaporanDariWorkOrder menyalinnya ke waktu tunda laporan.
 */
class ProgresWorkOrder
{
    public const SAKLAR = 'wo_proses_break';

    /** Jarak minimal antar "Masih dalam proses" (menit), agar tombol yang tertekan dua kali tidak tercatat dua kali. */
    public const JARAK_MENIT = 5;

    public static function aktif(): bool
    {
        return (string) PengaturanTagihan::get(self::SAKLAR) === '1' && Schema::hasColumn('work_order_log', 'jeda_alasan');
    }

    public static function baruDiperbarui(WorkOrder $wo): bool
    {
        return $wo->log()->where('aksi', 'proses')->where('created_at', '>', now()->subMinutes(self::JARAK_MENIT))->exists();
    }

    public static function label(string $aksi): string
    {
        return $aksi === 'proses' ? 'Masih dalam proses' : ucfirst(str_replace('_', ' ', $aksi));
    }
}

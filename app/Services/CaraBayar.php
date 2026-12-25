<?php

namespace App\Services;

use App\Models\Pembayaran;
use Illuminate\Validation\Rule;

/**
 * Setiap uang masuk baru punya tujuan (kebutuhan web finance T2): transfer = rekening perusahaan, tunai = kas.
 * Data lama yang kosong tidak ditebak dan tetap boleh dikoreksi.
 */
class CaraBayar
{
    private const METODE = 'Pilih cara pembayaran.';
    private const REKENING = 'Pilih rekening tujuan transfer.';
    private const KAS = 'Pilih kas penerima uang tunai.';

    /** Aturan form yang dicatat admin: cara bayar, rekening, dan kas wajib. */
    public static function aturan(): array
    {
        return [
            'metode' => 'required|in:' . implode(',', array_keys(Pembayaran::METODE)),
            'bank_id' => ['required_if:metode,transfer', 'nullable', Rule::exists('rekening_bank', 'id')->where('aktif', true)],
            'kas_id' => ['required_if:metode,tunai', 'nullable', Rule::exists('kas_tunai', 'id')->where('aktif', true)],
        ];
    }

    public static function pesan(): array
    {
        return [
            'metode.required' => self::METODE,
            'bank_id.required_if' => self::REKENING,
            'bank_id.exists' => 'Rekening tujuan tidak tersedia, pilih rekening lain.',
            'kas_id.required_if' => self::KAS,
            'kas_id.exists' => 'Kas tidak tersedia, pilih kas lain.',
        ];
    }

    /** Rekening hanya untuk transfer, kas hanya untuk tunai. @return array{metode: ?string, bank_id: ?int, kas_id: ?int} */
    public static function tujuan(?string $metode, $bankId, $kasId): array
    {
        return [
            'metode' => $metode ?: null,
            'bank_id' => $metode !== 'tunai' && $bankId ? (int) $bankId : null,
            'kas_id' => $metode === 'tunai' && $kasId ? (int) $kasId : null,
        ];
    }

    /** Yang masih kurang dari satu pembayaran, atau null bila lengkap. */
    public static function kurang(array $tujuan): ?string
    {
        return match (true) {
            ! $tujuan['metode'] => self::METODE,
            $tujuan['metode'] === 'tunai' => $tujuan['kas_id'] ? null : self::KAS,
            default => $tujuan['bank_id'] ? null : self::REKENING,
        };
    }
}

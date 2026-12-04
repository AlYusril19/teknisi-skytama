<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Pencatat audit log. Dipanggil setelah aksi penting berhasil.
 * Gagal mencatat tidak boleh menggagalkan aksi utama (tabel belum dimigrasi, dsb.): cukup ditulis ke log file.
 */
class Audit
{
    /** Kolom yang tidak pernah disimpan ke audit log. */
    private const RAHASIA = ['password', 'token', 'api_key', 'remember_token', 'nik', 'npwp'];

    public static function catat(string $aksi, Model|string|null $model = null, ?int $modelId = null, ?string $ringkasan = null, ?array $sebelum = null, ?array $sesudah = null): void
    {
        try {
            if ($model instanceof Model) {
                $modelId ??= $model->getKey();
                $model = class_basename($model);
            }
            $req = request();
            AuditLog::create([
                'user_id' => session('user_id'),
                'user_nama' => session('user_name'),
                'aksi' => $aksi,
                'model' => $model,
                'model_id' => $modelId,
                'ringkasan' => $ringkasan ? mb_substr($ringkasan, 0, 255) : null,
                'sebelum' => self::bersihkan($sebelum),
                'sesudah' => self::bersihkan($sesudah),
                'ip' => $req?->ip(),
                'user_agent' => $req ? mb_substr((string) $req->userAgent(), 0, 255) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Audit log gagal dicatat: ' . $e->getMessage(), ['aksi' => $aksi]);
        }
    }

    /** Field yang akan berubah [sebelum, sesudah]. Panggil setelah fill(), SEBELUM save(). */
    public static function perubahan(Model $model): array
    {
        $sesudah = $model->getDirty();
        unset($sesudah['updated_at']);
        $sebelum = array_intersect_key($model->getOriginal(), $sesudah);

        return [$sebelum, $sesudah];
    }

    private static function bersihkan(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }
        foreach (array_keys($data) as $k) {
            if (in_array(strtolower((string) $k), self::RAHASIA, true)) {
                $data[$k] = '***';
            }
        }

        return $data;
    }
}

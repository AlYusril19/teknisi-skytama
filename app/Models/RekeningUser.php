<?php

namespace App\Models;

use App\Casts\TeksTerenkripsi;
use Illuminate\Database\Eloquent\Model;

/**
 * Rekening bank / e-wallet milik teknisi (atau admin) untuk pencairan reimburse. Satu user satu rekening.
 * Nomor lengkap hanya untuk pemiliknya & admin berizin "reimburse" saat pencairan; di tempat lain pakai label() yang disamarkan.
 */
class RekeningUser extends Model
{
    protected $table = 'rekening_user';

    protected $fillable = ['user_id', 'nama_bank', 'nomor_rekening', 'atas_nama', 'diubah_at'];

    protected $casts = [
        'nomor_rekening' => TeksTerenkripsi::class,
        'diubah_at' => 'datetime',
    ];

    /** Jangan pernah ikut keluar lewat toArray()/JSON tanpa sengaja. */
    protected $hidden = ['nomor_rekening'];

    public static function milik(?int $userId): ?self
    {
        return $userId ? static::where('user_id', $userId)->first() : null;
    }

    /**
     * Rekening belum diisi padahal ada reimburse disetujui bulan ini (akan dicairkan akhir bulan):
     * dasar pengingat di profil, halaman Reimburse, dan notifikasi menjelang akhir bulan.
     */
    public static function perluDiisi(?int $userId): bool
    {
        if (! $userId || static::where('user_id', $userId)->exists()) {
            return false;
        }

        return Reimburse::where('user_id', $userId)->where('status', 'disetujui')
            ->where('diproses_pada', '>=', now()->startOfMonth())->exists();
    }

    /** "****8812" */
    public function nomorSamaran(): string
    {
        $angka = (string) $this->nomor_rekening;

        return '****' . substr($angka, -4);
    }

    /** "BRI ****8812 a.n. BUDI" */
    public function label(): string
    {
        return trim($this->nama_bank . ' ' . $this->nomorSamaran() . ' a.n. ' . $this->atas_nama);
    }

    /** Diubah dalam $hari terakhir: untuk peringatan admin menjelang pencairan. */
    public function baruDiubah(int $hari = 2): bool
    {
        return $this->diubah_at !== null && $this->diubah_at->gt(now()->subDays($hari));
    }

    /** Ringkasan aman untuk audit log (nomor disamarkan). */
    public function ringkasAman(): array
    {
        return ['nama_bank' => $this->nama_bank, 'nomor_rekening' => $this->nomorSamaran(), 'atas_nama' => $this->atas_nama];
    }
}

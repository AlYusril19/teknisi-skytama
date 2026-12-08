<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Mitra tidak terdaftar: pelanggan pekerjaan mitra yang tidak punya akun di Billing.
 * Diisi teknisi di form laporan; tagihannya terbit per laporan saat admin Accept.
 */
class MitraLuar extends Model
{
    protected $table = 'mitra_luar';

    protected $fillable = ['nama', 'telepon', 'alamat', 'catatan', 'dibuat_oleh'];

    public function laporan()
    {
        return $this->hasMany(LaporanKerja::class, 'mitra_luar_id');
    }

    public function penagihan()
    {
        return $this->hasMany(Penagihan::class, 'mitra_luar_id');
    }

    /** Nomor HP dirapikan (hanya angka & +) supaya nama yang sama dengan HP sama tidak dobel. */
    public static function rapikanTelepon(?string $telepon): ?string
    {
        $bersih = preg_replace('/[^0-9+]/', '', (string) $telepon);

        return $bersih === '' ? null : $bersih;
    }

    /**
     * Mitra dengan nama (tanpa beda huruf besar/kecil) dan HP yang sama dipakai ulang; selain itu dibuat baru.
     * HP kosong di salah satu sisi tetap dianggap sama selama namanya sama.
     */
    public static function cariAtauBuat(string $nama, ?string $telepon = null, ?string $alamat = null, $oleh = null): self
    {
        $nama = trim(preg_replace('/\s+/', ' ', $nama));
        $telepon = self::rapikanTelepon($telepon);

        $calon = self::whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])->orderBy('id')->get();
        $cocok = $calon->first(fn ($m) => $telepon && $m->telepon === $telepon)
            ?? $calon->first(fn ($m) => ! $telepon || ! $m->telepon);

        if ($cocok) {
            $isi = array_filter(['telepon' => $cocok->telepon ? null : $telepon, 'alamat' => $cocok->alamat ? null : $alamat]);
            if ($isi) {
                $cocok->update($isi);
            }

            return $cocok;
        }

        return self::create(['nama' => $nama, 'telepon' => $telepon, 'alamat' => $alamat, 'dibuat_oleh' => $oleh]);
    }
}

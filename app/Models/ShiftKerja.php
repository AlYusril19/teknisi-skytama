<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Shift kerja yang diatur admin. Jam di dalam shift = jam normal, di luar = lembur.
 * jam_selesai <= jam_mulai berarti shift melewati tengah malam.
 */
class ShiftKerja extends Model
{
    protected $table = 'shift_kerja';

    protected $fillable = ['nama', 'jam_mulai', 'jam_selesai', 'aktif', 'urutan'];

    protected $casts = ['aktif' => 'boolean'];

    /** Shift aktif berurutan; aman (koleksi kosong) jika tabel belum dimigrasi. */
    public static function daftarAktif(): Collection
    {
        try {
            return static::where('aktif', true)->orderBy('urutan')->orderBy('jam_mulai')->get();
        } catch (\Throwable $e) {
            return collect();
        }
    }

    public function lewatTengahMalam(): bool
    {
        return strtotime($this->jam_selesai) <= strtotime($this->jam_mulai);
    }

    public function durasiJam(): float
    {
        $d = strtotime($this->jam_selesai) - strtotime($this->jam_mulai);

        return round(($d <= 0 ? $d + 86400 : $d) / 3600, 2);
    }

    public function label(): string
    {
        return $this->nama . ' (' . substr($this->jam_mulai, 0, 5) . '–' . substr($this->jam_selesai, 0, 5) . ')';
    }

    /**
     * Jendela jam normal [mulai, selesai] dalam timestamp "hari ini" (sama dengan strtotime(jam) yang
     * dipakai rumus tagihan), disesuaikan dengan jam mulai kerja $mulaiKerja.
     * Shift malam (22:00-07:00) dengan kerja mulai 01:00 dianggap shift yang dimulai kemarin malam.
     *
     * @return array{0:int,1:int}
     */
    public function jendela(int $mulaiKerja): array
    {
        $mulai = strtotime($this->jam_mulai);
        $selesai = strtotime($this->jam_selesai);

        if ($selesai <= $mulai) {
            $selesai += 86400;
            if ($mulaiKerja < strtotime($this->jam_selesai)) { // kerja dini hari = lanjutan shift semalam
                $mulai -= 86400;
                $selesai -= 86400;
            }
        }

        return [$mulai, $selesai];
    }

    /** Apakah jam mulai kerja berada di dalam shift ini. */
    public function memuat(string $jamMulaiKerja): bool
    {
        $t = strtotime($jamMulaiKerja);
        [$a, $b] = $this->jendela($t);

        return $t >= $a && $t < $b;
    }

    /** Shift aktif pertama yang memuat jam mulai kerja (saran untuk admin). */
    public static function cocokUntuk(?string $jamMulaiKerja, ?Collection $daftar = null): ?self
    {
        if (! $jamMulaiKerja) {
            return null;
        }

        // jika beberapa shift tumpang tindih (mis. 06-15 & 14-23), pilih yang jam masuknya paling dekat sebelum jam mulai kerja
        $t = strtotime($jamMulaiKerja);

        return ($daftar ?? static::daftarAktif())
            ->filter(fn ($s) => $s->memuat($jamMulaiKerja))
            ->sortByDesc(fn ($s) => $s->jendela($t)[0])
            ->first();
    }
}

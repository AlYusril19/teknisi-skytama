<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pengajuan cuti / izin / sakit. Disetujui admin → tanggal-tanggalnya tercatat di jadwal kerja (sumber = pengajuan). */
class PengajuanIzin extends Model
{
    protected $table = 'pengajuan_izin';

    protected $guarded = ['id'];

    protected $casts = ['mulai' => 'date', 'selesai' => 'date', 'diputuskan_at' => 'datetime', 'bukti_tenggat' => 'date', 'bukti_diunggah_at' => 'datetime'];

    public const JENIS = ['cuti' => 'Cuti', 'izin' => 'Izin', 'sakit' => 'Sakit'];

    /** Jenis yang wajib melampirkan bukti. */
    public const WAJIB_BUKTI = ['izin', 'sakit'];

    /** Jenis yang buktinya boleh menyusul (mis. surat dokter setelah periksa). */
    public const BOLEH_MENYUSUL = ['sakit'];

    /** Kunci pengaturan: batas hari unggah bukti menyusul (dihitung dari tanggal mulai / hari pengajuan, mana yang lebih akhir). */
    public const KUNCI_BATAS_MENYUSUL = 'izin_bukti_menyusul_hari';

    public const BATAS_MENYUSUL_BAWAAN = 3;

    private static ?bool $adaKolomMenyusul = null;

    /** Kolom bukti menyusul sudah ada (kode boleh ter-deploy sebelum migrasi). */
    public static function adaKolomMenyusul(): bool
    {
        return self::$adaKolomMenyusul ??= \Illuminate\Support\Facades\Schema::hasColumn('pengajuan_izin', 'bukti_tenggat');
    }

    public static function batasHariMenyusul(): int
    {
        try {
            $nilai = Pengaturan::where('kunci', self::KUNCI_BATAS_MENYUSUL)->value('nilai');
        } catch (\Throwable $e) {
            $nilai = null;
        }

        return max(1, min(30, (int) ($nilai ?: self::BATAS_MENYUSUL_BAWAAN)));
    }

    /** Tenggat unggah bukti untuk pengajuan baru: dari tanggal mulai (atau hari ini bila mulai sudah lewat). */
    public static function tenggatBaru(\Carbon\Carbon|string $mulai): \Carbon\Carbon
    {
        $dari = \Carbon\Carbon::parse($mulai)->startOfDay()->max(today());

        return $dari->copy()->addDays(self::batasHariMenyusul());
    }

    /** Bukti dijanjikan menyusul dan belum diunggah. */
    public function buktiMenyusul(): bool
    {
        return $this->bukti_tenggat !== null && ! $this->bukti && in_array($this->status, ['menunggu', 'disetujui'], true);
    }

    public function buktiLewatBatas(): bool
    {
        return $this->buktiMenyusul() && today()->gt($this->bukti_tenggat);
    }

    /** Staf masih boleh mengunggah bukti menyusul (sampai akhir hari tenggat). */
    public function bolehUnggahBukti(): bool
    {
        return $this->buktiMenyusul() && ! $this->buktiLewatBatas();
    }

    /** Badge status bukti (null = tidak ada catatan khusus). */
    public function badgeBukti(): ?string
    {
        if ($this->buktiLewatBatas()) {
            return '<span class="badge bg-label-danger" title="Batas ' . e($this->bukti_tenggat->translatedFormat('d M Y')) . '">Bukti lewat batas</span>';
        }
        if ($this->buktiMenyusul()) {
            return '<span class="badge bg-label-warning">Bukti menyusul s/d ' . e($this->bukti_tenggat->translatedFormat('d M')) . '</span>';
        }
        if ($this->bukti && $this->bukti_tenggat) {
            return '<span class="badge bg-label-info" title="Diunggah ' . e(optional($this->bukti_diunggah_at)->translatedFormat('d M Y H:i')) . '">Bukti menyusul ✓</span>';
        }

        return null;
    }

    public const STATUS = [
        'menunggu' => ['Menunggu', 'bg-label-warning'],
        'disetujui' => ['Disetujui', 'bg-label-success'],
        'ditolak' => ['Ditolak', 'bg-label-danger'],
        'dibatalkan' => ['Dibatalkan', 'bg-label-secondary'],
    ];

    public function badge(): string
    {
        [$l, $w] = self::STATUS[$this->status] ?? [$this->status, 'bg-label-secondary'];

        return '<span class="badge ' . $w . '">' . e($l) . '</span>';
    }

    public function jumlahHari(): int
    {
        return $this->mulai->diffInDays($this->selesai) + 1;
    }
}

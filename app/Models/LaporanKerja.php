<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class LaporanKerja extends Model
{
    use HasFactory;

    protected $table = 'laporan_kerja';

    protected $fillable = [
        'user_id', 
        'penagihan_id',
        'tanggal_kegiatan', 
        'jam_mulai', 
        'jam_selesai',
        'jenis_kegiatan', 
        'jenis_pekerjaan_mitra',
        'keterangan_kegiatan',
        'customer_id',
        'mitra_luar_id',
        'barang',
        'barang_kembali',
        'status',
        'alamat_kegiatan',
        'diskon',
        'shift',
        'kendaraan_id',
        'tanggal_selesai',
        'shift_id',
        'kendaraan_per_orang',
    ];

    /** Batas durasi satu laporan (hari) untuk validasi input. */
    public const MAKS_HARI = 7;

    /** Jenis pekerjaan khusus laporan mitra (kolom jenis_pekerjaan_mitra, nullable untuk laporan lama). */
    public const JENIS_MITRA = [
        'perbaikan' => 'Perbaikan',
        'pemasangan' => 'Pemasangan',
        'migrasi' => 'Migrasi',
        'pemutusan' => 'Pemutusan',
    ];

    /** Pilihan filter jenis pekerjaan di daftar laporan admin, untuk laporan biasa dan mitra (scopeJenisPekerjaan). */
    public const JENIS_PEKERJAAN = self::JENIS_MITRA + ['project' => 'Project', 'kosong' => 'Mitra belum ditentukan'];

    public const WARNA_JENIS_MITRA = ['perbaikan' => 'danger', 'pemasangan' => 'success', 'migrasi' => 'info', 'pemutusan' => 'dark'];

    public static function labelJenisMitra(?string $jenis): string
    {
        return self::JENIS_MITRA[$jenis] ?? 'Belum ditentukan';
    }

    /** Kolom jenis_pekerjaan_mitra sudah ada (false sebelum migrate di production). */
    public static function adaKolomJenisMitra(): bool
    {
        static $ada = null;
        if ($ada === null) {
            try {
                $ada = \Illuminate\Support\Facades\Schema::hasColumn('laporan_kerja', 'jenis_pekerjaan_mitra');
            } catch (\Throwable $e) {
                $ada = false;
            }
        }

        return $ada;
    }

    /** Kolom mitra_luar_id sudah ada (false sebelum migrate di production: fitur mitra tidak terdaftar diam). */
    public static function adaKolomMitraLuar(): bool
    {
        static $ada = null;
        if ($ada === null) {
            try {
                $ada = \Illuminate\Support\Facades\Schema::hasColumn('laporan_kerja', 'mitra_luar_id');
            } catch (\Throwable $e) {
                $ada = false;
            }
        }

        return $ada;
    }

    public static function warnaJenisMitra(?string $jenis): string
    {
        return self::WARNA_JENIS_MITRA[$jenis] ?? 'secondary';
    }

    /** Warna badge status laporan, seragam di portal teknisi, admin, dan mitra. */
    public const WARNA_STATUS = ['draft' => 'primary', 'pending' => 'warning', 'reject' => 'danger', 'selesai' => 'success', 'ditutup' => 'dark'];

    public static function warnaStatus(?string $status): string
    {
        return self::WARNA_STATUS[$status] ?? 'secondary';
    }

    /**
     * Tanggal selesai yang dipakai: kolom tanggal_selesai jika ada, jika tidak
     * aturan lama (jam selesai <= jam mulai berarti selesai keesokan harinya).
     */
    public static function tentukanTanggalSelesai($tanggalKegiatan, $jamMulai, $jamSelesai, $tanggalSelesai = null): string
    {
        $mulai = \Carbon\Carbon::parse($tanggalKegiatan)->startOfDay();
        $selesai = $tanggalSelesai ? \Carbon\Carbon::parse($tanggalSelesai)->startOfDay() : $mulai->copy();
        if ($selesai->lt($mulai)) { // data tidak wajar: jangan sampai durasi negatif
            $selesai = $mulai->copy();
        }

        // tanggal sama tetapi jam selesai <= jam mulai: kebiasaan lama, berarti lewat tengah malam
        if ($selesai->lte($mulai) && strtotime((string) $jamSelesai) <= strtotime((string) $jamMulai)) {
            $selesai = $mulai->copy()->addDay();
        }

        return $selesai->toDateString();
    }

    public function waktuMulai(): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse(\Carbon\Carbon::parse($this->tanggal_kegiatan)->toDateString() . ' ' . $this->jam_mulai);
    }

    public function waktuSelesai(): \Carbon\Carbon
    {
        $tanggal = self::tentukanTanggalSelesai($this->tanggal_kegiatan, $this->jam_mulai, $this->jam_selesai, $this->tanggal_selesai);

        return \Carbon\Carbon::parse($tanggal . ' ' . $this->jam_selesai);
    }

    /** Lama kegiatan dalam detik (selalu > 0 untuk data yang wajar). */
    public function durasiDetik(): int
    {
        return $this->waktuSelesai()->getTimestamp() - $this->waktuMulai()->getTimestamp();
    }

    /** Lama kerja tim setelah dikurangi waktu tunda / break (detik). Tanpa tunda = durasiDetik(). */
    public function durasiBersihDetik(): int
    {
        return $this->durasiDetik() - \App\Services\JedaLaporan::detik($this, $this->user_id, $this->waktuMulai(), $this->waktuSelesai());
    }

    /** Label " (+1 hari)" untuk tampilan jam; kosong jika selesai di hari yang sama. */
    public function labelLewatHari(): string
    {
        try {
            $n = $this->lewatHari();
        } catch (\Throwable $e) {
            return "";
        }

        return $n > 0 ? " (+" . $n . " hari)" : "";
    }

    /** Selisih hari antara tanggal kegiatan dan tanggal selesai (0 = hari yang sama). */
    public function lewatHari(): int
    {
        return (int) \Carbon\Carbon::parse($this->tanggal_kegiatan)->startOfDay()
            ->diffInDays($this->waktuSelesai()->copy()->startOfDay());
    }

    /** Work order asal (bila laporan dibuat dari WO). */
    public function workOrder()
    {
        return $this->hasOne(WorkOrder::class, 'laporan_kerja_id');
    }

    /** Pencarian: ATAU nomor / pelanggan / desa work order asalnya memuat teks ini (tidak ditulis di keterangan ringkas). */
    public function scopeAtauWorkOrder($q, string $teks)
    {
        $suka = '%' . addcslashes($teks, '%_\\') . '%';

        return $q->orWhereIn($this->qualifyColumn('id'), WorkOrder::whereNotNull('laporan_kerja_id')->where(fn ($w) => $w
            ->where('nomor', 'like', $suka)->orWhere('desa', 'like', $suka)
            ->orWhereHas('pelanggan', fn ($p) => \App\Services\PencarianAdmin::json($p, 'snapshot', ['nama', 'alias', 'kode'], $suka)))
            ->select('laporan_kerja_id'));
    }

    public function galeri()
    {
        return $this->hasMany(Galeri::class, 'laporan_id');
    }

    /** Kendaraan per orang (pelapor + rekan). Kosong untuk laporan lama. */
    public function kendaraanOrang()
    {
        return $this->hasMany(LaporanKendaraan::class, 'laporan_id');
    }

    /** Kantor keberangkatan tiap orang (App\Services\KantorLaporan). */
    public function kantorOrang()
    {
        return $this->hasMany(LaporanKantor::class, 'laporan_id');
    }

    /** Jam hadir per orang (tim susulan / serah terima). Kosong = semua ikut jam laporan. */
    public function kehadiran()
    {
        return $this->hasMany(LaporanKehadiran::class, 'laporan_id');
    }

    /** Waktu tunda / break. Kosong = jam kerja penuh. */
    public function jeda()
    {
        return $this->hasMany(LaporanJeda::class, 'laporan_id');
    }

    /** Tunda milik orang yang jamnya dipasang terapkanJamUntuk(), relatif terhadap jam mulainya. Di memori saja. */
    private array $jedaTerapan = [];

    /** Detik tunda di antara detik ke-$dari dan ke-$sampai sejak jam mulai (setelah terapkanJamUntuk). */
    public function detikJeda(int $dari, int $sampai): int
    {
        return ($sampai - $dari) - \App\Services\JedaLaporan::bersih($dari, $sampai, $this->jedaTerapan);
    }

    /**
     * Ganti jam laporan (di memori saja, tidak disimpan) dengan jam milik $userId,
     * untuk statistik jam kerja/lembur per orang. Gagal = tetap jam laporan.
     */
    public function terapkanJamUntuk($userId): self
    {
        try {
            [$mulai, $selesai] = \App\Services\KehadiranLaporan::jamUntuk($this, $userId);
            $awal = $mulai->getTimestamp();
            $this->jedaTerapan = array_map(fn ($r) => [$r[0] - $awal, $r[1] - $awal], \App\Services\JedaLaporan::rentang($this, $userId, $mulai, $selesai));
            $this->setAttribute('tanggal_kegiatan', $mulai->toDateString());
            $this->setAttribute('jam_mulai', $mulai->format('H:i:s'));
            $this->setAttribute('jam_selesai', $selesai->format('H:i:s'));
            $this->setAttribute('tanggal_selesai', $selesai->toDateString());
        } catch (\Throwable $e) {
            // biarkan jam laporan
        }

        return $this;
    }

    public function reimburse()
    {
        return $this->hasMany(Reimburse::class, 'laporan_id');
    }

    public function tagihan()
    {
        return $this->hasMany(Tagihan::class, 'laporan_id');
    }
    public function penagihan() {
        return $this->belongsTo(Penagihan::class, 'penagihan_id', 'id');
    }

    /** Mitra tidak terdaftar (laporan mitra tanpa customer Billing). */
    public function mitraLuar()
    {
        return $this->belongsTo(MitraLuar::class, 'mitra_luar_id');
    }

    /** Laporan mitra untuk mitra tidak terdaftar: tagihannya terbit per laporan, tidak ikut penagihan bulanan. */
    public function isMitraLuar(): bool
    {
        return ! $this->customer_id && (bool) $this->mitra_luar_id;
    }

    /** Laporan yang punya tagihan: mitra terdaftar (customer Billing) atau mitra tidak terdaftar. */
    public function ditagihkan(): bool
    {
        return (bool) $this->customer_id || $this->isMitraLuar();
    }

    /**
     * Jenis pekerjaan tanpa membedakan mitra: laporan biasa dari jenis_kegiatan, laporan mitra dari jenis_pekerjaan_mitra.
     * "kosong" = laporan mitra yang jenisnya belum diisi.
     */
    public function scopeJenisPekerjaan($query, string $jenis)
    {
        $adaKolom = self::adaKolomJenisMitra(); // false sebelum migrate: hanya laporan biasa
        if ($jenis === 'kosong') {
            return $query->where('jenis_kegiatan', 'mitra')->when($adaKolom, fn ($q) => $q->whereNull('jenis_pekerjaan_mitra'));
        }

        return $query->where(fn ($q) => $q->where('jenis_kegiatan', $jenis)
            ->when($adaKolom, fn ($w) => $w->orWhere('jenis_pekerjaan_mitra', $jenis)));
    }

    /** Kelompok antrean approval: laporan mitra (jenis mitra atau punya tagihan mitra) dan laporan biasa (selain itu). */
    public function scopeKelompokMitra($query, bool $mitra = true)
    {
        $kolom = array_merge(['customer_id'], self::adaKolomMitraLuar() ? ['mitra_luar_id'] : []);
        if ($mitra) {
            return $query->where(function ($q) use ($kolom) {
                $q->where('jenis_kegiatan', 'mitra');
                foreach ($kolom as $k) {
                    $q->orWhere($k, '>', 0);
                }
            });
        }
        $query->where(fn ($q) => $q->whereNull('jenis_kegiatan')->orWhere('jenis_kegiatan', '!=', 'mitra'));
        foreach ($kolom as $k) {
            $query->where(fn ($q) => $q->whereNull($k)->orWhere($k, 0));
        }

        return $query;
    }

    /** Laporan lain milik pelanggan yang sama (customer Billing atau mitra tidak terdaftar), dipakai cek transport harian. */
    public function scopeSamaPelanggan($query, self $laporan)
    {
        return $laporan->isMitraLuar()
            ? $query->where('mitra_luar_id', $laporan->mitra_luar_id)
            : $query->where('customer_id', $laporan->customer_id);
    }

    public function teknisi()
    {
        return $this->hasMany(Teknisi::class, 'laporan_id');
    }

    public function komentar()
    {
        return $this->hasMany(ChatLaporan::class, 'laporan_id');
    }
    public function chatLaporans()
    {
        return $this->hasMany(ChatLaporan::class, 'laporan_id');
    }
    public function kendaraan()
    {
        return $this->belongsTo(Kendaraan::class);
    }
    protected static function boot()
    {
        parent::boot();

        // Event saat laporan dihapus
        static::deleting(function ($laporan) {
            // Hapus semua foto yang terkait dengan laporan ini
            foreach ($laporan->galeri as $foto) {
                // Hapus file gambar dari storage
                Storage::disk('public')->delete($foto->file_path);

                // Hapus data foto dari database
                $foto->delete();
            }
        });
    }
}

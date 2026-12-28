<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Work order (tiket pekerjaan teknisi). Versi sederhana: lihat docs/RANCANGAN-FSM.md bagian 1a. */
class WorkOrder extends Model
{
    protected $table = 'work_order';

    protected $guarded = ['id'];

    protected $casts = [
        'jadwal' => 'datetime',
        'jadwal_awal' => 'datetime',
        'jadwal_ulang' => 'integer',
        'mulai_at' => 'datetime',
        'selesai_at' => 'datetime',
        'jumlah_pelanggan_desa' => 'integer',
        'terdampak' => 'integer',
        'massal' => 'boolean',
        'urgen' => 'boolean',
        'diutamakan' => 'boolean',
        'rating_maks' => 'integer',
        'nilai_blok' => 'integer',
        'rating_ringkas' => 'array',
        'saran_at' => 'datetime',
        'antre_at' => 'datetime',
        'diambil_at' => 'datetime',
        'pengingat_at' => 'datetime',
        'pengingat_jeda_sampai' => 'datetime',
        'tutup_otomatis_at' => 'datetime',
        'pengajuan_diputus_at' => 'datetime',
    ];

    /** Alasan tutup otomatis (TutupOtomatis). */
    public const TUTUP_OTOMATIS = [
        'kerja' => 'Sedang dikerjakan terlalu lama',
        'tunda' => 'Tertunda terlalu lama',
        'baru' => 'Belum diambil terlalu lama',
    ];

    public const STATUS = [
        'baru' => 'Belum diambil',
        'ditugaskan' => 'Sudah diambil',
        'dikerjakan' => 'Sedang dikerjakan',
        'tertunda' => 'Tertunda',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan',
    ];

    public const WARNA = [
        'baru' => 'bg-label-danger',
        'ditugaskan' => 'bg-label-info',
        'dikerjakan' => 'bg-label-primary',
        'tertunda' => 'bg-label-warning',
        'selesai' => 'bg-label-success',
        'dibatalkan' => 'bg-label-dark',
    ];

    public const PRIORITAS = [
        'rendah' => 'Rendah',
        'normal' => 'Normal',
        'tinggi' => 'Tinggi',
        'darurat' => 'Darurat',
    ];

    public const CAKUPAN = [
        'pelanggan' => 'Pelanggan (satu atau lebih)',
        'desa' => 'Satu desa / blok (gangguan massal)',
        'tanpa' => 'Tanpa pelanggan',
    ];

    /** Status yang masih berjalan (belum selesai / batal). */
    public const AKTIF = ['baru', 'ditugaskan', 'dikerjakan', 'tertunda'];

    public function jenis()
    {
        return $this->belongsTo(JenisPekerjaan::class, 'jenis_pekerjaan_id');
    }

    public function pelanggan()
    {
        return $this->hasMany(WorkOrderPelanggan::class, 'work_order_id')->orderBy('id');
    }

    public function penugasan()
    {
        return $this->hasMany(WorkOrderTeknisi::class, 'work_order_id')->orderByDesc('utama')->orderBy('id');
    }

    public function jadwalUlang()
    {
        return $this->hasMany(WorkOrderJadwalUlang::class, 'work_order_id')->orderBy('id');
    }

    public function log()
    {
        return $this->hasMany(WorkOrderLog::class, 'work_order_id')->orderBy('id');
    }

    public function tiket()
    {
        return $this->hasMany(Tiket::class, 'work_order_id')->orderBy('id');
    }

    public function laporan()
    {
        return $this->belongsTo(LaporanKerja::class, 'laporan_kerja_id');
    }

    public function scopeUntukTeknisi($q, $userId)
    {
        return $q->whereHas('penugasan', fn ($p) => $p->where('user_id', $userId));
    }

    public function ditugaskanKe($userId): bool
    {
        return $this->penugasan->contains('user_id', (int) $userId);
    }

    /** Ringkasan sasaran pekerjaan untuk daftar & notifikasi. */
    public function sasaran(): string
    {
        if ($this->cakupan === 'desa') {
            return 'Desa ' . $this->desa . ($this->jumlah_pelanggan_desa ? ' (±' . $this->jumlah_pelanggan_desa . ' pelanggan)' : '');
        }
        $daftar = $this->relationLoaded('pelanggan') ? $this->pelanggan : $this->pelanggan()->get();
        if ($daftar->isEmpty()) {
            return 'Tanpa pelanggan';
        }
        $nama = ($daftar->first()->snapshot['nama'] ?? '-') . (($alias = $daftar->first()->alias()) ? ' (' . $alias . ')' : '');

        return $daftar->count() > 1 ? $nama . ' + ' . ($daftar->count() - 1) . ' pelanggan lain' : $nama;
    }

    /** Alamat tampil: alamat WO, atau alamat pelanggan pertama, atau desa. */
    public function alamatTampil(): string
    {
        if ($this->alamat) {
            return $this->alamat;
        }
        if ($this->cakupan === 'desa') {
            return 'Desa ' . $this->desa;
        }
        $p = ($this->relationLoaded('pelanggan') ? $this->pelanggan : $this->pelanggan()->get())->first();

        return $p ? self::alamatPelanggan($p->snapshot) : '-';
    }

    /** "alamat, desa" dari snapshot pelanggan; kosong bila keduanya tidak ada. */
    public static function alamatPelanggan(?array $snapshot): string
    {
        return trim(($snapshot['alamat'] ?? '') . (! empty($snapshot['desa']) ? ', ' . $snapshot['desa'] : ''), ', ');
    }

    /** Alamat yang diikuti WO bila kolom alamatnya kosong (pelanggan pertama / desa); null = tidak ada. */
    public function alamatBawaan(): ?string
    {
        $tanpaIsian = clone $this;
        $tanpaIsian->alamat = null;

        return $tanpaIsian->alamatLaporan();
    }

    /** Alamat untuk laporan kerja dari WO ini; null bila WO tidak punya alamat (teknisi mengisi sendiri). */
    public function alamatLaporan(): ?string
    {
        $alamat = trim($this->alamatTampil());

        return in_array($alamat, ['', '-', 'Desa'], true) ? null : $alamat;
    }

    public function adaManual(): bool
    {
        return ($this->relationLoaded('pelanggan') ? $this->pelanggan : $this->pelanggan()->get())->contains('manual', true);
    }

    public function terlambat(): bool
    {
        return $this->jadwal && in_array($this->status, ['baru', 'ditugaskan'], true) && $this->jadwal->lt(now()->subHour());
    }

    public function badgeStatus(): string
    {
        return '<span class="badge ' . (self::WARNA[$this->status] ?? 'bg-label-secondary') . '">' . e(self::STATUS[$this->status] ?? $this->status) . '</span>';
    }

    /** Lencana prioritas: URGEN, gangguan massal, diutamakan, saran menunggu, rating tertinggi. */
    public function badgePrioritas(): string
    {
        $b = [];
        if ($this->urgen) {
            $b[] = '<span class="badge bg-danger" title="Terdampak ≥ ' . (int) config('fsm.ambang_urgen', 20) . ' pelanggan">🚨 URGEN</span>';
        }
        if ($this->massal) {
            $b[] = '<span class="badge bg-label-danger">Massal' . ($this->terdampak ? ' ±' . (int) $this->terdampak : '') . '</span>';
        }
        if ($this->diutamakan && ! $this->massal) {
            $b[] = '<span class="badge bg-warning text-dark">Diutamakan</span>';
        }
        if ($this->saran_prioritas === 'menunggu' && in_array($this->status, self::AKTIF, true)) {
            $b[] = '<span class="badge bg-label-warning" title="' . e($this->saran_alasan) . '">Saran prioritas</span>';
        }
        if ($this->rating_maks) {
            $tinggi = $this->rating_maks >= (int) config('fsm.rating_tinggi', 8);
            $b[] = '<span class="badge ' . ($tinggi ? 'bg-label-warning' : 'bg-label-secondary') . '" title="Rating pelanggan tertinggi (Billing)">★ ' . (int) $this->rating_maks . '</span>';
        }

        return implode(' ', $b);
    }
}

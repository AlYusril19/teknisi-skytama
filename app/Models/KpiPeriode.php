<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** Satu periode KPI (bulan). draf = boleh dihitung ulang / dikoreksi; terkunci = final untuk gaji. */
class KpiPeriode extends Model
{
    protected $table = 'kpi_periode';

    protected $guarded = ['id'];

    protected $casts = [
        'pengaturan' => 'array',
        'rupiah_per_poin' => 'integer',
        'dihitung_at' => 'datetime',
        'dikunci_at' => 'datetime',
    ];

    public function nilai()
    {
        return $this->hasMany(KpiNilai::class, 'kpi_periode_id')->orderByDesc('nilai_akhir')->orderBy('nama');
    }

    public function terkunci(): bool
    {
        return $this->status === 'terkunci';
    }

    public function label(): string
    {
        return Carbon::createFromFormat('Y-m-d', $this->periode . '-01')->locale('id')->translatedFormat('F Y');
    }

    public function badgeStatus(): string
    {
        return $this->terkunci()
            ? '<span class="badge bg-label-success"><i class="bx bx-lock-alt"></i> Terkunci</span>'
            : '<span class="badge bg-label-warning">Draf</span>';
    }
}

@extends('layouts.app_sneat_admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">KPI</h4>
        <p class="text-muted mb-0">Insentif KPI per bulan: dihitung sebagai draf, diperiksa & dikoreksi admin, lalu dikunci sebagai nilai final untuk gaji.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('kpi-skema.index') }}" class="btn btn-outline-primary btn-sm"><i class="bx bx-sitemap me-1"></i> Skema KPI</a>
        <a href="{{ route('kpi.pengaturan') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-cog me-1"></i> Pengaturan KPI</a>
    </div>
</div>

@if ($rupiah <= 0)
    <div class="alert alert-info">Rupiah per poin masih <strong>0</strong>: nilai KPI tetap dihitung sebagai rapor, tetapi insentifnya Rp 0. Atur di <a href="{{ route('kpi.pengaturan') }}">Pengaturan KPI</a>.</div>
@endif

<div class="card mb-4">
    <div class="card-body">
        <form method="POST" action="{{ route('kpi.hitung') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-sm-4 col-md-3">
                <label class="form-label" for="periode">Periode</label>
                <input type="month" class="form-control" id="periode" name="periode" value="{{ old('periode', $usulan) }}" max="{{ now()->format('Y-m') }}" @if ($mulai) min="{{ $mulai }}" @endif required>
            </div>
            <div class="col-auto">
                <button class="btn btn-primary"><i class="bx bx-calculator me-1"></i> Hitung / hitung ulang draf</button>
            </div>
            <div class="col-12 small text-muted">
                Periode yang sudah dikunci tidak bisa dihitung ulang. Koreksi admin pada draf tetap dipertahankan saat dihitung ulang.
                @if ($mulai) KPI berlaku mulai {{ $mulai }}. @endif
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Periode</th><th>Status</th><th>Teknisi</th><th class="text-end">Total insentif</th><th>Dihitung</th><th></th></tr></thead>
            <tbody>
                @forelse ($periode as $kp)
                    <tr>
                        <td class="fw-semibold">{{ $kp->label() }}</td>
                        <td>{!! $kp->badgeStatus() !!}</td>
                        <td>{{ $kp->nilai_count }}</td>
                        <td class="text-end">Rp {{ number_format((int) $kp->nilai_sum_insentif, 0, ',', '.') }}</td>
                        <td class="small text-muted">{{ $kp->dihitung_at?->format('d-m-Y H:i') }}</td>
                        <td><a href="{{ route('kpi.show', $kp->id) }}" class="btn btn-sm btn-outline-primary">Buka</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted">Belum ada periode yang dihitung.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body py-2">{{ $periode->links('pagination::bootstrap-5') }}</div>
</div>
@endsection

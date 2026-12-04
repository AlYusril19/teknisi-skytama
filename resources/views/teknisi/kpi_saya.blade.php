@extends($admin ? 'layouts.app_sneat_admin' : 'layouts.app_sneat')

@section('content')
<h4 class="fw-bold mb-1">KPI Saya</h4>
<p class="text-muted mb-4">Nilai kinerja per bulan. Selama masih <strong>draf</strong>, nilai bisa berubah dan bisa didiskusikan dengan admin; setelah <strong>terkunci</strong> nilai & insentif sudah final.</p>

@if ($daftar->isEmpty())
    <div class="card"><div class="card-body text-muted">Belum ada nilai KPI. Nilai muncul setelah admin menghitung KPI bulanan.</div></div>
@else
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach ($daftar as $d)
            <a href="{{ route($admin ? 'kpi-saya-admin.index' : 'kpi-saya.index', ['id' => $d->id]) }}" class="btn btn-sm {{ $n && $n->id === $d->id ? 'btn-primary' : 'btn-outline-primary' }}">
                {{ $d->periode->label() }} · {{ $d->nilai_akhir }}
            </a>
        @endforeach
    </div>

    <div class="card">
        <h5 class="card-header d-flex justify-content-between flex-wrap gap-2">
            <span>{{ $n->periode->label() }} {!! $n->periode->badgeStatus() !!}</span>
            <span>Nilai <strong>{{ $n->nilai_akhir }}</strong>
                @if ($n->periode->rupiah_per_poin > 0) · insentif <strong>Rp {{ number_format($n->insentif, 0, ',', '.') }}</strong>@endif
            </span>
        </h5>
        <div class="card-body">
            @if ($n->koreksi !== null)
                <div class="alert alert-warning small">Nilai dikoreksi admin dari {{ $n->nilai_sistem }} menjadi {{ $n->koreksi }}. Alasan: {{ $n->koreksi_alasan }}</div>
            @endif
            @include('admin.kpi.partials.rincian', ['n' => $n, 'p' => $n->periode->pengaturan ?? []])
        </div>
    </div>
@endif
@endsection

@extends('layouts.app_sneat_admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Tiket Pelanggan</h4>
        <p class="text-muted mb-0">Keluhan pelanggan. Centang beberapa tiket lalu buat satu work order untuk gangguan massal.</p>
    </div>
    <a href="{{ route('tiket.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1"></i> Catat tiket</a>
</div>

@if ($desaRamai->isNotEmpty())
    <div class="alert alert-warning">
        <i class="bx bx-error me-1"></i> Kemungkinan gangguan massal:
        @foreach ($desaRamai as $d)
            <a href="{{ route('tiket.index', ['status' => 'terbuka', 'desa' => $d->desa]) }}" class="badge bg-warning text-dark me-1">{{ $d->desa }} ({{ $d->n }} tiket)</a>
        @endforeach
    </div>
@endif

<ul class="nav nav-pills mb-3 flex-wrap gap-1">
    @php $tab = ['aktif' => 'Aktif'] + \App\Models\Tiket::STATUS + ['semua' => 'Semua']; @endphp
    @foreach ($tab as $k => $v)
        @php
            $n = $k === 'aktif' ? ($jumlah['terbuka'] ?? 0) + ($jumlah['diproses'] ?? 0) : ($k === 'semua' ? $jumlah->sum() : ($jumlah[$k] ?? 0));
        @endphp
        <li class="nav-item">
            <a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('tiket.index', ['status' => $k, 'q' => $q ?: null]) }}">{{ $v }} <span class="badge bg-label-secondary ms-1">{{ $n }}</span></a>
        </li>
    @endforeach
</ul>

<div class="card">
    <div class="card-body pb-0">
        <form method="GET" class="row g-2">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="col-md-6">
                <input type="search" name="q" class="form-control" value="{{ $q }}" placeholder="cari nomor, nama / kode pelanggan, desa, keluhan">
            </div>
            <div class="col-md-3">
                <select name="urut" class="form-select" onchange="this.form.submit()">
                    <option value="">Urut: terbaru</option>
                    <option value="rating" {{ request('urut') === 'rating' ? 'selected' : '' }}>Urut: rating pelanggan tertinggi</option>
                </select>
            </div>
            @if (request('desa'))
                <input type="hidden" name="desa" value="{{ request('desa') }}">
                <div class="col-auto align-self-center">Desa: <strong>{{ request('desa') }}</strong> <a href="{{ route('tiket.index', ['status' => $status, 'q' => $q ?: null]) }}" class="small">hapus filter</a></div>
            @endif
            <div class="col-auto"><button class="btn btn-outline-primary">Cari</button></div>
        </form>
    </div>

    <form method="GET" action="{{ punyaIzin('work_order') ? route('work-order.create') : '#' }}" id="formBuatWo">
        <div class="table-responsive mt-3">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        @if (punyaIzin('work_order'))<th style="width: 1%"></th>@endif
                        <th>Tiket</th>
                        <th>Pelanggan</th>
                        <th>Keluhan</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tiket as $t)
                        <tr>
                            @if (punyaIzin('work_order'))
                                <td>@if ($t->status === 'terbuka')<input type="checkbox" class="form-check-input cek-tiket" name="tiket[]" value="{{ $t->id }}">@endif</td>
                            @endif
                            <td class="text-nowrap">
                                <a href="{{ route('tiket.show', $t->id) }}" class="fw-semibold">{{ $t->nomor }}</a>
                                <div class="small text-muted">{{ $t->created_at?->format('d-m H:i') }} · {{ \App\Models\Tiket::KANAL[$t->kanal] ?? $t->kanal }}</div>
                            </td>
                            <td>
                                {{ $t->namaPelanggan() }} {!! $t->badgeRating() !!}
                                @if ($t->pelanggan_manual)<span class="badge bg-label-warning">manual</span>@endif
                                <div class="small text-muted">{{ $t->pelanggan['kode'] ?? '' }} {{ $t->desa }}</div>
                            </td>
                            <td>
                                <span class="badge bg-label-info">{{ \App\Models\Tiket::KATEGORI[$t->kategori] ?? $t->kategori }}</span>
                                <div class="small">{{ \Illuminate\Support\Str::limit($t->keluhan, 80) }}</div>
                            </td>
                            <td class="text-nowrap">
                                {!! $t->badgeStatus() !!}
                                @if ($t->workOrder)<div class="small text-muted">{{ $t->workOrder->nomor }}</div>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada tiket.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if (punyaIzin('work_order'))
            <div class="card-body border-top d-flex align-items-center gap-2 flex-wrap">
                <button class="btn btn-primary btn-sm" id="tombolBuatWo" disabled><i class="bx bx-task me-1"></i> Buat work order dari tiket terpilih (<span id="nTiket">0</span>)</button>
                <span class="small text-muted">Pelanggan dari tiket ikut masuk ke work order.</span>
            </div>
        @endif
    </form>
    @if ($tiket->hasPages())
        <div class="card-body pt-0">{{ $tiket->links('pagination::bootstrap-5') }}</div>
    @endif
</div>

<script>
document.querySelectorAll('.cek-tiket').forEach((c) => c.addEventListener('change', () => {
    const n = document.querySelectorAll('.cek-tiket:checked').length;
    document.getElementById('nTiket').textContent = n;
    document.getElementById('tombolBuatWo').disabled = n === 0;
}));
</script>
@endsection

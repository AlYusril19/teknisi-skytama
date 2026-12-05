@extends('layouts.app_sneat_admin')

@section('content')
@php $label = \App\Http\Controllers\PelangganBillingController::STATUS; @endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">{{ $p['name'] ?? $kode }}</h4>
        <p class="text-muted mb-0">{{ $p['customer_code'] ?? $kode }} · data langsung dari Billing</p>
    </div>
    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('pelanggan-billing.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i> Kembali</a>
</div>

@if ($galat)
    <div class="alert alert-danger"><i class="bx bx-error-circle me-1"></i>{{ $galat }}</div>
@endif

{{-- C3: tab Data Billing (tidak berubah) + tab Riwayat dari data lokal. Billing mati: hanya Riwayat. --}}
<ul class="nav nav-tabs mb-3" role="tablist">
    @if ($p)
        <li class="nav-item"><button type="button" class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabBilling" role="tab">Data Billing</button></li>
    @endif
    <li class="nav-item"><button type="button" class="nav-link {{ $p ? '' : 'active' }}" data-bs-toggle="tab" data-bs-target="#tabRiwayat" role="tab" id="tombolRiwayat">Riwayat <span class="badge bg-label-primary">{{ $riwayat->count() }}</span></button></li>
</ul>
<div class="tab-content p-0 bg-transparent shadow-none">
@if ($p)
<div class="tab-pane fade show active" id="tabBilling" role="tabpanel">
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <h5 class="card-header">Data pelanggan</h5>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Nama</dt><dd class="col-sm-8">{{ $p['name'] ?? '-' }}</dd>
                    @if (! empty($p['alias']))<dt class="col-sm-4">Alias</dt><dd class="col-sm-8">{{ $p['alias'] }}</dd>@endif
                    @if (! empty($p['company']))<dt class="col-sm-4">Perusahaan</dt><dd class="col-sm-8">{{ $p['company'] }}</dd>@endif
                    <dt class="col-sm-4">No. HP</dt><dd class="col-sm-8">{{ $p['phone'] ?? '-' }}</dd>
                    <dt class="col-sm-4">Desa</dt><dd class="col-sm-8">{{ $p['village'] ?? '-' }}</dd>
                    <dt class="col-sm-4">Alamat</dt><dd class="col-sm-8">{{ $p['address'] ?? '-' }}</dd>
                    <dt class="col-sm-4">Lokasi pasang</dt><dd class="col-sm-8">{{ $p['installation_location'] ?? '-' }}</dd>
                    <dt class="col-sm-4">Tgl pasang</dt><dd class="col-sm-8">{{ $p['installation_date'] ?? '-' }}</dd>
                    <dt class="col-sm-4">Koordinat</dt>
                    <dd class="col-sm-8">
                        @if (! empty($p['latitude']) && ! empty($p['longitude']))
                            {{ $p['latitude'] }}, {{ $p['longitude'] }}
                        @else
                            <span class="text-muted">belum ada</span>
                        @endif
                        @if (preg_match('#^https?://#i', (string) ($p['google_maps_url'] ?? '')))
                            · <a href="{{ $p['google_maps_url'] }}" target="_blank" rel="noopener noreferrer">buka peta</a>
                        @endif
                    </dd>
                    <dt class="col-sm-4">Status</dt>
                    <dd class="col-sm-8">
                        <span class="badge {{ ($p['status'] ?? '') === 'active' ? 'bg-label-success' : 'bg-label-secondary' }}">{{ $label[$p['status'] ?? ''] ?? ($p['status'] ?? '-') }}</span>
                        @if (! empty($p['is_archived']))<span class="badge bg-label-dark">diarsipkan</span>@endif
                    </dd>
                    @if (! empty($p['notes']))<dt class="col-sm-4">Catatan</dt><dd class="col-sm-8 small">{{ $p['notes'] }}</dd>@endif
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <h5 class="card-header">Layanan</h5>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>No. layanan</th><th>Paket</th><th>Aktivasi</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse ($p['services'] ?? [] as $s)
                            <tr>
                                <td>{{ $s['service_number'] ?? '-' }}</td>
                                <td>
                                    {{ $s['package']['name'] ?? '-' }}
                                    @if (! empty($s['package']['download_speed']))
                                        <div class="small text-muted">{{ $s['package']['download_speed'] }} / {{ $s['package']['upload_speed'] ?? '-' }}</div>
                                    @endif
                                </td>
                                <td>{{ $s['activation_date'] ?? '-' }}</td>
                                <td><span class="badge {{ ($s['status'] ?? '') === 'active' ? 'bg-label-success' : 'bg-label-secondary' }}">{{ $s['status'] ?? '-' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted text-center py-4">Belum ada layanan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-body small text-muted">
                Riwayat tiket, work order, laporan kerja, dan gangguan pelanggan ini ada di tab <strong>Riwayat</strong>.
            </div>
        </div>
    </div>
</div>
</div>
@endif
<div class="tab-pane fade {{ $p ? '' : 'show active' }}" id="tabRiwayat" role="tabpanel">
    @include('admin.fsm.partials.riwayat_pelanggan', ['riwayat' => $riwayat])
</div>
</div>
@endsection

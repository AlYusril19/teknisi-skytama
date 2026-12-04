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

@if ($p)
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
                Riwayat pekerjaan, data teknis, dan perangkat pelanggan ini akan tampil di sini setelah modul Work Order (Fase 1–2) aktif.
            </div>
        </div>
    </div>
</div>
@endif
@endsection

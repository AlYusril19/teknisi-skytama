@extends('layouts.app_sneat_admin')

@section('content')
@php $label = \App\Http\Controllers\PelangganBillingController::STATUS; @endphp
<div class="mb-4">
    <h4 class="fw-bold mb-1">Pelanggan Billing</h4>
    <p class="text-muted mb-0">Data dibaca langsung dari Billing (tidak disalin ke web teknisi). Semua pelanggan ditampilkan per halaman; saring dengan nama, alias, kode pelanggan, nomor HP, atau status.</p>
</div>

@if (! $siap)
    <div class="alert alert-warning">
        Koneksi API Billing belum diatur. Isi <code>BILLING_API_URL</code> dan <code>BILLING_API_KEY</code> di file <code>.env</code>, lalu jalankan <code>php artisan config:clear</code>.
    </div>
@endif
@if ($galat)
    <div class="alert alert-danger"><i class="bx bx-error-circle me-1"></i>{{ $galat }}</div>
@endif

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label class="form-label" for="q">Cari pelanggan</label>
                <input type="search" class="form-control" id="q" name="q" value="{{ $q }}" maxlength="100" placeholder="nama, alias, CUS000012, atau 0812...">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">Semua</option>
                    @foreach ($label as $k => $v)
                        <option value="{{ $k }}" {{ $status === $k ? 'selected' : '' }}>{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary w-100" {{ $siap ? '' : 'disabled' }}><i class="bx bx-search me-1"></i> Saring</button>
            </div>
        </form>
    </div>
</div>

@if ($hasil)
    @php $meta = $hasil['meta']; @endphp
    <div class="card">
        <h5 class="card-header">{{ $q !== '' || $status ? 'Hasil' : 'Semua pelanggan' }} <span class="badge bg-label-primary ms-1">{{ $meta['total'] ?? count($hasil['data']) }}</span></h5>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama</th>
                        <th>No. HP</th>
                        <th>Desa / alamat</th>
                        <th>Layanan</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($hasil['data'] as $p)
                        @php $layanan = collect($p['services'] ?? []); $aktif = $layanan->firstWhere('status', 'active') ?? $layanan->first(); @endphp
                        <tr>
                            <td class="text-nowrap"><a href="{{ route('pelanggan-billing.show', $p['customer_code'] ?? $p['id']) }}">{{ $p['customer_code'] ?? '#' . $p['id'] }}</a></td>
                            <td>
                                {{ $p['name'] ?? '-' }}
                                @if (! empty($p['alias']) && $p['alias'] !== ($p['name'] ?? null))
                                    <div class="small text-muted">{{ $p['alias'] }}</div>
                                @endif
                            </td>
                            <td class="text-nowrap">{{ $p['phone'] ?? '-' }}</td>
                            <td class="small">
                                {{ $p['village'] ?? '' }}
                                <div class="text-muted">{{ \Illuminate\Support\Str::limit($p['address'] ?? '', 60) }}</div>
                            </td>
                            <td class="small">
                                @if ($aktif)
                                    {{ $aktif['package']['name'] ?? '-' }}
                                    <div class="text-muted">{{ $aktif['service_number'] ?? '' }} · {{ $aktif['status'] ?? '' }}</div>
                                @else
                                    <span class="text-muted">belum ada</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ ($p['status'] ?? '') === 'active' ? 'bg-label-success' : (($p['status'] ?? '') === 'prospect' ? 'bg-label-info' : 'bg-label-secondary') }}">{{ $label[$p['status'] ?? ''] ?? ($p['status'] ?? '-') }}</span>
                                @if (! empty($p['is_archived']))
                                    <span class="badge bg-label-dark">arsip</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">Tidak ada pelanggan yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if (($meta['last_page'] ?? 1) > 1)
            @php $hal = (int) ($meta['current_page'] ?? 1); $akhir = (int) $meta['last_page']; @endphp
            @php
                // nomor halaman: 1, ..., sekitar halaman aktif, ..., terakhir
                $nomor = collect([1, $akhir])->merge(range(max(1, $hal - 2), min($akhir, $hal + 2)))->unique()->sort()->values();
            @endphp
            <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="small text-muted">Halaman {{ $hal }} dari {{ $akhir }}</span>
                <nav aria-label="Halaman pelanggan">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item {{ $hal <= 1 ? 'disabled' : '' }}"><a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $hal - 1]) }}">‹</a></li>
                        @foreach ($nomor as $i => $n)
                            @if ($i > 0 && $n - $nomor[$i - 1] > 1)
                                <li class="page-item disabled"><span class="page-link">…</span></li>
                            @endif
                            <li class="page-item {{ $n === $hal ? 'active' : '' }}"><a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $n]) }}">{{ $n }}</a></li>
                        @endforeach
                        <li class="page-item {{ $hal >= $akhir ? 'disabled' : '' }}"><a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $hal + 1]) }}">›</a></li>
                    </ul>
                </nav>
            </div>
        @endif
    </div>
@endif
@endsection

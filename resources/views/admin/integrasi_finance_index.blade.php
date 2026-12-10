@extends('layouts.app_sneat_admin')

@section('content')
{{-- Token API finance v1 (integrasi finance tahap 5), khusus superadmin --}}
<h4 class="fw-bold mb-1">Integrasi Finance</h4>
<p class="text-muted mb-4">
    Token untuk web finance menarik data tagihan, uang masuk, dan uang keluar lewat API <code>/api/finance/v1</code> (hanya baca).
    Token ditampilkan sekali saat dibuat dan bisa dicabut kapan saja. Panduan untuk tim finance ada di <code>docs/API-FINANCE-V1.md</code>.
</p>

@if (session('token_baru'))
    <div class="alert alert-warning">
        <div class="fw-semibold mb-1"><i class="bx bx-key"></i> Token baru: salin sekarang, tidak akan ditampilkan lagi.</div>
        <div class="input-group">
            <input type="text" class="form-control font-monospace" id="token-baru" value="{{ session('token_baru') }}" readonly>
            <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('token-baru').value); this.textContent = 'Tersalin';">Salin</button>
        </div>
        <div class="small mt-1">Kirim ke web finance sebagai header <code>Authorization: Bearer &lt;token&gt;</code>.</div>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <h5 class="card-header">Buat token</h5>
            <div class="card-body">
                <form method="POST" action="{{ route('integrasi-finance.store') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="nama">Nama</label>
                        <input type="text" class="form-control @error('nama') is-invalid @enderror" id="nama" name="nama" maxlength="100" value="{{ old('nama', 'Web Finance') }}" required>
                        @error('nama')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="ip_diizinkan">IP server finance (opsional)</label>
                        <input type="text" class="form-control @error('ip_diizinkan') is-invalid @enderror" id="ip_diizinkan" name="ip_diizinkan" maxlength="500" value="{{ old('ip_diizinkan') }}" placeholder="Mis. 203.0.113.10">
                        @error('ip_diizinkan')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Pisahkan dengan koma. Kosong = semua IP boleh.</div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-key me-1"></i> Buat token</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card mb-4">
            <h5 class="card-header">Token</h5>
            @if ($klien->isEmpty())
                <div class="card-body text-muted">Belum ada token.</div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($klien as $k)
                        @php $t = $k->tokens->first(); @endphp
                        <div class="list-group-item d-flex flex-wrap gap-3 align-items-center py-3 {{ $k->aktif ? '' : 'opacity-50' }}">
                            <div class="flex-grow-1">
                                <div class="fw-semibold">{{ $k->nama }}
                                    <span class="badge {{ $k->aktif ? 'bg-label-success' : 'bg-label-secondary' }}">{{ $k->aktif ? 'Aktif' : 'Dicabut' }}</span>
                                </div>
                                <small class="text-muted d-block">
                                    Dibuat {{ $k->created_at->translatedFormat('d M Y H:i') }}
                                    · IP: {{ $k->ip_diizinkan ?: 'semua' }}
                                    @if ($t) · terakhir dipakai {{ $t->last_used_at ? $t->last_used_at->translatedFormat('d M Y H:i') : 'belum pernah' }}@endif
                                    @if ($k->dicabut_at) · dicabut {{ $k->dicabut_at->translatedFormat('d M Y H:i') }}@endif
                                </small>
                            </div>
                            @if ($k->aktif)
                                <form method="POST" action="{{ route('integrasi-finance.cabut', $k->id) }}" onsubmit="return confirm('Cabut token {{ e($k->nama) }}? Web finance tidak bisa menarik data sampai diberi token baru.');">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-danger"><i class="bx bx-block me-1"></i> Cabut</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="card">
            <h5 class="card-header">Tarikan terakhir</h5>
            @if ($log->isEmpty())
                <div class="card-body text-muted">Belum ada tarikan data.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Waktu</th><th>Token</th><th>Endpoint</th><th class="text-end">Baris</th><th>Status</th><th>IP</th></tr></thead>
                        <tbody>
                            @foreach ($log as $l)
                                <tr>
                                    <td class="text-nowrap">{{ \Carbon\Carbon::parse($l->created_at)->translatedFormat('d M H:i:s') }}</td>
                                    <td>{{ $namaKlien[$l->klien_id] ?? '-' }}</td>
                                    <td><code>{{ $l->endpoint }}</code></td>
                                    <td class="text-end">{{ $l->jumlah_baris }}</td>
                                    <td>{{ $l->status_http }}</td>
                                    <td class="small">{{ $l->ip }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

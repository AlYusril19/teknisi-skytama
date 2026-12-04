@extends('layouts.app_sneat_admin')

@section('content')
<div class="mb-4">
    <h4 class="fw-bold mb-1">Audit Log</h4>
    <p class="text-muted mb-0">Catatan aktivitas penting (siapa, kapan, apa yang berubah). Hanya bisa dibaca; tidak bisa diubah atau dihapus dari web.</p>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="aksi">Aksi</label>
                <select class="form-select" id="aksi" name="aksi">
                    <option value="">Semua</option>
                    @foreach ($daftarAksi as $a)
                        <option value="{{ $a }}" {{ request('aksi') === $a ? 'selected' : '' }}>{{ $a }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="user">User</label>
                <input type="text" class="form-control" id="user" name="user" value="{{ request('user') }}" maxlength="100">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="dari">Dari</label>
                <input type="date" class="form-control" id="dari" name="dari" value="{{ request('dari') }}">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="sampai">Sampai</label>
                <input type="date" class="form-control" id="sampai" name="sampai" value="{{ request('sampai') }}">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="bx bx-filter-alt me-1"></i> Saring</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>User</th>
                    <th>Aksi</th>
                    <th>Keterangan</th>
                    <th>Perubahan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($log as $l)
                    <tr>
                        <td class="text-nowrap small">{{ $l->created_at?->format('d-m-Y H:i:s') }}</td>
                        <td class="small">{{ $l->user_nama ?? ('#' . $l->user_id) }}<div class="text-muted">{{ $l->ip }}</div></td>
                        <td><span class="badge bg-label-primary">{{ $l->aksi }}</span></td>
                        <td class="small">{{ $l->ringkasan }}@if ($l->model)<div class="text-muted">{{ $l->model }} #{{ $l->model_id }}</div>@endif</td>
                        <td class="small" style="max-width: 420px">
                            @foreach (array_unique(array_merge(array_keys($l->sebelum ?? []), array_keys($l->sesudah ?? []))) as $k)
                                @php
                                    $tampil = fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (is_bool($v) ? ($v ? 'ya' : 'tidak') : (string) $v);
                                @endphp
                                <div class="text-break">
                                    <strong>{{ $k }}</strong>:
                                    @if ($l->sebelum !== null && array_key_exists($k, $l->sebelum))<span class="text-danger text-decoration-line-through">{{ \Illuminate\Support\Str::limit($tampil($l->sebelum[$k]), 120) }}</span>@endif
                                    @if ($l->sesudah !== null && array_key_exists($k, $l->sesudah)) → <span class="text-success">{{ \Illuminate\Support\Str::limit($tampil($l->sesudah[$k]), 120) }}</span>@endif
                                </div>
                            @endforeach
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-5">Belum ada catatan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body">{{ $log->links() }}</div>
</div>
@endsection

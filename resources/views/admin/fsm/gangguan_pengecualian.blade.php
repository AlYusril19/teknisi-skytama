@extends('layouts.app_sneat_admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Gangguan Jaringan · Pengecualian</h4>
        <p class="text-muted mb-0">Pelanggan yang sengaja dimatikan atau tidak di rumah sampai tanggal tertentu. Selama berlaku, pemantau tidak mencatat gangguan untuk pelanggan ini
            (tidak memengaruhi KPI). Setelah berakhir / dicabut dan pelanggan masih down, gangguan dicatat ulang.</p>
    </div>
</div>

<ul class="nav nav-pills mb-3">
    @include('admin.fsm.partials.gangguan_tab')
</ul>

<div class="card mb-4">
    <h5 class="card-header">Tambah pengecualian</h5>
    <div class="card-body">
        <form method="POST" action="{{ route('gangguan.pengecualian.store') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-2">
                <label class="form-label small mb-1">Kode pelanggan</label>
                <input type="text" name="customer_code" class="form-control form-control-sm @error('customer_code') is-invalid @enderror" value="{{ old('customer_code') }}" maxlength="30" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Jenis</label>
                <select name="jenis" class="form-select form-select-sm">
                    @foreach (\App\Models\GangguanPengecualian::JENIS as $k => $v)
                        <option value="{{ $k }}" @selected(old('jenis') === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Alasan (wajib)</label>
                <input type="text" name="alasan" class="form-control form-control-sm @error('alasan') is-invalid @enderror" value="{{ old('alasan') }}" maxlength="500" required placeholder="mis. pelanggan mudik, modem dimatikan">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Mulai</label>
                <input type="datetime-local" name="mulai_at" class="form-control form-control-sm" value="{{ old('mulai_at') }}">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Sampai</label>
                <input type="datetime-local" name="sampai_at" class="form-control form-control-sm @error('sampai_at') is-invalid @enderror" value="{{ old('sampai_at') }}">
            </div>
            <div class="col-md-1"><button class="btn btn-primary btn-sm w-100">Simpan</button></div>
            <div class="col-12 small text-muted">Mulai kosong = sekarang. Sampai kosong = berlaku sampai dicabut (paling lama 90 hari bila diisi).</div>
            @if ($errors->any())<div class="col-12 small text-danger">{{ $errors->first() }}</div>@endif
        </form>
    </div>
</div>

<div class="d-flex gap-2 mb-2">
    <a href="{{ route('gangguan.index', ['tab' => 'pengecualian']) }}" class="btn btn-sm {{ $aktif ? 'btn-primary' : 'btn-outline-primary' }}">Masih berlaku</a>
    <a href="{{ route('gangguan.index', ['tab' => 'pengecualian', 'lihat' => 'semua']) }}" class="btn btn-sm {{ $aktif ? 'btn-outline-primary' : 'btn-primary' }}">Semua riwayat</a>
</div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Pelanggan</th><th>Jenis</th><th>Alasan</th><th>Berlaku</th><th>Dibuat</th><th></th></tr></thead>
            <tbody>
                @forelse ($daftar as $p)
                    @php $berlaku = ! $p->dicabut_at && (! $p->sampai_at || $p->sampai_at->isFuture()) && (! $p->mulai_at || $p->mulai_at->isPast()); @endphp
                    <tr>
                        <td>{{ $p->nama ?? '-' }} <div class="small text-muted">{{ $p->customer_code }}</div></td>
                        <td class="small">{{ \App\Models\GangguanPengecualian::JENIS[$p->jenis] ?? $p->jenis }}</td>
                        <td class="small">{{ $p->alasan }}</td>
                        <td class="small">
                            {{ $p->mulai_at?->format('d-m-Y H:i') ?? '-' }} s/d {{ $p->sampai_at?->format('d-m-Y H:i') ?? 'dicabut' }}
                            <div>
                                @if ($p->dicabut_at)<span class="badge bg-label-secondary">dicabut {{ $p->dicabut_at->format('d-m H:i') }}</span>
                                @elseif ($berlaku)<span class="badge bg-label-success">berlaku</span>
                                @elseif ($p->mulai_at && $p->mulai_at->isFuture())<span class="badge bg-label-info">belum mulai</span>
                                @else<span class="badge bg-label-secondary">berakhir</span>@endif
                            </div>
                        </td>
                        <td class="small">{{ $p->dibuat_nama ?? '-' }}<div class="text-muted">{{ $p->created_at?->format('d-m H:i') }}</div></td>
                        <td>
                            @unless ($p->dicabut_at || ($p->sampai_at && $p->sampai_at->isPast()))
                                <form method="POST" action="{{ route('gangguan.pengecualian.cabut', $p->id) }}" onsubmit="return confirm('Cabut pengecualian {{ $p->customer_code }}?')">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-danger">Cabut</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada pengecualian.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $daftar->links('pagination::bootstrap-5') }}</div>
@endsection

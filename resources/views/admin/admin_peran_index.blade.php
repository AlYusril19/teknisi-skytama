@extends('layouts.app_sneat_admin')

@section('content')
@php $daftar = \App\Services\HakAkses::daftarPeran(); @endphp

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Role & Akses</h4>
        <p class="text-muted mb-0">Role di sini hanya berlaku di web teknisi. Role di gudang tidak berubah.</p>
    </div>
    <a href="{{ route('peran.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1"></i> Role baru</a>
</div>

<div class="card mb-4">
    <h5 class="card-header">Daftar role</h5>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Role</th>
                    <th>Portal</th>
                    <th>Akses</th>
                    <th class="text-center">User</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($peran as $p)
                    @php
                        $label = collect(\App\Services\HakAkses::IZIN)->collapse();
                        $izin = $p->kode === 'superadmin' ? ['*'] : ($p->izin ?? []);
                    @endphp
                    <tr>
                        <td>
                            <strong>{{ $p->nama }}</strong>
                            <div class="small text-muted">{{ $p->kode }} @if($p->sistem) · bawaan @endif</div>
                        </td>
                        <td><span class="badge bg-label-info">{{ \App\Services\HakAkses::PORTAL[$p->portal] ?? $p->portal }}</span></td>
                        <td style="max-width: 420px">
                            @if (in_array('*', $izin))
                                <span class="badge bg-label-success">Semua akses + kelola role</span>
                            @elseif ($p->portal !== 'admin')
                                <span class="text-muted small">Halaman {{ $p->portal }}</span>
                                @foreach (array_intersect($izin, \App\Services\HakAkses::izinUntukPortal($p->portal)) as $i)
                                    <span class="badge bg-label-primary mb-1" title="{{ $label[$i] ?? $i }}">+ {{ $i }}</span>
                                @endforeach
                            @elseif (empty($izin))
                                <span class="badge bg-label-secondary">Belum ada akses</span>
                            @else
                                @foreach ($izin as $i)
                                    <span class="badge bg-label-primary mb-1" title="{{ $label[$i] ?? $i }}">{{ $i }}</span>
                                @endforeach
                            @endif
                        </td>
                        <td class="text-center">{{ $jumlahPerPeran[$p->kode] ?? 0 }}</td>
                        <td class="text-end text-nowrap">
                            @if ($p->kode !== 'superadmin')
                                <a href="{{ route('peran.edit', $p->id) }}" class="btn btn-sm btn-icon btn-outline-primary" title="Atur akses"><i class="bx bx-edit"></i></a>
                            @endif
                            @unless ($p->sistem)
                                <form method="POST" action="{{ route('peran.destroy', $p->id) }}" class="d-inline" onsubmit="return confirm('Hapus role {{ $p->nama }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-icon btn-outline-danger" title="Hapus"><i class="bx bx-trash"></i></button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0">Role user</h5>
        <form method="GET" class="d-flex gap-2">
            <input type="search" name="cari" class="form-control form-control-sm" placeholder="Cari nama / email" value="{{ $cari }}">
            @if ($tampilNonaktif)<input type="hidden" name="nonaktif" value="1">@endif
            <button class="btn btn-sm btn-outline-primary">Cari</button>
        </form>
    </div>
    <div class="card-body pb-0">
        <p class="small text-muted mb-2">
            Daftar berisi user yang pernah login ke web ini. Pilih "Ikut gudang" untuk kembali memakai role dari gudang.
            Perubahan langsung berlaku tanpa user perlu login ulang.
            @if ($jumlahNonaktif)
                <br>Akun <strong>nonaktif</strong> di gudang tidak bisa login, jadi tidak ditampilkan ({{ $jumlahNonaktif }} akun).
                <a href="{{ route('peran.index', array_filter(['cari' => $cari, 'nonaktif' => $tampilNonaktif ? null : 1])) }}" data-toggle-nonaktif>{{ $tampilNonaktif ? 'Sembunyikan' : 'Tampilkan' }}</a>
            @endif
        </p>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Role di gudang</th>
                    <th>Role di web ini</th>
                    <th>Login terakhir</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $u)
                    <tr>
                        <td>
                            <strong>{{ $u->name }}</strong>
                            @if ($u->nonaktif)
                                <span class="badge bg-label-danger ms-1">nonaktif</span>
                            @endif
                            <div class="small text-muted">{{ $u->email }}</div>
                        </td>
                        <td><span class="badge bg-label-secondary">{{ $u->role ?? '-' }}</span></td>
                        <td>
                            @if ($u->id == session('user_id'))
                                <span class="badge bg-label-success">{{ $daftar[$u->peran_efektif]['nama'] ?? $u->peran_efektif }}</span>
                                <div class="small text-muted">akun Anda</div>
                            @elseif ($u->nonaktif)
                                <span class="badge bg-label-secondary">{{ $daftar[$u->peran_efektif]['nama'] ?? $u->peran_efektif }}</span>
                                <div class="small text-muted">akun nonaktif, tidak bisa diubah</div>
                            @else
                                <form method="POST" action="{{ route('peran.atur-user', $u->id) }}" class="d-flex gap-2 align-items-center">
                                    @csrf
                                    @method('PUT')
                                    <select name="peran_kode" class="form-select form-select-sm" style="max-width: 220px" onchange="this.form.submit()">
                                        <option value="">Ikut gudang ({{ $daftar[$u->role]['nama'] ?? ($u->role ?? '-') }})</option>
                                        @foreach ($daftar as $kode => $p)
                                            <option value="{{ $kode }}" {{ $u->ditimpa && $u->peran_efektif === $kode ? 'selected' : '' }}>{{ $p['nama'] }}</option>
                                        @endforeach
                                    </select>
                                    @if (! isset($daftar[$u->peran_efektif]))
                                        <span class="badge bg-label-danger" title="Role ini belum terdaftar, user tidak bisa masuk">tanpa akses</span>
                                    @endif
                                </form>
                            @endif
                        </td>
                        <td class="small text-muted">{{ $u->last_login_at ? \Carbon\Carbon::parse($u->last_login_at)->diffForHumans() : '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">Tidak ada user.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

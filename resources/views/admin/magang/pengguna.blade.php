@extends('layouts.app_sneat_admin')

@section('content')
<div class="mb-4">
    <h4 class="fw-bold mb-1">User Magang</h4>
    <p class="text-muted mb-0">Pindahkan anggota magang antara <strong>Magang</strong> (portal teknisi, membuat laporan kerja) dan <strong>Admin magang</strong> (mengelola divisi magang).
        Role pengguna lain tetap hanya bisa diubah superadmin di Peran & Izin.</p>
</div>

<div class="alert alert-info small">
    <i class="bx bx-info-circle"></i> Admin magang baru belum bisa mengelola divisi. Setelah role-nya diubah, ia mengajukan diri di menu <em>Divisi Magang</em>
    lalu disetujui admin Skytama. Menurunkan ke Magang otomatis menutup penunjukannya.
    @if ($sayaAnggota) Admin magang yang sudah disetujui hanya bisa diturunkan admin Skytama. @endif
</div>

<div class="card">
    <h5 class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Anggota divisi magang <span class="badge bg-label-secondary">{{ $anggota->count() }}</span></span>
        @if ($jumlahNonaktif)
            <a class="ms-auto small fw-normal" href="{{ route('magang-user.index', $tampilNonaktif ? [] : ['nonaktif' => 1]) }}">
                {{ $tampilNonaktif ? 'Sembunyikan akun nonaktif' : 'Tampilkan ' . $jumlahNonaktif . ' akun nonaktif' }}</a>
        @endif
    </h5>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama</th><th>Role sekarang</th><th>Penunjukan admin</th><th class="text-end">Ubah role</th></tr></thead>
            <tbody>
            @forelse ($anggota as $u)
                @php
                    $kode = $peran[$u->id] ?? $u->role;
                    $p = $penunjukan[$u->id] ?? null;
                    $kunci = $u->id === $saya || ! $u->isAktif() || ($sayaAnggota && $kode === 'magang_admin' && $p?->status === 'disetujui');
                    $tujuan = $kode === 'magang_admin' ? 'magang' : 'magang_admin';
                @endphp
                <tr>
                    <td>
                        <div class="fw-semibold">{{ $u->name }} @if ($u->id === $saya)<span class="badge bg-label-dark">Anda</span>@endif</div>
                        <div class="small text-muted">{{ $u->email }}</div>
                    </td>
                    <td>
                        {!! $kode === 'magang_admin' ? '<span class="badge bg-label-primary">Admin magang</span>' : '<span class="badge bg-label-info">Magang teknisi</span>' !!}
                        @unless ($u->isAktif())<span class="badge bg-label-secondary">nonaktif</span>@endunless
                    </td>
                    <td class="small">{!! $p ? $p->badge() : '<span class="text-muted">-</span>' !!}</td>
                    <td class="text-end">
                        @if ($kunci)
                            <span class="small text-muted">{{ $u->id === $saya ? 'Role sendiri' : (! $u->isAktif() ? 'Akun nonaktif' : 'Hanya admin Skytama') }}</span>
                        @else
                            <form method="POST" action="{{ route('magang-user.peran', $u->id) }}" class="d-inline"
                                  onsubmit="return confirm('Ubah role {{ e(addslashes($u->name)) }} menjadi {{ $tujuan === 'magang_admin' ? 'Admin magang' : 'Magang teknisi' }}?')">
                                @csrf @method('PUT')
                                <input type="hidden" name="peran_kode" value="{{ $tujuan }}">
                                @if ($tujuan === 'magang_admin')
                                    <button class="btn btn-sm btn-outline-primary"><i class="bx bx-up-arrow-alt"></i> Jadikan admin magang</button>
                                @else
                                    <button class="btn btn-sm btn-outline-secondary"><i class="bx bx-down-arrow-alt"></i> Turunkan ke magang</button>
                                @endif
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-3">Belum ada anggota magang. Pengguna yang mendaftar sebagai magang akan muncul di sini.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

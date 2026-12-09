@extends('layouts.app_sneat_admin')

@section('content')
<div class="mb-4">
    <h4 class="fw-bold mb-1">Divisi Magang</h4>
    <p class="text-muted mb-0">Jadwal kerja, cuti / izin, KPI, dan catatan disiplin anak magang dikelola oleh admin magang, terpisah dari manajemen Skytama.
        Laporan kerja anak magang tetap diperiksa admin Skytama seperti biasa.</p>
</div>

@unless ($boleh)
    <div class="card mb-4">
        <div class="card-body">
            @if ($penunjukan?->status === 'menunggu')
                <h5 class="mb-1">Menunggu persetujuan admin Skytama</h5>
                <p class="text-muted mb-0">Diajukan {{ $penunjukan->updated_at?->format('d-m-Y H:i') }}. Anda akan dikabari lewat notifikasi saat disetujui.</p>
            @else
                @if ($penunjukan && in_array($penunjukan->status, ['ditolak', 'dicabut'], true))
                    <div class="alert alert-warning small">Penunjukan sebelumnya {!! $penunjukan->badge() !!}{{ $penunjukan->catatan_putus ? ': ' . $penunjukan->catatan_putus : '' }}</div>
                @endif
                <h5 class="mb-1">Ajukan diri sebagai admin magang</h5>
                <p class="text-muted">Admin magang bisa mengatur jadwal & cuti sesama magang, menghitung KPI magang, dan memutuskan pengecualian catatan disiplin. Penunjukan perlu disetujui admin Skytama.</p>
                <form method="POST" action="{{ route('divisi-magang.ajukan') }}" class="row g-2">
                    @csrf
                    <div class="col-md-8"><input type="text" name="catatan" class="form-control" maxlength="500" placeholder="Catatan untuk admin Skytama (opsional), mis. ditunjuk koordinator magang periode ini"></div>
                    <div class="col-md-4"><button class="btn btn-primary w-100"><i class="bx bx-send me-1"></i> Ajukan persetujuan</button></div>
                </form>
            @endif
        </div>
    </div>
@else
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <a href="{{ route('magang-jadwal.index') }}" class="card h-100 text-body"><div class="card-body">
                <div class="text-muted small"><i class="bx bx-calendar"></i> Jadwal magang</div>
                <div class="fs-4 fw-semibold">{{ $jadwal->filter()->count() }}/{{ $anggota->count() }}</div><div class="small text-muted">anggota berjadwal</div>
            </div></a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('magang-jadwal.index', ['tab' => 'pengajuan']) }}" class="card h-100 text-body"><div class="card-body">
                <div class="text-muted small"><i class="bx bx-envelope"></i> Pengajuan cuti / izin</div>
                <div class="fs-4 fw-semibold {{ $pengajuan ? 'text-danger' : '' }}">{{ $pengajuan }}</div><div class="small text-muted">menunggu keputusan</div>
            </div></a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('magang-kpi.catatan', ['status' => 'diajukan']) }}" class="card h-100 text-body"><div class="card-body">
                <div class="text-muted small"><i class="bx bx-error-circle"></i> Catatan disiplin</div>
                <div class="fs-4 fw-semibold {{ $diajukan ? 'text-warning' : '' }}">{{ $diajukan }}</div><div class="small text-muted">pengecualian diajukan · {{ $garansi }} garansi bulan ini</div>
            </div></a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ $kpi ? route('magang-kpi.show', $kpi->id) : route('magang-kpi.index') }}" class="card h-100 text-body"><div class="card-body">
                <div class="text-muted small"><i class="bx bx-bar-chart-alt-2"></i> KPI magang</div>
                <div class="fs-5 fw-semibold">{{ $kpi?->label() ?? 'Belum dihitung' }}</div><div class="small">{!! $kpi?->badgeStatus() !!}</div>
            </div></a>
        </div>
    </div>
@endunless

<div class="card">
    <h5 class="card-header">Anggota divisi magang <span class="badge bg-label-secondary">{{ $anggota->count() }}</span>
        <small class="text-muted d-block fw-normal mt-1">Anggota = pengguna ber-role <strong>Magang</strong> (teknisi) atau <strong>Admin magang</strong>. Role diatur superadmin di Peran & Izin{!! \App\Services\DivisiMagang::bolehKelolaUser() ? ', atau di <a href="' . e(route('magang-user.index')) . '">User Magang</a>' : '' !!}.
            Admin magang aktif: {{ $pengelola->pluck('name')->implode(', ') ?: 'belum ada' }}.</small></h5>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>Nama</th><th>Sisi</th>@if ($boleh)<th>Jadwal tetap</th>@endif<th>Akun</th></tr></thead>
            <tbody>
            @forelse ($anggota as $u)
                <tr>
                    <td>{{ $u->name }}</td>
                    <td>{!! ($peran[$u->id] ?? '') === 'magang_admin' ? '<span class="badge bg-label-primary">Admin magang</span>' : '<span class="badge bg-label-info">Magang teknisi</span>' !!}</td>
                    @if ($boleh)<td class="small">{{ $jadwal[$u->id] ?? 'Belum berjadwal (jam kantor bawaan)' }}</td>@endif
                    <td>{!! $u->isAktif() ? '<span class="badge bg-label-success">aktif</span>' : '<span class="badge bg-label-secondary">nonaktif</span>' !!}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-3">Belum ada anggota magang.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

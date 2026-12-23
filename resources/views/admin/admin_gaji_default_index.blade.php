@extends('layouts.app_sneat_admin')

@section('title', 'Gaji Staff')

@section('content')
<div class="mb-3">
    <h4 class="fw-bold mb-1">Gaji Staff</h4>
    <p class="text-muted mb-0">Dasar tarif per jam di tagihan, bukan pembayaran gaji. Gaji milik orangnya dipakai lebih dulu; bila tidak ada, dipakai gaji default role.</p>
</div>

@if ($gudangGagal)
    <div class="alert alert-warning">Gudang tidak bisa dihubungi. Daftar staff di bawah memakai salinan lokal, jadi bisa kurang lengkap.</div>
@endif

@include('admin.partials.pengajuan_gaji')

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <h5 class="card-header">Per orang</h5>
            <div class="table-responsive">
                <table class="table table-stack table-hover align-middle mb-0">
                    <thead><tr><th>Nama</th><th>Sumber</th><th class="text-end">Total gaji</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($listStaff as $data)
                            <tr>
                                <td data-label="Nama"><div>{{ $data['name'] }}@if ($data['role'] === 'magang')<small class="text-primary"> Helper</small>@endif</div></td>
                                <td data-label="Sumber">
                                    @if ($data['status'] === 'custom')
                                        <span class="badge bg-label-primary">Khusus</span>
                                    @elseif ($data['status'] === 'default')
                                        <span class="badge bg-label-secondary">Default role</span>
                                    @else
                                        <span class="badge bg-label-danger">Belum diatur</span>
                                    @endif
                                </td>
                                <td class="text-end" data-label="Total gaji"><div>
                                    {{ formatRupiah($data['gaji']) }}
                                    @if ($data['status'] !== 'kosong' && $data['gaji'] <= 0)
                                        <small class="d-block text-danger">Tarif jasanya jadi Rp 0</small>
                                    @endif
                                </div></td>
                                <td class="text-end ts-aksi"><a href="{{ route('gaji-default.show', $data['id']) }}" class="btn btn-sm btn-outline-primary">Atur</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="ts-full text-center text-muted py-4">Belum ada teknisi atau helper aktif.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($listStaff->contains('status', 'kosong'))
                <div class="card-body border-top small">Laporan yang diikuti orang berstatus <strong>Belum diatur</strong> tidak bisa di-Accept sampai gajinya atau gaji default role-nya diisi.</div>
            @endif
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-4">
            <h5 class="card-header">Default role</h5>
            <div class="table-responsive">
                <table class="table table-stack table-hover align-middle mb-0">
                    <thead><tr><th>Role</th><th class="text-end">Total gaji</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($userRoles as $role => $data)
                            <tr>
                                <td data-label="Role">{{ $role }}</td>
                                <td class="text-end" data-label="Total gaji">{{ $data['aktif'] ? formatRupiah($data['total']) : 'Belum diatur' }}</td>
                                <td class="text-end ts-aksi"><a href="{{ route('gaji-default.show', $role) }}" class="btn btn-sm btn-outline-primary">Atur</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if ($lain->isNotEmpty())
        <div class="card" id="di-luar-daftar">
            <h5 class="card-header">Di luar daftar staff</h5>
            <div class="card-body pt-0 pb-2 small text-muted">Masih punya data gaji, jadi item gajinya belum bisa dihapus. Buka lalu kosongkan bila tidak dipakai lagi.</div>
            <div class="table-responsive">
                <table class="table table-stack table-hover align-middle mb-0">
                    <thead><tr><th>Nama</th><th class="text-end">Total gaji</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($lain as $data)
                            <tr>
                                <td data-label="Nama"><div>{{ $data['nama'] }}<small class="d-block text-muted">{{ $data['sebab'] }}, {{ $data['jumlah'] }} item</small></div></td>
                                <td class="text-end" data-label="Total gaji">{{ formatRupiah($data['total']) }}</td>
                                <td class="text-end ts-aksi"><a href="{{ route('gaji-default.show', $data['kunci']) }}" class="btn btn-sm btn-outline-primary">Atur</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif
    </div>
</div>
@endsection

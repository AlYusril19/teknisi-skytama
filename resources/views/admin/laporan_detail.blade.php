@extends('layouts.app_sneat_admin')

@section('content')
{{-- Detail laporan untuk tautan "Laporan #" (work order, aduan). Modal Riwayat Laporan tetap memakai JSON dari route yang sama. --}}
@php
    $warna = \App\Models\LaporanKerja::WARNA_STATUS[$laporan->status] ?? 'secondary';
    $mulai = $laporan->jam_mulai ? substr($laporan->jam_mulai, 0, 5) : '-';
    $selesai = $laporan->jam_selesai ? substr($laporan->jam_selesai, 0, 5) : '-';
@endphp
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2" data-laporan-detail="{{ $laporan->id }}">
    <div>
        <h4 class="fw-bold mb-1">Laporan #{{ $laporan->id }} <span class="badge bg-label-{{ $warna }} align-middle">{{ $laporan->status }}</span></h4>
        <p class="text-muted mb-0">
            {{ \Carbon\Carbon::parse($laporan->tanggal_kegiatan)->translatedFormat('l, d F Y') }} · {{ $mulai }}–{{ $selesai }}
            · {{ ucfirst($laporan->jenis_kegiatan) }}
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($laporan->status === 'pending' && punyaIzin('laporan.approve'))
            <a href="{{ route('laporan-admin.create') }}" class="btn btn-sm btn-primary"><i class="bx bx-check-square me-1"></i> Buka antrean approval</a>
        @endif
        @if ($workOrder)
            <a href="{{ route('work-order.show', $workOrder->id) }}" class="btn btn-sm btn-outline-secondary">{{ $workOrder->nomor }}</a>
        @endif
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('laporan-admin.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="text-muted text-uppercase small mb-2">Kegiatan</h6>
                <div class="mb-3" style="white-space: pre-line">{{ $laporan->keterangan_kegiatan }}</div>
                <h6 class="text-muted text-uppercase small mb-2">Alamat</h6>
                <p class="mb-3">{{ $laporan->alamat_kegiatan ?: '-' }}</p>

                @if (count($barangKeluarView))
                    <h6 class="text-muted text-uppercase small mb-2">Barang keluar</h6>
                    <ul class="mb-3">
                        @foreach ($barangKeluarView as $b)<li>{{ $b['nama'] }} · x{{ $b['jumlah'] }} {{ $b['satuan'] }}</li>@endforeach
                    </ul>
                @endif
                @if (count($barangKembaliView))
                    <h6 class="text-muted text-uppercase small mb-2">Barang kembali</h6>
                    <ul class="mb-3">
                        @foreach ($barangKembaliView as $b)<li>{{ $b['nama'] }} · x{{ $b['jumlah'] }} {{ $b['satuan'] }}</li>@endforeach
                    </ul>
                @endif

                @if ($galeri->isNotEmpty())
                    <h6 class="text-muted text-uppercase small mb-2">Dokumentasi</h6>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($galeri as $foto)
                            <a href="{{ asset('storage/' . $foto->file_path) }}" target="_blank" rel="noopener">
                                <img src="{{ asset('storage/' . $foto->file_path) }}" alt="Dokumentasi" class="rounded border" style="width: 96px; height: 96px; object-fit: cover">
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-body">
                <h6 class="text-muted text-uppercase small mb-2">Tim</h6>
                <ul class="list-unstyled mb-0">
                    <li><i class="bx bx-user me-1"></i> <strong>{{ $laporan->user['name'] ?? '-' }}</strong> <span class="text-muted small">pembuat laporan</span></li>
                    @foreach ($tim as $t)
                        <li><i class="bx bx-user me-1"></i> {{ $t['nama'] }} <span class="text-muted small">{{ $t['helper'] ? 'helper' : 'teknisi' }}</span></li>
                    @endforeach
                </ul>
            </div>
        </div>
        @if ($tagihan->isNotEmpty())
            <div class="card">
                <div class="card-body">
                    <h6 class="text-muted text-uppercase small mb-2">Tagihan</h6>
                    <table class="table table-sm mb-0">
                        @foreach ($tagihan as $t)
                            <tr><td>{{ $t->nama_biaya }}</td><td class="text-end">Rp {{ number_format((float) $t->total_biaya, 0, ',', '.') }}</td></tr>
                        @endforeach
                        <tr class="fw-bold"><td>Total</td><td class="text-end">Rp {{ number_format((float) $tagihan->sum('total_biaya'), 0, ',', '.') }}</td></tr>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection

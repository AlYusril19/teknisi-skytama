@extends('layouts.app_sneat_admin')

@section('title', 'Klaim Reimburse per Teknisi')

@section('content')
@php $rp = fn ($n) => formatRupiah($n); @endphp
<div class="mb-3">
    <h4 class="fw-bold mb-1">Klaim Reimburse per Teknisi</h4>
    <p class="text-muted mb-0">Total klaim tiap teknisi. Buka detail untuk menyetujui / menolak struk sekaligus, lalu cairkan seluruh klaim yang disetujui dalam satu kali pencairan.</p>
</div>
@include('admin.partials.tab_reimburse')

<div class="row g-3 mb-4">
    <div class="col-6">
        <div class="card h-100"><div class="card-body py-3">
            <div class="text-muted small">Menunggu persetujuan</div>
            <div class="fw-semibold">{{ $rp($rekap->sum('total_menunggu')) }}</div>
            <div class="small text-muted">{{ (int) $rekap->sum('jumlah_menunggu') }} struk · {{ $rekap->where('jumlah_menunggu', '>', 0)->count() }} teknisi</div>
        </div></div>
    </div>
    <div class="col-6">
        <div class="card h-100"><div class="card-body py-3">
            <div class="text-muted small">Disetujui, siap dicairkan</div>
            <div class="fw-semibold text-success">{{ $rp($rekap->sum('total_siap')) }}</div>
            <div class="small text-muted">{{ (int) $rekap->sum('jumlah_siap') }} struk · {{ $rekap->where('jumlah_siap', '>', 0)->count() }} teknisi</div>
        </div></div>
    </div>
</div>

<div class="card">
    @if ($rekap->isEmpty())
        <div class="card-body text-center text-muted py-5">
            <i class="bx bx-check-circle bx-lg d-block mb-2"></i>
            Tidak ada klaim yang menunggu persetujuan atau pencairan.
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-stack table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Teknisi</th>
                        <th class="text-end">Menunggu persetujuan</th>
                        <th class="text-end">Siap dicairkan</th>
                        <th class="text-end">Total klaim</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rekap as $b)
                        @php $uid = (int) $b->user_id; @endphp
                        <tr data-teknisi="{{ $uid }}">
                            <td data-label="Teknisi"><div>
                                <a href="{{ route('reimburse-admin.teknisi.show', $uid) }}" class="fw-semibold">{{ $nama[$uid] ?? ('User #' . $uid) }}</a>
                                <div class="small text-muted">terakhir diajukan {{ \Carbon\Carbon::parse($b->terakhir)->translatedFormat('d M Y') }}</div>
                            </div></td>
                            <td class="text-end" data-label="Menunggu"><div>
                                @if ($b->jumlah_menunggu > 0)
                                    <span class="badge bg-label-warning">{{ (int) $b->jumlah_menunggu }} struk</span>
                                    <div>{{ $rp($b->total_menunggu) }}</div>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </div></td>
                            <td class="text-end" data-label="Siap cair"><div>
                                @if ($b->jumlah_siap > 0)
                                    <span class="badge bg-label-success">{{ (int) $b->jumlah_siap }} struk</span>
                                    <div>{{ $rp($b->total_siap) }}</div>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </div></td>
                            <td class="text-end fw-bold" data-label="Total klaim">{{ $rp((float) $b->total_menunggu + (float) $b->total_siap) }}</td>
                            <td class="text-end ts-aksi">
                                <a href="{{ route('reimburse-admin.teknisi.show', $uid) }}" class="btn btn-sm btn-primary text-nowrap">
                                    Detail <i class="bx bx-chevron-right"></i>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection

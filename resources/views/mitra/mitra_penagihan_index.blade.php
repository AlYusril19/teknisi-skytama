@extends('layouts.app_sneat_mitra')

@section('title', 'Tagihan Saya')

@section('content')
@php
    $ringkas = ['total' => 0, 'dibayar' => 0, 'menunggu' => 0, 'belumLunas' => 0];
    foreach ($penagihans as $p) {
        $p->nominal = $p->totalNominal();
        $p->dibayar = $p->totalDibayar();
        $p->menunggu = $p->totalMenunggu();
        $p->sisa = max(0, $p->nominal - $p->dibayar);
        $ringkas['total'] += $p->nominal;
        $ringkas['dibayar'] += $p->dibayar - $p->menunggu;
        $ringkas['menunggu'] += $p->menunggu;
        if ($p->status !== 'lunas') {
            $ringkas['belumLunas']++;
        }
    }
    $sisaSemua = max(0, $ringkas['total'] - $ringkas['dibayar'] - $ringkas['menunggu']);
@endphp

@include('mitra.navbar_penagihan')
@include('mitra.keterangan_pelanggan')
@include('mitra.saldo_kartu')

<div class="row g-3 mb-4">
    @foreach ([
        ['Total tagihan ' . $tahunDipilih, formatRupiah($ringkas['total']), 'bx-receipt', 'primary', $penagihans->count() . ' tagihan'],
        ['Sudah dibayar', formatRupiah($ringkas['dibayar']), 'bx-check-circle', 'success', 'dikonfirmasi admin'],
        ['Menunggu konfirmasi', formatRupiah($ringkas['menunggu']), 'bx-time-five', 'warning', 'sedang dicek admin'],
        ['Sisa tagihan', formatRupiah($sisaSemua), 'bx-wallet', 'danger', $ringkas['belumLunas'] . ' belum lunas'],
    ] as [$label, $nilai, $ikon, $warna, $ket])
        <div class="col-6 col-lg-3">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $warna }}"><i class="bx {{ $ikon }}"></i></span></span>
                    <div class="min-w-0">
                        <small class="text-muted d-block">{{ $label }}</small>
                        <div class="fw-bold text-truncate">{{ $nilai }}</div>
                        <small class="text-muted">{{ $ket }}</small>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0">Daftar tagihan {{ $tahunDipilih }}</h5>
        <form action="{{ route('penagihan-mitra.index') }}" method="GET" class="m-0">
            <select name="tahun" id="tahun" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Tahun tagihan">
                @for ($y = date('Y'); $y >= date('Y') - 5; $y--)
                    <option value="{{ $y }}" @selected((int) $tahunDipilih === $y)>Tahun {{ $y }}</option>
                @endfor
            </select>
        </form>
    </div>

    @if ($penagihans->isEmpty())
        <div class="card-body text-center text-muted py-5">
            <i class="bx bx-receipt bx-md d-block mb-2"></i>
            Belum ada tagihan di tahun {{ $tahunDipilih }}.
            <div class="mt-2"><a href="{{ route('coming-soon.index') }}">Lihat tagihan mendatang</a></div>
        </div>
    @else
        <div class="list-group list-group-flush">
            @foreach ($penagihans as $data)
                @php
                    [$labelStatus, $warnaStatus] = $data->statusTampil();
                    $persen = $data->nominal > 0 ? min(100, round(($data->dibayar - $data->menunggu) / $data->nominal * 100)) : 0;
                    $persenTunggu = $data->nominal > 0 ? min(100 - $persen, round($data->menunggu / $data->nominal * 100)) : 0;
                @endphp
                <div class="list-group-item py-3" data-penagihan="{{ $data->id }}">
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <span class="avatar flex-shrink-0 d-none d-sm-inline-flex">
                            <span class="avatar-initial rounded bg-label-{{ $warnaStatus }}"><i class="bx bx-receipt"></i></span>
                        </span>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <h6 class="mb-0">Tagihan {{ \Carbon\Carbon::parse($data->tanggal_tagihan)->translatedFormat('d M Y') }}</h6>
                                <span class="badge bg-label-{{ $warnaStatus }}">{{ $labelStatus }}</span>
                                @if ($data->menunggu > 0)<span class="badge bg-label-warning"><i class="bx bx-time-five"></i> menunggu konfirmasi</span>@endif
                                @if ($data->diskon != 0)<span class="badge bg-label-danger">{{ $data->diskon }}% off</span>@endif
                            </div>
                            <small class="text-muted">
                                Invoice {{ $data->nomorInvoice() }}
                                @if ($data->keterangan) · {{ $data->keterangan }}@endif
                            </small>
                            @if ($data->status !== 'lunas' && $data->nominal > 0)
                                <div class="progress mt-2" style="height: 6px; max-width: 360px" role="progressbar" aria-label="Pembayaran" aria-valuenow="{{ $persen }}" aria-valuemin="0" aria-valuemax="100">
                                    <div class="progress-bar bg-success" style="width: {{ $persen }}%"></div>
                                    <div class="progress-bar bg-warning" style="width: {{ $persenTunggu }}%"></div>
                                </div>
                            @endif
                        </div>
                        <div class="text-end">
                            <div class="fw-bold">{{ formatRupiah($data->nominal) }}</div>
                            @if ($data->status === 'lunas')
                                <small class="text-success">Lunas{{ $data->tanggal_lunas ? ' ' . \Carbon\Carbon::parse($data->tanggal_lunas)->translatedFormat('d M Y') : '' }}</small>
                            @elseif ($data->sisa > 0)
                                <small class="text-danger">Sisa {{ formatRupiah($data->sisa) }}</small>
                            @else
                                <small class="text-warning">Menunggu konfirmasi</small>
                            @endif
                        </div>
                        <div class="d-flex gap-2">
                            <a href="{{ route('penagihan-mitra.show', $data->id) }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-show-alt me-1"></i> Rincian</a>
                            <a href="{{ route('pembayaran-mitra.show', $data->id) }}" class="btn btn-sm {{ $data->sisa > 0 ? 'btn-primary' : 'btn-outline-primary' }}">
                                <i class="bx {{ $data->sisa > 0 ? 'bx-credit-card' : 'bx-history' }} me-1"></i> {{ $data->sisa > 0 ? 'Bayar' : 'Pembayaran' }}
                            </a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

<div class="mt-4">@include('mitra.rekap_bulanan')</div>
@endsection

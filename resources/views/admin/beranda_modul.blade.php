@extends('layouts.app_sneat_admin')

@section('title', 'Beranda')

@section('content')
{{-- Beranda Modul (saklar menu_modul). Data: App\Services\MenuModul::beranda(), hanya yang boleh dilihat user ini. --}}
@php $total = array_sum(array_column($perlu, 'jumlah')); @endphp
<div class="mb-4">
    <h4 class="fw-bold mb-1">Beranda</h4>
    <p class="text-muted mb-0">Halo {{ session('user_name') }} · {{ now()->translatedFormat('l, j F Y') }}</p>
</div>

<div class="row g-3 mb-4">
    @foreach ($modul as $kode => $m)
        <div class="col-sm-6 col-xl-4">
            <a href="{{ $m['url'] }}" class="card h-100 kartu-modul" data-kartu-modul="{{ $kode }}">
                <div class="card-body d-flex gap-3">
                    <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $m['warna'] }}"><i class="bx {{ $m['ikon'] }}"></i></span></span>
                    <span class="flex-grow-1">
                        <span class="d-flex justify-content-between align-items-start gap-2">
                            <span class="h5 mb-1">{{ $m['nama'] }}</span>
                            @if ($m['jumlah'] > 0)<span class="badge rounded-pill bg-danger" data-jumlah="{{ $m['jumlah'] }}">{{ $m['jumlah'] }} menunggu</span>@endif
                        </span>
                        <small class="text-muted d-block">{{ implode(', ', array_slice($m['menu'], 0, 4)) }}{{ count($m['menu']) > 4 ? ', +' . (count($m['menu']) - 4) . ' lainnya' : '' }}</small>
                    </span>
                </div>
            </a>
        </div>
    @endforeach
</div>

<div class="card mb-4" id="perlu-ditangani">
    <h5 class="card-header d-flex justify-content-between align-items-center">Perlu ditangani
        @if ($total)<span class="badge rounded-pill bg-danger">{{ $total }}</span>@endif
    </h5>
    @if ($perlu)
        <div class="list-group list-group-flush">
            @foreach ($perlu as $p)
                <a href="{{ $p['url'] }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3" data-perlu="{{ $p['kunci'] }}">
                    <i class="bx {{ $p['ikon'] }} bx-sm text-{{ $p['modul_warna'] }}"></i>
                    <span class="flex-grow-1">
                        <span class="d-block text-body fw-semibold">{{ $p['judul'] }}</span>
                        <small class="text-muted">{{ $p['modul'] }}@if ($p['ket']) · {{ $p['ket'] }}@endif</small>
                    </span>
                    <span class="badge rounded-pill bg-label-{{ $p['warna'] }}">{{ $p['jumlah'] }}</span>
                    <i class="bx bx-chevron-right text-muted"></i>
                </a>
            @endforeach
        </div>
    @else
        <div class="card-body text-muted">Tidak ada pekerjaan yang menunggu Anda saat ini.</div>
    @endif
</div>

@if ($pantau)
<div class="card" id="sedang-berjalan">
    <h5 class="card-header pb-2">Sedang berjalan di teknisi</h5>
    <div class="card-body">
        @foreach ($pantau as $p)
            <div class="{{ $loop->last ? '' : 'mb-3' }}" data-pantau="{{ $p['kunci'] }}">
                <div class="d-flex justify-content-between gap-2">
                    @if ($p['url'])<a href="{{ $p['url'] }}" class="fw-semibold">{{ $p['judul'] }}</a>@else<span class="fw-semibold">{{ $p['judul'] }}</span>@endif
                    <span class="badge rounded-pill bg-label-secondary align-self-start">{{ $p['jumlah'] }}</span>
                </div>
                @foreach ($p['daftar'] as $d)
                    <small class="d-block text-muted">@if ($d['url'])<a href="{{ $d['url'] }}">{{ $d['teks'] }}</a>@else{{ $d['teks'] }}@endif</small>
                @endforeach
                @if ($p['daftar'] && $p['jumlah'] > count($p['daftar']))<small class="text-muted">+{{ $p['jumlah'] - count($p['daftar']) }} lainnya</small>@endif
            </div>
        @endforeach
    </div>
</div>
@endif
<style>
    .kartu-modul { color: inherit; border: 1px solid transparent; }
    .kartu-modul:hover, .kartu-modul:focus-visible { color: inherit; border-color: var(--bs-primary); }
</style>
@endsection

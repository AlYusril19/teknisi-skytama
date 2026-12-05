@extends('layouts.app_sneat_admin')

@section('content')
{{-- C6: Beranda Kerja. Kartu dari App\Services\AntreanKerja (hanya yang boleh dilihat user ini). --}}
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Beranda Kerja</h4>
        <p class="text-muted mb-0">Halo {{ session('user_name') }}, ini pekerjaan yang menunggu hari ini · {{ now()->translatedFormat('l, j F Y H:i') }}</p>
    </div>
    @if (punyaIzin('dashboard'))
        <a href="{{ route('admin.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-line-chart me-1"></i> Ringkasan keuangan</a>
    @endif
</div>

@if ($grup->isEmpty())
    <div class="card"><div class="card-body text-muted">Belum ada antrean pekerjaan untuk akses Anda. Gunakan menu di samping.</div></div>
@endif

@foreach ($grup as $nama => $kartu)
    <h6 class="text-muted text-uppercase small mb-2 mt-3">{{ $nama }}</h6>
    <div class="row g-3">
        @foreach ($kartu as $k)
            @php $ada = $k['jumlah'] > 0; @endphp
            <div class="col-sm-6 col-lg-4 col-xl-3">
                <div class="card h-100 {{ $ada ? '' : 'opacity-75' }}" data-kartu="{{ $k['kunci'] }}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <span class="avatar flex-shrink-0">
                                <span class="avatar-initial rounded bg-label-{{ $ada ? $k['warna'] : 'secondary' }}"><i class="bx {{ $k['ikon'] }}"></i></span>
                            </span>
                            <h3 class="mb-0 {{ $ada ? '' : 'text-muted' }}" data-jumlah>{{ $k['jumlah'] }}</h3>
                        </div>
                        <div class="fw-semibold mt-2">{{ $k['judul'] }}</div>
                        @if (! $ada)
                            <small class="text-muted">Tidak ada</small>
                        @elseif ($k['ket'])
                            <small class="text-{{ $k['warna'] === 'secondary' ? 'muted' : $k['warna'] }}">{{ $k['ket'] }}</small>
                        @endif
                        @if ($ada && $k['daftar'])
                            <ul class="list-unstyled small mt-2 mb-0">
                                @foreach ($k['daftar'] as $d)
                                    <li class="text-truncate">
                                        @if ($d['url'])<a href="{{ $d['url'] }}">{{ $d['teks'] }}</a>@else{{ $d['teks'] }}@endif
                                    </li>
                                @endforeach
                                @if ($k['jumlah'] > count($k['daftar']))<li class="text-muted">+{{ $k['jumlah'] - count($k['daftar']) }} lainnya</li>@endif
                            </ul>
                        @endif
                    </div>
                    @if ($k['url'])
                        <a href="{{ $k['url'] }}" class="card-footer small py-2 text-decoration-none">Buka daftar <i class="bx bx-right-arrow-alt"></i></a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endforeach
@endsection

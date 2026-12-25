@extends('layouts.app_sneat_mitra')

@section('title', 'Tagihan Mendatang')

@section('content')
{{-- Tagihan mendatang: laporan selesai & pembelian barang yang belum dimasukkan ke tagihan (perkiraan, bisa berubah) --}}
@php
    $totalJasa = $tagihan->sum(fn ($d) => $d->tagihan->sum('total_biaya'));
    $totalBarang = collect($tagihanBarang)->sum('total_harga');
@endphp

@include('mitra.navbar_penagihan')
@include('mitra.keterangan_pelanggan')

<div class="alert alert-info d-flex gap-2 align-items-start mb-4" role="note">
    <i class="bx bx-info-circle fs-4"></i>
    <div>Pekerjaan dan pembelian di bawah ini <strong>belum ditagihkan</strong>. Admin akan memasukkannya ke tagihan berikutnya; nominal masih bisa berubah sampai tagihan terbit.</div>
</div>

<div class="row g-3 mb-4">
    @foreach ([
        ['Jasa teknisi', $totalJasa, 'bx-wrench', 'info', $tagihan->count() . ' pekerjaan'],
        ['Pembelian barang', $totalBarang, 'bx-package', 'secondary', count($tagihanBarang) . ' pembelian'],
        ['Perkiraan total', $totalJasa + $totalBarang, 'bx-calculator', 'primary', 'tahun ' . $tahunDipilih],
    ] as [$label, $nilai, $ikon, $warna, $ket])
        <div class="col-sm-4">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $warna }}"><i class="bx {{ $ikon }}"></i></span></span>
                    <div class="min-w-0">
                        <small class="text-muted d-block">{{ $label }}</small>
                        <div class="fw-bold text-truncate">{{ formatRupiah($nilai) }}</div>
                        <small class="text-muted">{{ $ket }}</small>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-4">
    <div class="col-xl-7">
        <div class="card h-100">
            <h5 class="card-header">Jasa teknisi</h5>
            @if ($tagihan->isEmpty())
                <div class="card-body text-center text-muted py-5">
                    <i class="bx bx-wrench bx-md d-block mb-2"></i>
                    Tidak ada pekerjaan yang belum ditagihkan.
                </div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($tagihan as $data)
                        <div class="list-group-item d-flex gap-3 align-items-start py-3">
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <h6 class="mb-0">{{ \Carbon\Carbon::parse($data->tanggal_kegiatan)->translatedFormat('d M Y') }}</h6>
                                    @if ($data->jenis_kegiatan === 'mitra' && $data->jenis_pekerjaan_mitra)
                                        <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaJenisMitra($data->jenis_pekerjaan_mitra) }}">{{ \App\Models\LaporanKerja::labelJenisMitra($data->jenis_pekerjaan_mitra) }}</span>
                                    @endif
                                    @if ($data->diskon != null)<span class="badge bg-label-danger">{{ $data->diskon }}% off</span>@endif
                                </div>
                                <div class="small">{{ $data->keterangan_kegiatan }}</div>
                                <small class="text-primary">
                                    &commat;{{ $data->user['name'] ?? '-' }}@foreach ($data->support as $item), &commat;{{ $item['name'] }}@endforeach
                                </small>
                            </div>
                            <div class="fw-bold text-nowrap">{{ formatRupiah($data->tagihan->sum('total_biaya')) }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card h-100">
            <h5 class="card-header">Pembelian barang</h5>
            @if ($barangGagal)
                <div class="card-body text-warning" role="status"><i class="bx bx-error me-1"></i> Data pembelian barang belum bisa dimuat lengkap. Perkiraan total mungkin belum termasuk barang. Coba lagi nanti.</div>
            @endif
            @if (! $tagihanBarang && ! $barangGagal)
                <div class="card-body text-center text-muted py-5">
                    <i class="bx bx-package bx-md d-block mb-2"></i>
                    Tidak ada pembelian barang yang belum ditagihkan.
                </div>
            @elseif ($tagihanBarang)
                <div class="list-group list-group-flush">
                    @foreach ($tagihanBarang as $data)
                        <div class="list-group-item py-3">
                            <div class="d-flex justify-content-between gap-2 mb-1">
                                <h6 class="mb-0">{{ \Carbon\Carbon::parse($data['tanggal_penjualan'])->translatedFormat('d M Y') }}</h6>
                                <span class="fw-bold text-nowrap">{{ formatRupiah($data['total_harga']) }}</span>
                            </div>
                            <ul class="small text-muted mb-0 ps-3">
                                @foreach ($data['penjualan_barang'] as $barang)
                                    <li>{{ $barang['barang']['nama_barang'] }} × {{ $barang['jumlah'] }} = {{ formatRupiah($barang['harga_jual']) }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

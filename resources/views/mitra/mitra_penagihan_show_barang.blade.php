@extends('layouts.app_sneat_mitra')

@section('title', 'Rincian Barang')

@section('content')
@php $total = collect($tagihanBarang)->sum('total_harga'); @endphp
<div class="mb-4">
    <a href="{{ request('penagihan_id') ? route('penagihan-mitra.show', request('penagihan_id')) : route('penagihan-mitra.index') }}" class="text-muted small"><i class="bx bx-chevron-left"></i> Kembali ke rincian tagihan</a>
    <h4 class="fw-bold mb-1 mt-1">Rincian Pembelian Barang</h4>
    <p class="text-muted mb-0">{{ count($tagihanBarang) }} pembelian · total {{ formatRupiah($total) }}</p>
</div>

<div class="card">
    @if (! $tagihanBarang)
        <div class="card-body text-center text-muted py-5">
            <i class="bx bx-package bx-md d-block mb-2"></i>
            Tidak ada pembelian barang di tagihan ini.
        </div>
    @else
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Barang</th>
                        <th class="text-end">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tagihanBarang as $data)
                        <tr>
                            <td class="text-nowrap align-top">{{ \Carbon\Carbon::parse($data['tanggal_penjualan'])->translatedFormat('d M Y') }}</td>
                            <td>
                                <ul class="mb-0 ps-3 small">
                                    @foreach ($data['penjualan_barang'] as $item)
                                        <li>{{ $item['barang']['nama_barang'] }} × {{ $item['jumlah'] }} = {{ formatRupiah($item['harga_jual'] * $item['jumlah']) }}</li>
                                    @endforeach
                                </ul>
                            </td>
                            <td class="text-end fw-semibold text-nowrap align-top">{{ formatRupiah($data['total_harga']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><th colspan="2" class="text-end">Total</th><th class="text-end text-nowrap">{{ formatRupiah($total) }}</th></tr>
                </tfoot>
            </table>
        </div>
    @endif
</div>
@endsection

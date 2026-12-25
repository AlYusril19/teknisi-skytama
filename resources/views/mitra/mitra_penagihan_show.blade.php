@extends('layouts.app_sneat_mitra')

@section('title', 'Rincian Tagihan')

@section('content')
{{-- Rincian tagihan (juga dibuka admin lewat penagihan-show.index): hanya tampilan, rumus total sama seperti sebelumnya --}}
@php
    $totalTeknisi = $penagihan->laporan_kerja->filter(fn ($d) => $d->jenis_kegiatan === 'mitra')
        ->sum(fn ($d) => $d->tagihan->filter(fn ($i) => $i['nama_biaya'] !== 'Biaya Barang')->sum('total_biaya'));
    $totalBarangLaporan = $penagihan->laporan_kerja->filter(fn ($d) => $d->barang !== 'null')
        ->sum(fn ($d) => $d->tagihan->filter(fn ($i) => $i['nama_biaya'] === 'Biaya Barang')->sum('total_biaya'));
    $totalLaporan = $penagihan->laporan_kerja->sum(fn ($d) => $d->tagihan->sum('total_biaya'));
    $totalPenjualan = $penagihan->penjualan->sum('total_biaya');
    $batal = $penagihan->trashed();
    // tagihan batal: laporannya sudah dilepas, jadi pakai total yang disimpan saat dibatalkan
    $totalSemua = $batal ? $penagihan->totalNominal() : $totalLaporan + $totalPenjualan;
    $dibayar = $penagihan->totalDibayar();
    $sisa = $batal ? 0 : max(0, $totalSemua - $dibayar);
    [$labelStatus, $warnaStatus] = $penagihan->statusTampil();
    $portalMitra = \Route::is('penagihan-mitra.*');
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        @if ($portalMitra)
            <a href="{{ route('penagihan-mitra.index') }}" class="text-muted small"><i class="bx bx-chevron-left"></i> Kembali ke daftar tagihan</a>
        @endif
        <h4 class="fw-bold mb-1 mt-1">Rincian Tagihan {{ \Carbon\Carbon::parse($tanggalTagihan)->translatedFormat('d M Y') }}</h4>
        <p class="text-muted mb-0">
            Invoice {{ $penagihan->nomorInvoice() }}
            <span class="badge bg-label-{{ $warnaStatus }} ms-1">{{ $labelStatus }}</span>
            @if ($penagihan->keterangan) · {{ $penagihan->keterangan }}@endif
        </p>
    </div>
    @if ($portalMitra)
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('aduan-mitra.index', ['penagihan' => $penagihan->id]) }}" class="btn btn-sm btn-outline-danger"><i class="bx bx-error-alt me-1"></i> Ajukan kejanggalan</a>
            <a href="{{ route('pembayaran-mitra.show', $penagihan->id) }}" class="btn btn-sm {{ $sisa > 0 ? 'btn-primary' : 'btn-outline-primary' }}">
                <i class="bx {{ $sisa > 0 ? 'bx-credit-card' : 'bx-history' }} me-1"></i> {{ $sisa > 0 ? 'Bayar' : 'Riwayat pembayaran' }}
            </a>
        </div>
    @endif
</div>

@include('admin.partials.tagihan_dibatalkan')
{{-- hanya admin ($barangGudang tidak dikirim ke portal mitra): salinan barang dibandingkan dengan web gudang --}}
@if ($barangGudang['gagal'] ?? false)
    <div class="alert alert-secondary" role="status"><i class="bx bx-info-circle me-1"></i> Barang di tagihan ini tidak bisa dibandingkan dengan web gudang saat ini. Muat ulang halaman beberapa saat lagi.</div>
@elseif (! empty($barangGudang['beda']))
    <div class="alert alert-warning" role="alert">
        <strong>Barang di tagihan ini berbeda dengan web gudang.</strong> Tagihan tidak diubah otomatis. Periksa penjualannya di web gudang sebelum menagih.
        <ul class="mb-0 mt-2">
            @foreach ($barangGudang['beda'] as $b)
                <li>Penjualan #{{ $b['id'] }}:
                    @if ($b['hilang'])
                        sudah tidak ada di web gudang (di tagihan {{ formatRupiah($b['tagihan']) }})
                    @else
                        di tagihan {{ formatRupiah($b['tagihan']) }}, {{ \Carbon\Carbon::parse($b['tanggal_tagihan'])->translatedFormat('d M Y') }};
                        di web gudang {{ formatRupiah($b['gudang']) }}, {{ $b['tanggal_gudang'] ? \Carbon\Carbon::parse($b['tanggal_gudang'])->translatedFormat('d M Y') : '-' }}
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-3 mb-4">
    @foreach ([
        ['Jasa teknisi', $totalTeknisi, 'bx-wrench', 'info'],
        ['Barang', $totalBarangLaporan + $totalPenjualan, 'bx-package', 'secondary'],
        ['Total tagihan', $totalSemua, 'bx-receipt', 'primary'],
        ['Sisa tagihan', $sisa, 'bx-wallet', $sisa > 0 ? 'danger' : 'success'],
    ] as [$label, $nilai, $ikon, $warna])
        <div class="col-6 col-lg-3">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $warna }}"><i class="bx {{ $ikon }}"></i></span></span>
                    <div class="min-w-0">
                        <small class="text-muted d-block">{{ $label }}</small>
                        <div class="fw-bold text-truncate">{{ formatRupiah($nilai) }}</div>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-4">
    {{-- tagihan dari laporan kerja (jasa teknisi + barang terpasang) --}}
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0">Jasa teknisi &amp; barang terpasang</h5>
                @if ($portalMitra)
                    <a href="{{ route('laporan-mitra.index', ['transaksi' => $id]) }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-list-ul me-1"></i> Laporan kerjanya</a>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Rincian</th>
                            <th class="text-end">Nominal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($penagihan->laporan_kerja as $data)
                            <tr>
                                <td class="text-nowrap">{{ \Carbon\Carbon::parse($data->tanggal_kegiatan)->translatedFormat('d M Y') }}</td>
                                <td>
                                    @if ($data->jenis_kegiatan === 'mitra')
                                        <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaJenisMitra($data->jenis_pekerjaan_mitra) }} mb-1">{{ \App\Models\LaporanKerja::labelJenisMitra($data->jenis_pekerjaan_mitra) }}</span>
                                        <div class="small">Teknisi: {{ formatRupiah($data->tagihan->filter(fn ($item) => $item['nama_biaya'] !== 'Biaya Barang')->sum('total_biaya')) }}</div>
                                    @endif
                                    @if ($data->barang !== 'null')
                                        <div class="small">Barang: {{ formatRupiah($data->tagihan->filter(fn ($item) => $item['nama_biaya'] === 'Biaya Barang')->sum('total_biaya')) }}</div>
                                    @endif
                                    @if ($data->diskon !== null)
                                        <span class="badge bg-label-danger mt-1">{{ $data->diskon }}% off</span>
                                    @endif
                                </td>
                                <td class="text-end fw-semibold text-nowrap">{{ formatRupiah($data->tagihan->sum('total_biaya')) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-4">Tidak ada tagihan jasa teknisi.</td></tr>
                        @endforelse
                    </tbody>
                    @if ($penagihan->laporan_kerja->isNotEmpty())
                        <tfoot>
                            <tr><th colspan="2" class="text-end">Subtotal</th><th class="text-end text-nowrap">{{ formatRupiah($totalLaporan) }}</th></tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>

    {{-- pembelian barang --}}
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0">Pembelian barang</h5>
                @if ($portalMitra && $penagihan->penjualan->isNotEmpty())
                    <a href="{{ route('show-barang', ['penagihan_id' => $id]) }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-package me-1"></i> Rincian barang</a>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th class="text-end">Nominal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($penagihan->penjualan as $data)
                            <tr>
                                <td>{{ \Carbon\Carbon::parse($data->tanggal_penjualan)->translatedFormat('d M Y') }}</td>
                                <td class="text-end fw-semibold">{{ formatRupiah($data->total_biaya) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="text-center text-muted py-4">Tidak ada pembelian barang.</td></tr>
                        @endforelse
                    </tbody>
                    @if ($penagihan->penjualan->isNotEmpty())
                        <tfoot>
                            <tr><th class="text-end">Subtotal</th><th class="text-end">{{ formatRupiah($totalPenjualan) }}</th></tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

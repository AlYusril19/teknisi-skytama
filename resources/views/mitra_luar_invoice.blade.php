{{-- Invoice mitra tidak terdaftar: halaman publik (tautan bertanda tangan, tanpa login), siap dicetak / simpan PDF. --}}
@php
    $mitra = $penagihan->mitraLuar;
    $total = $penagihan->totalNominal();
    $dibayar = $penagihan->totalDibayar();
    $sisa = max(0, $total - $dibayar);
    [$labelStatus, $warnaStatus] = $penagihan->statusTampil();
    $nomor = $penagihan->nomorInvoice();
@endphp
<!DOCTYPE html>
<html lang="id" class="light-style" data-theme="theme-default">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Invoice {{ $nomor }} | {{ $usaha }}</title>
    <link rel="icon" href="{{ $logo }}">
    <link rel="stylesheet" href="{{ asset('sneat/assets/vendor/fonts/boxicons.css') }}">
    <link rel="stylesheet" href="{{ asset('sneat/assets/vendor/css/core.css') }}">
    <link rel="stylesheet" href="{{ asset('sneat/assets/vendor/css/theme-default.css') }}">
    <style>
        body { background: #f5f5f9; }
        .invoice { max-width: 820px; margin: 2rem auto; }
        @media print {
            body { background: #fff; }
            .invoice { margin: 0 auto; max-width: none; }
            .invoice .card { box-shadow: none; border: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
<div class="invoice px-3">
    <div class="d-flex justify-content-end gap-2 mb-3 no-print">
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="window.print()"><i class="bx bx-printer me-1"></i> Cetak / simpan PDF</button>
    </div>

    <div class="card">
        <div class="card-body p-4 p-sm-5">
            <div class="d-flex flex-wrap justify-content-between gap-3 mb-4">
                <div class="d-flex align-items-center gap-3">
                    <img src="{{ $logo }}" alt="Logo {{ $usaha }}" style="max-height: 56px; max-width: 140px; object-fit: contain">
                    <div>
                        <h4 class="fw-bold mb-1 text-primary">{{ $usaha }}</h4>
                        @if ($kontak)<small class="text-muted d-block">{{ $kontak }}</small>@endif
                    </div>
                </div>
                <div class="text-sm-end">
                    <h5 class="mb-1">INVOICE</h5>
                    <div class="fw-semibold">{{ $nomor }}</div>
                    <small class="text-muted d-block">Tanggal {{ \Carbon\Carbon::parse($penagihan->tanggal_tagihan)->translatedFormat('d F Y') }}</small>
                    <span class="badge bg-label-{{ $warnaStatus }} mt-1">{{ $labelStatus }}</span>
                </div>
            </div>

            <div class="mb-4">
                <small class="text-muted d-block">Ditagihkan kepada</small>
                <div class="fw-semibold">{{ $mitra->nama ?? '-' }}</div>
                @if ($mitra?->telepon)<small class="d-block">{{ $mitra->telepon }}</small>@endif
                @if ($mitra?->alamat)<small class="d-block">{{ $mitra->alamat }}</small>@endif
            </div>

            <div class="table-responsive mb-3">
                <table class="table mb-0">
                    <thead class="table-light">
                        <tr><th>Uraian</th><th class="text-end text-nowrap">Jumlah</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($penagihan->laporan_kerja as $lap)
                            <tr>
                                <td colspan="2" class="pt-3 border-bottom-0">
                                    <div class="fw-semibold">Pekerjaan {{ \Carbon\Carbon::parse($lap->tanggal_kegiatan)->translatedFormat('d M Y') }}
                                        · {{ \App\Models\LaporanKerja::labelJenisMitra($lap->jenis_pekerjaan_mitra) }}</div>
                                    @if ($lap->alamat_kegiatan)<small class="text-muted d-block">{{ $lap->alamat_kegiatan }}</small>@endif
                                    @if ($lap->keterangan_kegiatan)<small class="text-muted d-block">{{ \Illuminate\Support\Str::limit($lap->keterangan_kegiatan, 160) }}</small>@endif
                                </td>
                            </tr>
                            @foreach ($lap->tagihan->filter(fn ($t) => (float) $t->total_biaya != 0) as $t)
                                <tr>
                                    <td class="ps-4">{{ $t->nama_biaya }}</td>
                                    <td class="text-end text-nowrap">{{ formatRupiah($t->total_biaya) }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                        @foreach ($penagihan->penjualan as $jual)
                            <tr>
                                <td>Pembelian barang{{ $jual->tanggal_penjualan ? ' ' . \Carbon\Carbon::parse($jual->tanggal_penjualan)->translatedFormat('d M Y') : '' }}</td>
                                <td class="text-end text-nowrap">{{ formatRupiah($jual->total_biaya) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr><th class="text-end">Total</th><th class="text-end text-nowrap fs-6">{{ formatRupiah($total) }}</th></tr>
                        @if ($dibayar > 0)
                            @foreach ($penagihan->pembayaran as $bayar)
                                @continue($bayar->jumlah_dibayar <= 0) {{-- seluruhnya dipindah ke saldo --}}
                                <tr class="text-success">
                                    <td class="text-end">Dibayar {{ \Carbon\Carbon::parse($bayar->tanggal_bayar)->translatedFormat('d M Y') }}@if ($bayar->status === 'pending') (menunggu konfirmasi)@endif</td>
                                    <td class="text-end text-nowrap">− {{ formatRupiah($bayar->jumlah_dibayar) }}</td>
                                </tr>
                            @endforeach
                            <tr><th class="text-end">Sisa tagihan</th><th class="text-end text-nowrap fs-6 {{ $sisa > 0 ? 'text-danger' : 'text-success' }}">{{ formatRupiah($sisa) }}</th></tr>
                        @endif
                    </tfoot>
                </table>
            </div>

            @if ($sisa > 0)
                <div class="border rounded p-3">
                    <h6 class="mb-2">Cara pembayaran</h6>
                    @if ($rekening->isEmpty())
                        <p class="mb-0 small">Silakan hubungi kami untuk pembayaran tunai atau transfer.</p>
                    @else
                        <p class="small mb-2">Transfer sebesar <strong>{{ formatRupiah($sisa) }}</strong> ke salah satu rekening berikut, cantumkan nomor invoice <strong>{{ $nomor }}</strong> di berita transfer:</p>
                        <ul class="list-unstyled mb-0">
                            @foreach ($rekening as $rek)
                                <li class="mb-2">
                                    <span class="fw-semibold">{{ $rek->nama_bank }}</span> · <span class="font-monospace">{{ $rek->nomor_rekening }}</span>
                                    <small class="d-block text-muted">a.n. {{ $rek->atas_nama }}@if ($rek->catatan) · {{ $rek->catatan }}@endif</small>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @else
                <div class="alert alert-success mb-0"><i class="bx bx-check-circle me-1"></i> Tagihan ini sudah lunas. Terima kasih.</div>
            @endif
        </div>
    </div>
    <p class="text-center text-muted small mt-3">{{ $usaha }} · Invoice {{ $nomor }}</p>
</div>
</body>
</html>

@extends('layouts.app_sneat_admin')

@section('content')
{{-- Penagihan satu mitra terdaftar. Form, nama field dan route SAMA seperti sebelumnya (hanya tampilan yang dirapikan). --}}
@php
    $namaBulan = \Carbon\Carbon::create(null, (int) $bulanDipilih, 1)->translatedFormat('F');
    $totalTahun = $penagihanTahunan->sum(fn ($d) => $d->laporan_kerja->flatMap->tagihan->sum('total_biaya') + $d->penjualan->sum('total_biaya'));
    $dibayarTahun = $pembayaranTahunan->whereIn('status', ['transfer', 'manual'])->sum('jumlah_dibayar');
    $sisaSemua = $listPenagihan->sum(fn ($d) => max(0, $d->totalTagihan - $d->totalPembayaran));
    $menunggu = $pembayaran->where('status', 'pending');
    $warnaStatus = fn ($s) => match ($s) { 'lunas' => ['Lunas', 'success'], 'angsur' => ['Diangsur', 'warning'], default => ['Belum dibayar', 'danger'] };
    $menungguIds = $pengajuan->where('status', 'menunggu')->pluck('pembayaran_id');
    $adaBelumDitagih = $tagihans->count() > 0 || $tagihansBarang;
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div class="d-flex align-items-center gap-3">
        <span class="avatar avatar-lg flex-shrink-0">
            <span class="avatar-initial rounded-circle bg-label-primary fs-4">{{ mb_strtoupper(mb_substr($customer['nama'] ?? '?', 0, 1)) }}</span>
        </span>
        <div>
            <a href="{{ route('penagihan-admin.index') }}" class="text-muted small"><i class="bx bx-chevron-left"></i> Daftar mitra</a>
            <h4 class="fw-bold mb-0">{{ $customer['nama'] ?? '-' }}</h4>
            <small class="text-muted"><i class="bx bx-phone"></i> {{ $customer['hp'] ?? '-' }}</small>
        </div>
    </div>
    <form action="{{ route('penagihan-admin.show', $customer['id']) }}" id="penagihanForm" method="GET" class="m-0">
        <label class="form-label small text-muted mb-1" for="bulan">Periode</label>
        <div class="input-group input-group-sm" style="min-width: 240px">
            <select name="bulan" id="bulan" class="form-select">
                @for ($i = 1; $i <= 12; $i++)
                    <option value="{{ $i }}" {{ request('bulan', date('n')) == $i ? 'selected' : '' }}>{{ \Carbon\Carbon::create(null, $i, 1)->translatedFormat('F') }}</option>
                @endfor
            </select>
            <select name="tahun" id="tahun" class="form-select">
                @for ($y = date('Y') - 5; $y <= date('Y'); $y++)
                    <option value="{{ $y }}" {{ request('tahun', date('Y')) == $y ? 'selected' : '' }}>{{ $y }}</option>
                @endfor
            </select>
        </div>
    </form>
</div>

@include('admin.partials.pengajuan_pembayaran')

<div class="row g-3 mb-4">
    @foreach ([
        ['Tagihan ' . $tahunDipilih, formatRupiah($totalTahun), 'bx-receipt', 'primary', $penagihanTahunan->count() . ' tagihan'],
        ['Dibayar ' . $tahunDipilih, formatRupiah($dibayarTahun), 'bx-check-circle', 'success', 'sudah dikonfirmasi'],
        ['Sisa belum lunas', formatRupiah($sisaSemua), 'bx-wallet', $sisaSemua > 0 ? 'danger' : 'success', $listPenagihan->count() . ' tagihan'],
        ['Menunggu konfirmasi', $menunggu->count() . ' pembayaran', 'bx-time-five', $menunggu->isNotEmpty() ? 'warning' : 'secondary', 'periode ' . $namaBulan],
    ] as [$label, $nilai, $ikon, $warna, $ket])
        <div class="col-6 col-lg-3">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $warna }}"><i class="bx {{ $ikon }}"></i></span></span>
                    <div class="min-w-0">
                        <small class="text-muted d-block">{{ $label }}</small>
                        <div class="fw-bold">{{ $nilai }}</div>
                        <small class="text-muted">{{ $ket }}</small>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-4">
  {{-- ============ periode bulan ============ --}}
  <div class="col-xl-7">

    {{-- belum ditagihkan + generate --}}
    @if ($gudangGagal)
        <div class="alert alert-warning" role="alert"><i class="bx bx-error me-1"></i> Data barang dari web gudang tidak bisa dibaca. Tagihan belum bisa dibuat supaya barangnya tidak tertinggal. Muat ulang halaman beberapa saat lagi.</div>
    @elseif ($barangDiGudang)
        <div class="alert alert-info" role="status"><i class="bx bx-info-circle me-1"></i> Barang ditagih di web gudang karena pelanggan ini bukan mitra. Di sini hanya laporan kerjanya yang ditagihkan.</div>
    @elseif ($dilewatiGudang)
        <div class="alert alert-info" role="status"><i class="bx bx-info-circle me-1"></i> {{ $dilewatiGudang }} pembelian tidak ditampilkan karena sudah dibayar di web gudang. Barangnya tidak ditagih lagi di sini.</div>
    @endif
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="mb-0">Belum ditagihkan · {{ $namaBulan }} {{ $tahunDipilih }}</h5>
            @if ($adaBelumDitagih)<span class="badge bg-label-warning">{{ $tagihans->count() + count($tagihansBarang ?? []) }} item</span>@endif
        </div>
        @if ($adaBelumDitagih)
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr><th>Sumber</th><th>Tanggal</th><th class="text-end">Nominal</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($tagihans as $data)
                            <tr>
                                <td><i class="bx bx-wrench text-info me-1"></i> Teknisi &amp; barang</td>
                                <td>{{ \Carbon\Carbon::parse($data->tanggal_kegiatan)->translatedFormat('d M Y') }}</td>
                                <td class="text-end text-nowrap">{{ formatRupiah($data->tagihan->sum('total_biaya')) }}</td>
                            </tr>
                        @endforeach
                        @foreach ($tagihansBarang ?? [] as $data)
                            <tr>
                                <td><i class="bx bx-package text-secondary me-1"></i> Pembelian barang</td>
                                <td>{{ \Carbon\Carbon::parse($data['tanggal_penjualan'])->translatedFormat('d M Y') }}</td>
                                <td class="text-end text-nowrap">{{ formatRupiah($data['total_harga']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="2">Total</th>
                            <th class="text-end text-nowrap">{{ formatRupiah($tagihans->sum(fn ($d) => $d->tagihan->sum('total_biaya')) + collect($tagihansBarang ?? [])->sum('total_harga')) }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="card-body border-top">
                <h6 class="mb-3">Buat tagihan periode ini</h6>
                <form method="POST" action="{{ route('penagihan-admin.store') }}" enctype="multipart/form-data" data-satu-kali>
                    @csrf
                    <input type="hidden" name="bulan" value="{{ $bulanDipilih }}">
                    <input type="hidden" name="tahun" value="{{ $tahunDipilih }}">
                    <input type="hidden" name="customer_id" value="{{ $customer['id'] }}">
                    <div class="row g-2">
                        <div class="col-sm-4">
                            <label class="form-label" for="tanggal_tagihan">Tanggal tagihan</label>
                            <input type="date" class="form-control" id="tanggal_tagihan" name="tanggal_tagihan" value="{{ date('Y-m-d') }}" required>
                        </div>
                        <div class="col-sm-8">
                            <label class="form-label" for="keterangan">Keterangan</label>
                            <input type="text" class="form-control" id="keterangan" name="keterangan" value="Tagihan Periode {{ DateTime::createFromFormat('!m', $bulanDipilih)->format('F') }} {{ $tahunDipilih }}" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3" @disabled($gudangGagal)><i class="bx bx-receipt me-1"></i> Generate tagihan</button>
                </form>
            </div>
        @elseif ($gudangGagal)
            <div class="card-body text-muted">Tidak ada pekerjaan yang belum ditagihkan. Pembelian barang belum bisa diperiksa.</div>
        @else
            <div class="card-body text-muted"><i class="bx bx-check-circle text-success me-1"></i> Semua pekerjaan & pembelian di periode ini sudah ditagihkan.</div>
        @endif
    </div>

    {{-- tagihan periode bulan --}}
    <div class="card mb-4">
        <h5 class="card-header">Tagihan · {{ $namaBulan }} {{ $tahunDipilih }}</h5>
        @if ($penagihans->count() > 0)
            <div class="list-group list-group-flush">
                @foreach ($penagihans as $data)
                    @php [$labelSt, $warnaSt] = $warnaStatus($data->status); @endphp
                    <div class="list-group-item d-flex flex-wrap gap-3 align-items-center py-3" data-penagihan="{{ $data->id }}">
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <h6 class="mb-0">{{ $data->keterangan ?: 'Tagihan' }}</h6>
                                <span class="badge bg-label-{{ $warnaSt }}">{{ $labelSt }}</span>
                                @if ($data->diskon)<span class="badge bg-label-danger">{{ $data->diskon }}% off</span>@endif
                            </div>
                            <small class="text-muted">{{ \Carbon\Carbon::parse($data->tanggal_tagihan)->translatedFormat('d M Y') }} · inv {{ getInv($data->id) }}</small>
                        </div>
                        <div class="fw-bold text-nowrap">{{ formatRupiah($data->laporan_kerja->flatMap->tagihan->sum('total_biaya') + $data->penjualan->sum('total_biaya')) }}</div>
                        <div class="d-flex gap-2">
                            <a href="{{ route('penagihan-show.index', $data->id) }}" class="btn btn-sm btn-outline-secondary" title="Rincian tagihan"><i class="bx bx-show-alt"></i><span class="d-none d-md-inline ms-1">Rincian</span></a>
                            <button type="button" class="btn btn-sm btn-icon btn-outline-danger" title="Batalkan tagihan" aria-label="Batalkan tagihan" data-batal-tagihan
                                data-action="{{ route('penagihan-admin.destroy', $data->id) }}" data-nama="{{ $data->keterangan ?: getInv($data->id) }}"><i class="bx bx-trash"></i></button>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="card-body text-muted">Belum ada tagihan di periode ini.</div>
        @endif
    </div>

    {{-- pembayaran periode bulan --}}
    <div class="card" id="pembayaran">
        <h5 class="card-header">Pembayaran · {{ $namaBulan }} {{ $tahunDipilih }}</h5>
        @if ($pembayaran->count() > 0)
            <div class="list-group list-group-flush">
                @foreach ($pembayaran as $data)
                    @php [$labelBayar, $warnaBayar] = $data->statusTampil(); @endphp
                    <div class="list-group-item d-flex flex-wrap gap-3 align-items-center py-3 {{ $data->status === 'pending' ? 'bg-label-warning' : '' }}" data-pembayaran="{{ $data->id }}">
                        @if ($data->bukti_bayar != null)
                            <img src="{{ $data->urlBukti() }}" alt="Bukti bayar" class="rounded flex-shrink-0" width="44" height="44" style="object-fit: cover; cursor: pointer;" loading="lazy"
                                 onclick="openImageModal('{{ $data->urlBukti() }}')">
                        @else
                            <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $warnaBayar }}"><i class="bx {{ $data->metode === 'tunai' ? 'bx-money' : 'bx-transfer' }}"></i></span></span>
                        @endif
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="fw-bold">{{ formatRupiah($data->jumlah_dibayar) }}</span>
                                <span class="badge bg-label-{{ $warnaBayar }}">{{ $labelBayar }}</span>
                            </div>
                            <small class="text-muted d-block">
                                {{ \Carbon\Carbon::parse($data->tanggal_bayar)->translatedFormat('d M Y') }} · inv {{ getInv($data->penagihan_id) }}
                                @if ($data->caraBayar(true)) · {{ $data->caraBayar(true) }}@endif
                                @if ($data->nama_pengirim) · dari {{ $data->nama_pengirim }}@endif
                            </small>
                            @if ($data->ringkasanPengirim())<small class="text-muted d-block">{{ $data->ringkasanPengirim() }}</small>@endif
                            @if ($data->catatan)<small class="d-block">NB: {{ $data->catatan }}</small>@endif
                            @if ($data->status === 'cancel' && ($data->dibatalkan_at || $data->alasan_batal))
                                <small class="text-danger d-block">Dibatalkan{{ $data->dibatalkan_at ? ' ' . $data->dibatalkan_at->translatedFormat('d M Y H:i') : '' }}{{ $data->alasan_batal ? ': ' . $data->alasan_batal : '' }}</small>
                            @endif
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" title="Detail pembayaran" aria-label="Detail pembayaran" data-detail-bayar='@json($data->detailTampil(true))'><i class="bx bx-detail"></i><span class="d-none d-md-inline ms-1">Detail</span></button>
                            @if ($data->status === 'pending')
                                <button type="button" class="btn btn-sm btn-success" data-konfirmasi-bayar
                                    data-action="{{ route('pembayaran-admin.update', $data->id) }}" data-nominal="{{ formatRupiah($data->jumlah_dibayar) }}"
                                    data-nomor_referensi="{{ $data->nomor_referensi }}" data-bank_pengirim="{{ $data->bank_pengirim }}"
                                    data-rekening_pengirim="{{ $data->rekening_pengirim }}" data-waktu_transfer="{{ $data->waktu_transfer?->format('Y-m-d\TH:i') }}"
                                    data-metode="{{ $data->metode }}" data-bank="{{ $data->bank_id }}"
                                    data-jumlah="{{ (int) $data->jumlah_dibayar }}" data-maks="{{ (int) $data->jumlah_dibayar + (int) round(max(0, $data->penagihan->totalNominal() - $data->penagihan->totalDibayar())) }}">
                                    <i class="bx bx-check me-1"></i> Setujui
                                </button>
                            @endif
                            {{-- pending / transfer: aksi cancel lama; lainnya (manual, data lama): lewat destroy yang kini juga membatalkan --}}
                            @include('admin.partials.tombol_ubah_pembayaran', ['bayar' => $data,
                                'aksiBatal' => in_array($data->status, ['pending', 'transfer']) ? route('pembayaran-admin.update', $data->id) : route('pembayaran-admin.destroy', $data->id),
                                'metodeBatal' => in_array($data->status, ['pending', 'transfer']) ? 'PUT' : 'DELETE'])
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="card-body text-muted">Belum ada pembayaran di periode ini.</div>
        @endif
    </div>
  </div>

  {{-- ============ catat pembayaran + periode tahun ============ --}}
  <div class="col-xl-5">
    @php
        // transfer untuk tagihan yang sudah lunas: seluruhnya menjadi kelebihan
        $sudahLunas = \App\Services\SaldoMitraLayanan::aktif() ? $penagihanTahunan->where('status', 'lunas')->sortByDesc('tanggal_tagihan')->take(10) : collect();
        $tagihanBelum = $listPenagihan->map(fn ($d) => ['id' => $d->id, 'teks' => $d->keterangan ?: getInv($d->id), 'sisa' => (int) round(($d->totalTagihan ?? 0) - ($d->totalPembayaran ?? 0))])->where('sisa', '>', 0)->values()->all();
    @endphp
    @include('admin.partials.saldo_bayar', ['saldo' => $saldoMitra ?? null])
    @if ($listPenagihan->count() > 0 || $sudahLunas->isNotEmpty())
        <div class="card mb-4">
            <h5 class="card-header">Catat pembayaran</h5>
            <div class="card-body">
                <form method="POST" action="{{ route('pembayaran-admin.store') }}" enctype="multipart/form-data" data-satu-kali>
                    @csrf
                    <input type="hidden" name="kunci_kirim" value="{{ old('kunci_kirim', (string) \Illuminate\Support\Str::uuid()) }}">
                    <div class="mb-3">
                        <label class="form-label" for="penagihan_id">Tagihan</label>
                        <select name="penagihan_id" id="penagihan_id" class="form-select">
                            @foreach ($listPenagihan as $data)
                                <option value="{{ $data->id }}" data-sisa="{{ (int) round(($data->totalTagihan ?? 0) - ($data->totalPembayaran ?? 0)) }}">
                                    {{ $data->keterangan }} · {{ formatRupiah($data->totalTagihan) }}@if ($data->totalPembayaran != null) · sisa {{ formatRupiah(($data->totalTagihan ?? 0) - ($data->totalPembayaran ?? 0)) }}@endif
                                </option>
                            @endforeach
                            @foreach ($sudahLunas as $data)
                                <option value="{{ $data->id }}" data-sisa="0">{{ $data->keterangan ?: getInv($data->id) }} · sudah lunas</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-sm-7">
                            <label class="form-label" for="jumlah_dibayar">Jumlah dibayar</label>
                            <div class="input-group">
                                <span class="input-group-text">Rp</span>
                                <input type="number" class="form-control" id="jumlah_dibayar" name="jumlah_dibayar" value="{{ old('jumlah_dibayar') }}" placeholder="100000" min="1" required>
                            </div>
                            <button type="button" class="btn btn-link btn-sm px-0" data-isi-sisa>Isi sesuai sisa tagihan</button>
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label" for="tanggal_bayar">Tanggal bayar</label>
                            <input type="date" class="form-control" id="tanggal_bayar" name="tanggal_bayar" value="{{ old('tanggal_bayar', date('Y-m-d')) }}" max="{{ date('Y-m-d') }}" required>
                            @error('tanggal_bayar')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    @include('admin.partials.pilih_kelebihan', ['nominal' => 'jumlah_dibayar', 'batas' => 'penagihan_id'])
                    <div class="mb-3">
                        <label class="form-label" for="metode_manual">Cara bayar</label>
                        <div class="d-flex flex-wrap gap-2">
                            <select class="form-select w-auto" id="metode_manual" name="metode" required>
                                <option value="">Pilih cara bayar</option>
                                @foreach (\App\Models\Pembayaran::METODE as $k => $v)<option value="{{ $k }}" @selected(old('metode') === $k)>{{ $v }}</option>@endforeach
                            </select>
                            <select class="form-select w-auto d-none" id="bank_manual" name="bank_id" aria-label="Rekening tujuan">
                                <option value="">Rekening tujuan</option>
                                @foreach ($rekeningBank ?? [] as $rek)<option value="{{ $rek->id }}" @selected((string) old('bank_id') === (string) $rek->id)>{{ $rek->label() }}</option>@endforeach
                            </select>
                            <select class="form-select w-auto d-none" id="kas_manual" name="kas_id" aria-label="Kas penerima">
                                <option value="">Kas penerima</option>
                                @foreach (\App\Models\KasTunai::aktif()->urut()->get() as $kas)<option value="{{ $kas->id }}" @selected((string) old('kas_id') === (string) $kas->id)>{{ $kas->nama }}</option>@endforeach

                            </select>
                        </div>
                        @if (collect($rekeningBank ?? [])->isEmpty())<div class="form-text">Belum ada rekening aktif. Tambahkan di menu Rekening Bank sebelum mencatat transfer.</div>@endif
                        @foreach (['metode', 'bank_id', 'kas_id'] as $kolomGalat)
                            @error($kolomGalat)<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        @endforeach
                    </div>
                    <div class="mb-3 d-none" id="bagian_bukti_manual">
                        <label class="form-label" for="bukti_manual">Bukti transfer <span class="text-danger">*</span></label>
                        <input type="file" class="form-control" id="bukti_manual" name="bukti_bayar" accept="image/*" aria-describedby="ket_bukti_manual" disabled>
                        <div class="form-text" id="ket_bukti_manual">Foto atau tangkapan layar, maks. 5 MB. Mitra juga bisa melihatnya di portal.</div>
                        @error('bukti_bayar')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        <img id="pratinjau_bukti" class="rounded border mt-2 d-none" alt="Pratinjau bukti transfer" style="max-width: 180px; max-height: 180px">
                    </div>
                    <details class="mb-3" @if ($errors->hasAny(['nomor_referensi', 'bank_pengirim', 'rekening_pengirim', 'waktu_transfer'])) open @endif>
                        <summary class="text-primary small" style="cursor: pointer">Detail transfer (opsional)</summary>
                        <div class="mt-2">@include('partials.isian_pengirim', ['awalan' => 'manual'])</div>
                    </details>
                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-check me-1"></i> Simpan pembayaran</button>
                </form>
            </div>
        </div>
    @endif

    <div class="card mb-4">
        <h5 class="card-header">Tagihan tahun {{ $tahunDipilih }}</h5>
        @if ($penagihanTahunan->isEmpty())
            <div class="card-body text-muted">Belum ada tagihan.</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Tanggal</th><th class="text-end">Nominal</th><th class="text-end">Status</th></tr></thead>
                    <tbody>
                        @foreach ($penagihanTahunan->sortByDesc('tanggal_tagihan') as $data)
                            @php [$labelSt, $warnaSt] = $warnaStatus($data->status); @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('penagihan-show.index', $data->id) }}">{{ \Carbon\Carbon::parse($data->tanggal_tagihan)->translatedFormat('d M Y') }}</a>
                                    <div class="small text-muted">inv {{ getInv($data->id) }}</div>
                                </td>
                                <td class="text-end text-nowrap">{{ formatRupiah($data->laporan_kerja->flatMap->tagihan->sum('total_biaya') + $data->penjualan->sum('total_biaya')) }}</td>
                                <td class="text-end"><span class="badge bg-label-{{ $warnaSt }}">{{ $labelSt }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="card">
        <h5 class="card-header">Pembayaran tahun {{ $tahunDipilih }}</h5>
        @if ($pembayaranTahunan->isEmpty())
            <div class="card-body text-muted">Belum ada pembayaran.</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Tanggal</th><th class="text-end">Nominal</th><th class="text-end">Status</th></tr></thead>
                    <tbody>
                        @foreach ($pembayaranTahunan->sortByDesc('tanggal_bayar') as $data)
                            @php [$labelBayar, $warnaBayar] = $data->statusTampil(); @endphp
                            <tr>
                                <td>
                                    {{ \Carbon\Carbon::parse($data->tanggal_bayar)->translatedFormat('d M Y') }}
                                    @if ($data->bukti_bayar != null)
                                        <a href="#" class="ms-1" onclick="openImageModal('{{ $data->urlBukti() }}'); return false;" title="Lihat bukti bayar"><i class="bx bx-image"></i></a>
                                    @endif
                                    <div class="small text-muted">inv {{ getInv($data->penagihan_id) }}</div>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="#" data-detail-bayar='@json($data->detailTampil(true))' title="Detail pembayaran">{{ formatRupiah($data->jumlah_dibayar) }}</a>
                                    @if ($data->caraBayar(true))<div class="small text-muted">{{ $data->caraBayar(true) }}</div>@endif
                                </td>
                                <td class="text-end"><span class="badge bg-label-{{ $warnaBayar }}">{{ $labelBayar }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
  </div>
</div>

@include('admin.partials.pembayaran_konfirmasi_batal')
@include('admin.partials.pembayaran_edit')
@include('admin.partials.tagihan_batal')
@include('partials.pembayaran_detail')

<!-- Modal untuk menampilkan gambar -->
<div class="modal fade" id="imageModal" tabindex="-1" aria-labelledby="imageModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="imageModalLabel">Bukti Bayar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <img id="modalImage" src="" alt="bukti bayar" class="img-fluid">
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
    <script src="{{ asset('js/kompres-foto.js') }}?v={{ filemtime(public_path('js/kompres-foto.js')) }}"></script>
    <script>
        // periode berubah = muat ulang (sama seperti sebelumnya)
        document.getElementById('bulan').addEventListener('change', function () {
            document.getElementById('penagihanForm').submit();
        });
        document.getElementById('tahun').addEventListener('change', function () {
            document.getElementById('penagihanForm').submit();
        });

        // transfer: pilih rekening tujuan; tunai: pilih kas penerima
        (function () {
            const metode = document.getElementById('metode_manual');
            if (!metode) return;
            const atur = () => [['bank_manual', 'transfer'], ['kas_manual', 'tunai']].forEach(function ([id, cara]) {
                const el = document.getElementById(id);
                el.classList.toggle('d-none', metode.value !== cara);
                el.required = metode.value === cara;
            });
            metode.addEventListener('change', atur);
            atur();

            // bukti hanya untuk transfer; foto besar diperkecil sebelum dikirim
            const bukti = document.getElementById('bukti_manual'), gambar = document.getElementById('pratinjau_bukti');
            const aturBukti = () => {
                bukti.disabled = metode.value !== 'transfer';
                bukti.required = !bukti.disabled;
                document.getElementById('bagian_bukti_manual').classList.toggle('d-none', bukti.disabled);
            };
            metode.addEventListener('change', aturBukti);
            aturBukti();
            bukti.addEventListener('change', function () {
                const asli = bukti.files[0];
                gambar.classList.toggle('d-none', !asli);
                if (!asli) return;
                gambar.src = URL.createObjectURL(asli);
                KompresFoto.ganti(bukti);
            });
        })();

        // isi jumlah sesuai sisa tagihan yang dipilih
        document.querySelector('[data-isi-sisa]')?.addEventListener('click', function () {
            const opsi = document.getElementById('penagihan_id').selectedOptions[0];
            if (opsi) document.getElementById('jumlah_dibayar').value = opsi.dataset.sisa;
            document.getElementById('jumlah_dibayar').dispatchEvent(new Event('input'));
        });

        // cegah kirim dua kali
        document.querySelectorAll('form[data-satu-kali]').forEach(function (form) {
            form.addEventListener('submit', function () {
                const b = form.querySelector('[type="submit"]');
                if (b) { b.disabled = true; b.insertAdjacentHTML('afterbegin', '<span class="spinner-border spinner-border-sm me-1"></span>'); }
            });
        });

        // gambar bukti bayar
        function openImageModal(imageSrc) {
            document.getElementById('modalImage').src = imageSrc;
            new bootstrap.Modal(document.getElementById('imageModal')).show();
        }
    </script>
@endsection

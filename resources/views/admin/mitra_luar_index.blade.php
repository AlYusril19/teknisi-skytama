@extends('layouts.app_sneat_admin')

@section('content')
{{-- Histori tagihan mitra tidak terdaftar: terpisah dari daftar Penagihan mitra terdaftar --}}
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Mitra Tidak Terdaftar</h4>
        <p class="text-muted mb-0">Pekerjaan mitra untuk pelanggan tanpa akun. Tagihan terbit per laporan saat laporan disetujui, pembayarannya dicatat di sini.</p>
    </div>
    @if (punyaIzin('pengaturan_tagihan'))
        <a href="{{ route('pengaturan-tagihan.index') }}#mitra-luar" class="btn btn-sm btn-outline-secondary"><i class="bx bx-cog me-1"></i> Markup default</a>
    @endif
</div>

<div class="row g-3 mb-4">
    @foreach ([
        ['Total tagihan ' . $tahun, formatRupiah($ringkas['total']), 'bx-receipt', 'primary', $ringkas['jumlah'] . ' tagihan'],
        ['Sudah dibayar', formatRupiah($ringkas['dibayar']), 'bx-check-circle', 'success', 'dicatat admin'],
        ['Sisa tagihan', formatRupiah($ringkas['sisa']), 'bx-wallet', 'danger', $ringkas['belumLunas'] . ' belum lunas'],
        ['Belum terbit', $tanpaTagihan->count() . ' laporan', 'bx-error-circle', $tanpaTagihan->isNotEmpty() ? 'warning' : 'secondary', 'disetujui, tagihan belum ada'],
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

@if ($tanpaTagihan->isNotEmpty())
    <div class="card mb-4 border border-warning">
        <h5 class="card-header">Laporan disetujui, tagihan belum terbit</h5>
        <div class="list-group list-group-flush">
            @foreach ($tanpaTagihan as $lap)
                <div class="list-group-item d-flex flex-wrap gap-3 align-items-center py-3" data-tanpa-tagihan="{{ $lap->id }}">
                    <div class="flex-grow-1 min-w-0">
                        <h6 class="mb-0">{{ $lap->mitraLuar->nama ?? 'Mitra tidak terdaftar' }}</h6>
                        <small class="text-muted">Laporan #{{ $lap->id }} · {{ \Carbon\Carbon::parse($lap->tanggal_kegiatan)->translatedFormat('d M Y') }} · {{ \App\Models\LaporanKerja::labelJenisMitra($lap->jenis_pekerjaan_mitra) }}</small>
                    </div>
                    <div class="fw-bold">{{ formatRupiah($lap->tagihan->sum('total_biaya')) }}</div>
                    <div class="d-flex gap-2">
                        @if (punyaIzin('tagihan.ubah'))
                            <a href="{{ route('tagihan-laporan.edit', $lap->id) }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-edit-alt me-1"></i> Rapikan</a>
                        @endif
                        <form method="POST" action="{{ route('mitra-luar.terbitkan', $lap->id) }}" class="m-0">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bx bx-receipt me-1"></i> Terbitkan tagihan</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif

<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0">Histori tagihan</h5>
        <form method="GET" action="{{ route('mitra-luar.index') }}" class="d-flex flex-wrap gap-2 m-0">
            <input type="search" name="q" value="{{ $cari }}" class="form-control form-control-sm" style="max-width: 200px" placeholder="Cari nama / HP" aria-label="Cari mitra">
            <select name="status" class="form-select form-select-sm w-auto" onchange="this.form.submit()" aria-label="Status tagihan">
                <option value="belum" @selected($status === 'belum')>Belum lunas</option>
                <option value="lunas" @selected($status === 'lunas')>Lunas</option>
                <option value="semua" @selected($status === 'semua')>Semua</option>
            </select>
            <select name="tahun" class="form-select form-select-sm w-auto" onchange="this.form.submit()" aria-label="Tahun">
                @for ($y = date('Y'); $y >= date('Y') - 5; $y--)
                    <option value="{{ $y }}" @selected($tahun === $y)>{{ $y }}</option>
                @endfor
            </select>
            <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bx bx-search"></i><span class="visually-hidden">Cari</span></button>
        </form>
    </div>

    @if ($penagihan->isEmpty())
        <div class="card-body text-center text-muted py-5">
            <i class="bx bx-receipt bx-md d-block mb-2"></i>
            @if ($cari !== '' || $status !== 'semua')
                Tidak ada tagihan yang cocok. <a href="{{ route('mitra-luar.index', ['status' => 'semua', 'tahun' => $tahun]) }}">Tampilkan semua</a>
            @else
                Belum ada tagihan mitra tidak terdaftar di tahun {{ $tahun }}. Tagihan muncul setelah laporan mitra tidak terdaftar disetujui.
            @endif
        </div>
    @else
        <div class="list-group list-group-flush">
            @foreach ($penagihan as $p)
                @php
                    [$labelStatus, $warnaStatus] = $p->statusTampil();
                    $nominal = $p->totalNominal();
                    $dibayar = $p->totalDibayar();
                    $sisa = max(0, $nominal - $dibayar);
                    $persen = $nominal > 0 ? min(100, round($dibayar / $nominal * 100)) : 0;
                    $lap = $p->laporan_kerja->first();
                @endphp
                <a href="{{ route('mitra-luar.show', $p->id) }}" class="list-group-item list-group-item-action py-3" data-penagihan="{{ $p->id }}">
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <span class="avatar flex-shrink-0 d-none d-sm-inline-flex">
                            <span class="avatar-initial rounded bg-label-{{ $warnaStatus }}"><i class="bx bx-user-pin"></i></span>
                        </span>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <h6 class="mb-0">{{ $p->mitraLuar->nama ?? '-' }}</h6>
                                <span class="badge bg-label-{{ $warnaStatus }}">{{ $labelStatus }}</span>
                                @if ($lap)
                                    <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaJenisMitra($lap->jenis_pekerjaan_mitra) }}">{{ \App\Models\LaporanKerja::labelJenisMitra($lap->jenis_pekerjaan_mitra) }}</span>
                                @endif
                            </div>
                            <small class="text-muted">
                                {{ $p->nomorInvoice() }} · {{ \Carbon\Carbon::parse($p->tanggal_tagihan)->translatedFormat('d M Y') }}
                                @if ($p->mitraLuar?->telepon) · {{ $p->mitraLuar->telepon }}@endif
                            </small>
                            @if ($p->status !== 'lunas' && $dibayar > 0)
                                <div class="progress mt-2" style="height: 6px; max-width: 360px" role="progressbar" aria-label="Pembayaran" aria-valuenow="{{ $persen }}" aria-valuemin="0" aria-valuemax="100">
                                    <div class="progress-bar bg-success" style="width: {{ $persen }}%"></div>
                                </div>
                            @endif
                        </div>
                        <div class="text-end">
                            <div class="fw-bold text-body">{{ formatRupiah($nominal) }}</div>
                            @if ($p->status === 'lunas')
                                <small class="text-success">Lunas{{ $p->tanggal_lunas ? ' ' . \Carbon\Carbon::parse($p->tanggal_lunas)->translatedFormat('d M Y') : '' }}</small>
                            @else
                                <small class="text-danger">Sisa {{ formatRupiah($sisa) }}</small>
                            @endif
                        </div>
                        <i class="bx bx-chevron-right text-muted d-none d-sm-inline"></i>
                    </div>
                </a>
            @endforeach
        </div>
        @if ($penagihan->hasPages())
            <div class="card-footer">{{ $penagihan->links() }}</div>
        @endif
    @endif
</div>

<div class="card">
    <h5 class="card-header">Daftar mitra tidak terdaftar</h5>
    @if ($daftarMitra->isEmpty())
        <div class="card-body text-muted">Belum ada. Mitra ditambahkan otomatis saat teknisi memilih "Mitra tidak terdaftar" di form laporan.</div>
    @else
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>No. WhatsApp</th>
                        <th class="d-none d-md-table-cell">Alamat</th>
                        <th class="text-end">Tagihan</th>
                        <th class="text-end"><span class="visually-hidden">Aksi</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftarMitra as $m)
                        <tr data-mitra-luar="{{ $m->id }}">
                            <td class="fw-medium">{{ $m->nama }}@if ($m->catatan)<div class="small text-muted">{{ $m->catatan }}</div>@endif</td>
                            <td>{{ $m->telepon ?? '-' }}</td>
                            <td class="d-none d-md-table-cell small">{{ $m->alamat ?? '-' }}</td>
                            <td class="text-end">{{ $m->penagihan_count }}</td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#ubah-mitra-{{ $m->id }}">
                                    <i class="bx bx-edit-alt"></i><span class="d-none d-sm-inline ms-1">Ubah</span>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

@foreach ($daftarMitra as $m)
    <div class="modal fade" id="ubah-mitra-{{ $m->id }}" tabindex="-1" aria-labelledby="judul-mitra-{{ $m->id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('mitra-luar.ubah-mitra', $m->id) }}">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title" id="judul-mitra-{{ $m->id }}">Ubah data mitra</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label" for="nama-{{ $m->id }}">Nama</label>
                        <input type="text" class="form-control" id="nama-{{ $m->id }}" name="nama" maxlength="100" value="{{ $m->nama }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="telepon-{{ $m->id }}">No. WhatsApp</label>
                        <input type="tel" class="form-control" id="telepon-{{ $m->id }}" name="telepon" maxlength="30" value="{{ $m->telepon }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="alamat-{{ $m->id }}">Alamat</label>
                        <input type="text" class="form-control" id="alamat-{{ $m->id }}" name="alamat" maxlength="255" value="{{ $m->alamat }}">
                    </div>
                    <div>
                        <label class="form-label" for="catatan-{{ $m->id }}">Catatan</label>
                        <input type="text" class="form-control" id="catatan-{{ $m->id }}" name="catatan" maxlength="255" value="{{ $m->catatan }}">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>
@endforeach
@endsection

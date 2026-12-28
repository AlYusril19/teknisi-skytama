@extends('layouts.app_sneat')

@section('title', 'Riwayat Laporan')

@section('content')
@include('teknisi.partials.gaya_daftar_laporan')
{{-- Riwayat laporan selesai seluruh tim (menu History). Data, pencarian & saringan sama seperti dulu. --}}
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Riwayat Laporan</h4>
        <p class="text-muted mb-0">Laporan yang sudah disetujui admin, dari seluruh tim.</p>
    </div>
    <a href="{{ route('laporan.index') }}" class="btn btn-outline-primary"><i class="bx bx-file me-1"></i> Laporan saya</a>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="mb-1">Laporan selesai</h5>
            <small class="text-muted">
                <span class="badge bg-label-warning">Lembur</span> selesai di atas 17:00
                <span class="badge bg-label-danger ms-1">Lewat malam</span> melewati tengah malam
            </small>
        </div>
        <form action="{{ route('laporan-all.index') }}" method="GET" class="d-flex flex-wrap gap-2">
            @if (request('transaksi'))
                <input type="hidden" name="transaksi" value="{{ request('transaksi') }}">
            @endif
            <div class="input-group input-group-sm" style="min-width: 12rem; max-width: 18rem;">
                <input type="search" name="search" class="form-control" placeholder="Cari kegiatan" aria-label="Cari kegiatan" value="{{ request('search') }}">
                <button type="submit" class="btn btn-primary" title="Cari" aria-label="Cari"><i class="bx bx-search"></i></button>
            </div>
            <select name="filter" class="form-select form-select-sm w-auto" aria-label="Saring laporan" onchange="this.form.submit()">
                <option value="">Semua laporan</option>
                <option value="lembur" {{ request('filter') == 'lembur' ? 'selected' : '' }}>Laporan lembur</option>
            </select>
        </form>
    </div>

    <div class="list-group list-group-flush border-top">
        @forelse ($laporan as $data)
            @php
                $lewatMalam = $data->jam_selesai < $data->jam_mulai;
                $lembur = ! $lewatMalam && $data->jam_selesai > '17:00';
                $namaTeknisi = $data->user['name'] ?? '-';
                $namaMitra = $data->mitra['nama'] ?? null;
                $tanggal = \Carbon\Carbon::parse($data->tanggal_kegiatan);
                $jam = formatTime($data->jam_mulai) . '–' . formatTime($data->jam_selesai) . $data->labelLewatHari();
            @endphp
            <div class="list-group-item lk-item">
                <div class="d-flex flex-wrap flex-md-nowrap gap-2 gap-md-3 align-items-start align-items-md-center">
                    <span class="avatar avatar-sm flex-shrink-0 d-none d-md-inline-flex">
                        <span class="avatar-initial rounded-circle bg-label-{{ $lewatMalam ? 'danger' : ($lembur ? 'warning' : 'primary') }}">{{ mb_strtoupper(mb_substr($namaTeknisi, 0, 1)) }}</span>
                    </span>
                    <div class="lk-waktu flex-shrink-0 d-none d-md-block small lh-sm">
                        <div class="fw-semibold">{{ $tanggal->translatedFormat('d M Y') }}</div>
                        <div class="text-muted">{{ $jam }}</div>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex flex-wrap align-items-center gap-1">
                            <h6 class="mb-0 me-1">{{ $namaTeknisi }}</h6>
                            <span class="badge bg-label-secondary text-capitalize">{{ $data->jenis_kegiatan }}@if ($namaMitra) · {{ $namaMitra }}@endif</span>
                            @if ($lewatMalam)
                                <span class="badge bg-label-danger">Lewat malam</span>
                            @elseif ($lembur)
                                <span class="badge bg-label-warning">Lembur</span>
                            @endif
                            @if ($data->diskon != null)
                                <span class="badge bg-danger rounded-pill">{{ $data->diskon }}% Off</span>
                            @endif
                            @foreach ($data->support as $item)
                                <span class="badge bg-label-primary">&commat;{{ $item['name'] }}</span>
                            @endforeach
                        </div>
                        <small class="text-muted d-block d-md-none mt-1">
                            <i class="bx bx-calendar"></i> {{ $tanggal->translatedFormat('d M Y') }}
                            @if ($lewatMalam) → {{ $tanggal->copy()->addDay()->translatedFormat('d M Y') }}@endif
                            · <i class="bx bx-time-five"></i> {{ $jam }}
                        </small>
                        @include('layouts.partials.wo_laporan', ['wo' => $data->workOrder, 'ket' => $data->keterangan_kegiatan])
                        <div class="lk-ket mt-1" title="{{ $data->keterangan_kegiatan }}">{{ $data->keterangan_kegiatan }}</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0 ms-auto" data-bs-toggle="modal" data-bs-target="#laporanModal" data-id="{{ $data->id }}" title="Detail laporan" aria-label="Detail laporan">
                        <i class="bx bx-show-alt"></i><span class="d-none d-sm-inline d-md-none ms-1">Detail</span>
                    </button>
                </div>
            </div>
        @empty
            <div class="list-group-item text-center text-muted py-5">
                <i class="bx bx-history bx-md d-block mb-2"></i>
                Tidak ada laporan.
            </div>
        @endforelse
    </div>
</div>
<div class="mt-4">
    {{ $laporan->withQueryString()->links('pagination::bootstrap-5') }}
</div>

@include('teknisi.partials.modal_detail_laporan')
@endsection

@section('js')
@if (session('whatsappLink'))
    <script>
        window.open(@json(session('whatsappLink')), '_blank');
    </script>
@endif
@endsection

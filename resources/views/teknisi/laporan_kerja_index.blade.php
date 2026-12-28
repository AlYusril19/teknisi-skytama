@extends('layouts.app_sneat')

@section('title', 'Laporan Kegiatan')

{{-- Laporan saya (dibuat sendiri / di-tag). Alur tidak berubah: Edit & Hapus hanya untuk pembuat laporan (draft/reject); rekan yang di-tag memakai "Jam & barang saya". --}}
@php
    $jumlahStatus = collect($jumlahStatus ?? []);
    $statusAktif = request('status');
    $ajukanWo = \App\Services\PengajuanWo::aktif(); // laporan baru wajib dari WO
    $kartuStatus = [
        'reject' => ['Perlu diperbaiki', 'bx-error-circle', 'danger'],
        'draft' => ['Draft', 'bx-edit', 'secondary'],
        'pending' => ['Menunggu admin', 'bx-time-five', 'warning'],
        'selesai' => ['Selesai', 'bx-check-circle', 'success'],
    ];
    $ikonJenis = ['pemasangan' => 'bx-plug', 'perbaikan' => 'bx-wrench', 'pemutusan' => 'bx-unlink', 'migrasi' => 'bx-transfer-alt', 'project' => 'bx-building-house', 'mitra' => 'bx-briefcase'];
    $tautanStatus = fn ($s) => route('laporan.index', array_filter(['search' => request('search'), 'filter' => request('filter'), 'status' => $s]));
@endphp

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Laporan Kegiatan</h4>
        <p class="text-muted mb-0">Laporan yang Anda buat atau yang menandai Anda. Laporan dikirim (Post) akan diperiksa admin.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('laporan-gabung.index') }}" class="btn btn-outline-primary" title="Tim susulan / pengganti: ikut laporan yang sudah dibuat PIC pertama"><i class="bx bx-group me-1"></i> Gabung</a>
        <a href="{{ $ajukanWo ? route('tugas.ajukan') : route('laporan.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1"></i> {{ $ajukanWo ? 'Ajukan WO' : 'Buat Laporan' }}</a>
    </div>
</div>

@include('teknisi.partials.gaya_daftar_laporan')
@includeWhen(\App\Services\IsianLaporan::aktif(), 'teknisi.partials.simpan_isian', ['mode' => 'daftar'])

@foreach ($mintaJam ?? [] as $m)
    <div class="alert alert-warning alert-tetap d-flex flex-wrap justify-content-between align-items-center gap-2 py-2" role="status">
        <span><strong>{{ \App\Services\KehadiranLaporan::nama($m->user_id) }}</strong> menunggu Anda mengisi jam kerja di laporan {{ \Carbon\Carbon::parse($m->tanggal_kegiatan)->translatedFormat('d M Y') }}: {{ \Illuminate\Support\Str::limit($m->keterangan_kegiatan, 60) }}</span>
        <a href="{{ route('laporan-jam-saya.edit', $m->id) }}" class="btn btn-sm btn-warning"><i class="bx bx-time-five me-1"></i> Isi jam saya</a>
    </div>
@endforeach

<div class="row g-2 g-md-3 mb-3 lk-ringkas">
    @foreach ($kartuStatus as $kode => [$label, $ikon, $warna])
        @php $n = (int) ($jumlahStatus[$kode] ?? 0); $aktif = $statusAktif === $kode; @endphp
        <div class="col-6 col-md-3">
            <a href="{{ $tautanStatus($aktif ? null : $kode) }}" class="card h-100 text-body {{ $aktif ? 'border border-' . $warna : '' }}" aria-pressed="{{ $aktif ? 'true' : 'false' }}" title="{{ $aktif ? 'Tampilkan semua' : 'Saring: ' . $label }}">
                <div class="card-body d-flex align-items-center gap-2">
                    <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $warna }}"><i class="bx {{ $ikon }}"></i></span></span>
                    <small class="text-muted text-truncate flex-grow-1">{{ $label }}</small>
                    <span class="fw-bold fs-5">{{ $n }}</span>
                </div>
            </a>
        </div>
    @endforeach
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
        <h5 class="mb-0">
            Daftar laporan
            @if ($statusAktif && isset($kartuStatus[$statusAktif]))
                <span class="badge bg-label-{{ $kartuStatus[$statusAktif][2] }} ms-1">{{ $kartuStatus[$statusAktif][0] }}</span>
                <a href="{{ $tautanStatus(null) }}" class="small fw-normal ms-1">Tampilkan semua</a>
            @endif
        </h5>
        <form action="{{ route('laporan.index') }}" method="GET" class="d-flex flex-wrap flex-md-nowrap gap-2">
            @if ($statusAktif)<input type="hidden" name="status" value="{{ $statusAktif }}">@endif
            <div class="input-group input-group-sm" style="min-width: 12rem; max-width: 18rem;">
                <input type="search" name="search" class="form-control" placeholder="Cari jenis / kegiatan" aria-label="Cari laporan" value="{{ request('search') }}">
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
                $bisaUbah = ! in_array($data->status, ['selesai', 'pending', 'ditutup'], true);
                $pemilik = (string) $data->user_id === (string) session('user_id');
                $warnaStatus = \App\Models\LaporanKerja::warnaStatus($data->status);
                $namaMitra = $data->mitra['nama'] ?? (($data->mitra_luar_id ?? null) ? ($data->mitraLuar->nama ?? null) : null);
                $wo = ($woAsal ?? [])[$data->id] ?? null;
                $tanggal = \Carbon\Carbon::parse($data->tanggal_kegiatan);
                $jam = formatTime($data->jam_mulai) . '–' . formatTime($data->jam_selesai) . $data->labelLewatHari();
                $barisJam = $data->relationLoaded('kehadiran') ? $data->kehadiran : collect();
                $tungguJam = in_array($data->status, ['draft', 'reject'], true) ? $barisJam->where('sumber', 'menunggu') : collect();
                $jamSendiri = ! $pemilik && ! in_array($data->status, ['selesai', 'ditutup'], true); // rekan yang di-tag: hanya jam, tunda, dan barangnya sendiri
                $ikonKendaraan = $data->kendaraan ? ($data->kendaraan->jenis === 'Mobil' ? '🚗' : ($data->kendaraan->jenis === 'Motor' ? '🛵' : '🚲')) : null;
            @endphp
            <div class="list-group-item lk-item">
                <div class="d-flex flex-wrap flex-md-nowrap gap-2 gap-md-3 align-items-start align-items-md-center">
                    <span class="avatar avatar-sm flex-shrink-0 d-none d-md-inline-flex">
                        <span class="avatar-initial rounded bg-label-{{ $warnaStatus }}"><i class="bx {{ $ikonJenis[$data->jenis_kegiatan] ?? 'bx-file' }}"></i></span>
                    </span>
                    <div class="lk-waktu flex-shrink-0 d-none d-md-block small lh-sm">
                        <div class="fw-semibold">{{ $tanggal->translatedFormat('d M Y') }}</div>
                        <div class="text-muted">{{ $jam }}</div>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex flex-wrap align-items-center gap-1">
                            <h6 class="mb-0 me-1"><span class="text-capitalize">{{ $data->jenis_kegiatan }}</span>@if ($namaMitra) · {{ $namaMitra }}@endif</h6>
                            <span class="badge bg-label-{{ $warnaStatus }} badge-status text-capitalize">{{ $data->status ?? 'null' }}</span>
                            @if ($wo)
                                <span class="badge bg-label-info" title="Laporan dari work order">Dari {{ $wo->nomor }}</span>
                                @if ($wo->jumlah_mulai > 1 && in_array($data->status, ['draft', 'reject'], true))
                                    <span class="badge bg-label-warning" title="Work order sempat ditunda: jam laporan perlu diperiksa">Periksa jam</span>
                                @endif
                            @endif
                        </div>
                        <small class="text-muted d-block d-md-none mt-1">
                            <i class="bx bx-calendar"></i> {{ $tanggal->translatedFormat('d M Y') }} · <i class="bx bx-time-five"></i> {{ $jam }}
                            @if ($ikonKendaraan) · {{ $ikonKendaraan }} {{ $data->kendaraan->jenis }} {{ $data->kendaraan->nama }}@endif
                        </small>
                        @if ($data->status === 'ditutup')
                            <div class="small text-danger mt-1">Work order ditolak admin{{ $wo && $wo->pengajuan_catatan ? ': ' . $wo->pengajuan_catatan : '' }}</div>
                        @endif
                        @if ($tungguJam->isNotEmpty())
                            <div class="small text-warning mt-1" title="Laporan baru bisa di-Post setelah semua rekan ini mengisi jamnya"><i class="bx bx-time-five"></i> Menunggu jam {{ $tungguJam->map(fn ($b) => \App\Services\KehadiranLaporan::nama($b->user_id))->implode(', ') }}</div>
                        @endif
                        @include('layouts.partials.wo_laporan', ['wo' => $wo, 'ket' => $data->keterangan_kegiatan])
                        <div class="lk-ket mt-1" title="{{ $data->keterangan_kegiatan }}">{{ $data->keterangan_kegiatan }}</div>
                        @if (count($data->support) || count($data->supportHelper) || $ikonKendaraan)
                            <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                @if ($ikonKendaraan)
                                    <small class="text-muted d-none d-md-inline me-1">{{ $ikonKendaraan }} {{ $data->kendaraan->jenis }} {{ $data->kendaraan->nama }}</small>
                                @endif
                                @foreach ($data->support as $item)
                                    <span class="badge bg-label-primary">&commat;{{ $item['name'] }}</span>
                                @endforeach
                                @foreach ($data->supportHelper as $helper)
                                    <span class="badge bg-label-secondary">&commat;{{ $helper['name'] }} · Helper</span>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="lk-aksi d-flex flex-wrap align-items-center gap-1 flex-shrink-0 mt-1 mt-md-0">
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#laporanModal" data-id="{{ $data->id }}" title="Detail laporan" aria-label="Detail laporan"><i class="bx bx-show-alt"></i><span class="lk-teks ms-1">Detail</span></button>
                        @if ($data->status === 'reject' || $data->status === 'pending')
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-chat-laporan="{{ $data->id }}" title="Komentar" aria-label="Komentar">
                                <span class="d-flex align-items-center" data-laporan-id="{{ $data->id }}">
                                    <i class="bx bx-comment-detail"></i>
                                    <span class="lk-teks ms-1">Komentar</span>
                                    <span class="notif-chat badge rounded-pill bg-danger ms-1" style="{{ $data->chatCount > 0 ? '' : 'display:none' }}">{{ $data->chatCount ?: '' }}</span>
                                </span>
                            </button>
                        @endif
                        @if ($jamSendiri)
                            <a class="btn btn-sm btn-primary" href="{{ route('laporan-jam-saya.edit', $data->id) }}"><i class="bx bx-time-five me-1"></i>Jam & barang saya</a>
                        @endif
                        @if ($bisaUbah && $pemilik)
                            <a class="btn btn-sm btn-primary" href="{{ route('laporan.edit', $data->id) }}"><i class="bx bx-edit-alt me-1"></i>{{ $data->status === 'reject' ? 'Perbaiki' : 'Edit' }}</a>
                                <form action="{{ route('laporan.destroy', $data->id) }}" method="POST" class="ms-auto ms-md-0" onsubmit="return confirm('Hapus laporan ini? Laporan yang dihapus tidak bisa dikembalikan.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus laporan" aria-label="Hapus laporan"><i class="bx bx-trash"></i></button>
                                </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="list-group-item text-center text-muted py-5">
                <i class="bx bx-file bx-md d-block mb-2"></i>
                @if (request('search') || request('filter') || $statusAktif)
                    Tidak ada laporan yang cocok. <a href="{{ route('laporan.index') }}">Tampilkan semua</a>
                @else
                    Belum ada laporan. <a href="{{ $ajukanWo ? route('tugas.ajukan') : route('laporan.create') }}">{{ $ajukanWo ? 'Ajukan WO' : 'Buat laporan pertama' }}</a>
                @endif
            </div>
        @endforelse
    </div>
</div>
<div class="mt-4">
    {{ $laporan->withQueryString()->links('pagination::bootstrap-5') }}
</div>

@include('teknisi.partials.modal_detail_laporan', ['komentar' => true])
@endsection

@section('js')
{{-- Redirect to Chat Whastapp (dulu tercetak di luar section = sebelum <html>) --}}
@if (session('whatsappLink'))
    <script>
        window.open(@json(session('whatsappLink')), '_blank');
    </script>
@endif
{{-- komentar laporan: modal live chat & badge di-handle global oleh layouts/partials/chat_laporan --}}
@endsection

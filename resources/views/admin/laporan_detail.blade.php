@extends('layouts.app_sneat_admin')

@section('content')
{{-- Detail laporan untuk tautan "Laporan #" (work order, aduan). Modal Riwayat Laporan tetap memakai JSON dari route yang sama. --}}
@php
    $warna = \App\Models\LaporanKerja::WARNA_STATUS[$laporan->status] ?? 'secondary';
    $mulai = $laporan->jam_mulai ? substr($laporan->jam_mulai, 0, 5) : '-';
    $selesai = $laporan->jam_selesai ? substr($laporan->jam_selesai, 0, 5) : '-';
@endphp
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2" data-laporan-detail="{{ $laporan->id }}">
    <div>
        <h4 class="fw-bold mb-1">Laporan #{{ $laporan->id }} <span class="badge bg-label-{{ $warna }} align-middle">{{ $laporan->status }}</span></h4>
        <p class="text-muted mb-0">
            {{ \Carbon\Carbon::parse($laporan->tanggal_kegiatan)->translatedFormat('l, d F Y') }} · {{ $mulai }}–{{ $selesai }}
            · {{ ucfirst($laporan->jenis_kegiatan) }}
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($laporan->status === 'pending' && punyaIzin('laporan.approve'))
            <a href="{{ route('laporan-admin.create') }}" class="btn btn-sm btn-primary"><i class="bx bx-check-square me-1"></i> Buka antrean approval</a>
        @endif
        @if ($workOrder)
            <a href="{{ route('work-order.show', $workOrder->id) }}" class="btn btn-sm btn-outline-secondary">{{ $workOrder->nomor }}</a>
        @endif
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('laporan-admin.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="text-muted text-uppercase small mb-2">Kegiatan</h6>
                <div class="mb-3" style="white-space: pre-line">{{ $laporan->keterangan_kegiatan }}</div>
                @include('layouts.partials.wo_laporan', ['wo' => $workOrder, 'ket' => $laporan->keterangan_kegiatan])
                <div class="mb-3">@include('admin.partials.daftar_tunda', ['laporan' => $laporan])</div>
                <h6 class="text-muted text-uppercase small mb-2">Alamat</h6>
                <p class="mb-3">{{ $laporan->alamat_kegiatan ?: '-' }}</p>

                @if (count($barangKeluarView))
                    <h6 class="text-muted text-uppercase small mb-2">Barang keluar</h6>
                    <ul class="mb-3">
                        @foreach ($barangKeluarView as $b)<li>{{ $b['nama'] }} · x{{ $b['jumlah'] }} {{ $b['satuan'] }}@if (! empty($b['oleh_nama'])) <small class="text-muted">· {{ $b['oleh_nama'] }}</small>@endif</li>@endforeach
                    </ul>
                @endif
                @if (count($barangKembaliView))
                    <h6 class="text-muted text-uppercase small mb-2">Barang kembali</h6>
                    <ul class="mb-3">
                        @foreach ($barangKembaliView as $b)<li>{{ $b['nama'] }} · x{{ $b['jumlah'] }} {{ $b['satuan'] }}@if (! empty($b['oleh_nama'])) <small class="text-muted">· {{ $b['oleh_nama'] }}</small>@endif</li>@endforeach
                    </ul>
                @endif

                @if ($galeri->isNotEmpty())
                    <h6 class="text-muted text-uppercase small mb-2">Dokumentasi</h6>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($galeri as $foto)
                            <button type="button" class="btn p-0 border-0" data-galeri-ke="{{ $loop->index }}" aria-label="Buka foto {{ $loop->iteration }} dari {{ $galeri->count() }}">
                                <img src="{{ asset('storage/' . $foto->file_path) }}" alt="Dokumentasi {{ $loop->iteration }}" class="rounded border" style="width: 96px; height: 96px; object-fit: cover" loading="lazy">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-body">
                <h6 class="text-muted text-uppercase small mb-2">Tim</h6>
                <ul class="list-unstyled mb-0">
                    <li><i class="bx bx-user me-1"></i> <strong>{{ $laporan->user['name'] ?? '-' }}</strong> <span class="text-muted small">pembuat laporan</span></li>
                    @php $k = $kantor[(string) $laporan->user_id] ?? null; @endphp
                    @include('admin.partials.kantor_orang')
                    @foreach ($tim as $t)
                        <li><i class="bx bx-user me-1"></i> {{ $t['nama'] }} <span class="text-muted small">{{ $t['helper'] ? 'helper' : 'teknisi' }}</span></li>
                        @php $k = $kantor[$t['id']] ?? null; @endphp
                        @include('admin.partials.kantor_orang')
                    @endforeach
                </ul>
                @include('admin.partials.garis_waktu_tim')
            </div>
        </div>
        {{-- Diskusi: live chat komentar laporan (layouts.partials.chat_laporan), juga untuk laporan yang sudah selesai --}}
        <div class="card mb-3" data-diskusi-laporan>
            <div class="card-body">
                <h6 class="text-muted text-uppercase small mb-2">Diskusi</h6>
                <p class="small text-muted mb-2">
                    Catatan revisi dari atasan, QC, atau tim gudang setelah laporan disetujui. Sebut <strong>@nama</strong> agar teknisi mendapat notifikasi.
                    @if ($jumlahKomentar)<br>{{ $jumlahKomentar }} komentar.@endif
                </p>
                <button type="button" class="btn btn-sm btn-primary" data-chat-laporan="{{ $laporan->id }}">
                    <span class="d-flex align-items-center" data-laporan-id="{{ $laporan->id }}">
                        <i class="bx bx-comment-detail me-1"></i> Buka diskusi
                        <span class="notif-chat badge rounded-pill bg-danger ms-1" style="display:none"></span>
                    </span>
                </button>
            </div>
        </div>
        @include('admin.partials.klaim_kendaraan')
        @if ($tagihan->isNotEmpty())
            <div class="card">
                <div class="card-body">
                    <h6 class="text-muted text-uppercase small mb-2">Tagihan</h6>
                    <table class="table table-sm mb-0">
                        @foreach ($tagihan as $t)
                            <tr><td>{{ $t->nama_biaya }}@if ($a = $t->catatanTransport())<div class="small text-muted">{{ $a }}</div>@endif</td><td class="text-end">Rp {{ number_format((float) $t->total_biaya, 0, ',', '.') }}</td></tr>
                        @endforeach
                        <tr class="fw-bold"><td>Total</td><td class="text-end">Rp {{ number_format((float) $tagihan->sum('total_biaya'), 0, ',', '.') }}</td></tr>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>

@if ($galeri->isNotEmpty())
    {{-- Foto dokumentasi: popup dan bisa digeser (tombol panah, keyboard, atau usap di HP) --}}
    <div class="modal fade" id="galeriModal" tabindex="-1" aria-label="Foto dokumentasi" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div class="modal-content bg-dark border-0">
                <div class="modal-header border-0 py-2">
                    <span class="text-white small" data-galeri-posisi>1 / {{ $galeri->count() }}</span>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body p-0">
                    <div id="galeriCarousel" class="carousel slide" data-bs-interval="false" data-bs-touch="true" data-bs-keyboard="true">
                        <div class="carousel-inner">
                            @foreach ($galeri as $foto)
                                <div class="carousel-item {{ $loop->first ? 'active' : '' }}">
                                    <img src="{{ asset('storage/' . $foto->file_path) }}" class="d-block mx-auto" alt="Dokumentasi {{ $loop->iteration }}"
                                        style="max-height: 80vh; max-width: 100%; object-fit: contain">
                                </div>
                            @endforeach
                        </div>
                        @if ($galeri->count() > 1)
                            <button class="carousel-control-prev" type="button" data-bs-target="#galeriCarousel" data-bs-slide="prev" aria-label="Foto sebelumnya">
                                <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                            </button>
                            <button class="carousel-control-next" type="button" data-bs-target="#galeriCarousel" data-bs-slide="next" aria-label="Foto berikutnya">
                                <span class="carousel-control-next-icon" aria-hidden="true"></span>
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var modalEl = document.getElementById('galeriModal');
        var carouselEl = document.getElementById('galeriCarousel');
        if (!modalEl || !carouselEl || !window.bootstrap) return;
        var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        var carousel = bootstrap.Carousel.getOrCreateInstance(carouselEl, { interval: false, ride: false, touch: true, keyboard: true });
        var posisi = modalEl.querySelector('[data-galeri-posisi]');
        var total = carouselEl.querySelectorAll('.carousel-item').length;
        carouselEl.addEventListener('slid.bs.carousel', function (e) { posisi.textContent = (e.to + 1) + ' / ' + total; });
        document.querySelectorAll('[data-galeri-ke]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var ke = Number(btn.dataset.galeriKe);
                carousel.to(ke);
                posisi.textContent = (ke + 1) + ' / ' + total;
                modal.show();
            });
        });
        // panah kiri/kanan saat popup terbuka
        modalEl.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft') carousel.prev();
            if (e.key === 'ArrowRight') carousel.next();
        });
    });
    </script>
@endif
@endsection

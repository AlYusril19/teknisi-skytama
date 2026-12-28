@extends('layouts.app_sneat_mitra')

@section('title', 'Beranda')

{{-- Beranda mitra. Isi dari App\Services\BerandaMitra; bagian yang gagal dimuat bernilai null dan tidak ditampilkan. --}}
@section('content')
@include('modal_himbauan')
@php
    $tgl = fn ($t, $format) => \Carbon\Carbon::parse($t)->locale('id')->translatedFormat($format);
    $terhubung = $keteranganPelanggan === null;
    // tepat satu tagihan yang harus dibayar: tombol langsung ke halaman bayarnya
    $urlBayar = $tagihan && $tagihan['harusBayar'] === 1
        ? route('pembayaran-mitra.show', $tagihan['daftar']->first()['model']->id)
        : route('penagihan-mitra.index');
    $adaTagihan = ($tagihan && $tagihan['jumlah']) || $berjalan;
    $adaKiri = $kabar || $adaTagihan;
@endphp

<div class="bm">
    @include('mitra.keterangan_pelanggan')

    {{-- ===== Yang harus dibayar + aksi cepat ===== --}}
    <section class="bm-utama mb-3" aria-label="Ringkasan tagihan">
        <div class="bm-salam">Halo, {{ $userName }}</div>
        @if ($terhubung && $tagihan)
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3">
                <div>
                    @if ($tagihan['sisa'] > 0)
                        <div class="bm-kecil">Harus dibayar</div>
                        <div class="bm-besar">{{ formatRupiah($tagihan['sisa']) }}</div>
                        <div class="bm-kecil">dari {{ $tagihan['harusBayar'] }} tagihan</div>
                    @elseif ($tagihan['jumlah'])
                        <div class="bm-besar">Menunggu konfirmasi</div>
                        <div class="bm-kecil">Tidak ada yang perlu dibayar lagi saat ini</div>
                    @else
                        <div class="bm-besar">Tidak ada tagihan</div>
                        <div class="bm-kecil">Tidak ada yang perlu dibayar saat ini</div>
                    @endif
                </div>
                @if ($tagihan['sisa'] > 0)
                    <a href="{{ $urlBayar }}" class="btn btn-light bm-bayar"><i class="bx bx-credit-card me-1"></i>Bayar</a>
                @endif
            </div>
            @if ($tagihan['menunggu'] > 0 || $saldo > 0)
                <div class="bm-catatan">
                    @if ($tagihan['menunggu'] > 0)<a href="{{ route('penagihan-mitra.index') }}"><i class="bx bx-time-five"></i> {{ formatRupiah($tagihan['menunggu']) }} sedang dicek admin</a>@endif
                    @if ($saldo > 0)<a href="{{ route('penagihan-mitra.index') }}"><i class="bx bx-wallet"></i> Saldo {{ formatRupiah($saldo) }}</a>@endif
                </div>
            @endif
        @endif
        <nav class="bm-cepat" aria-label="Aksi cepat">
            <a href="{{ route('booking-mitra.index') }}"><i class="bx bx-calendar-plus"></i><span>Booking</span></a>
            <a href="{{ route('penagihan-mitra.index') }}"><i class="bx bx-receipt"></i><span>Tagihan</span></a>
            <a href="{{ route('laporan-mitra.index') }}"><i class="bx bx-notepad"></i><span>Pekerjaan</span></a>
            <a href="{{ route('aduan-mitra.index') }}"><i class="bx bx-message-error"></i><span>Aduan</span></a>
        </nav>
    </section>

    @if ($terhubung)
    <div class="row gy-0 gx-0 gx-lg-3">
        @if ($adaKiri)
        <div class="col-lg-6">
            {{-- ===== Kabar: hanya muncul bila ada ===== --}}
            @if ($kabar)
                <div class="card mb-3"><div class="card-body">
                    <h5 class="bm-judul">Kabar terbaru</h5>
                    @foreach ($kabar as $k)
                        <a href="{{ $k['url'] }}" class="bm-baris">
                            <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $k['warna'] }}"><i class="bx {{ $k['ikon'] }}"></i></span></span>
                            <span class="bm-isi"><strong>{{ $k['judul'] }}</strong><small>{{ $k['ket'] }}</small></span>
                            <i class="bx bx-chevron-right"></i>
                        </a>
                    @endforeach
                </div></div>
            @endif

            {{-- ===== Tagihan terbuka + pekerjaan yang belum ditagih ===== --}}
            @if ($adaTagihan)
                <div class="card mb-3"><div class="card-body">
                    <div class="bm-kepala"><h5 class="bm-judul">Tagihan</h5><a href="{{ route('penagihan-mitra.index') }}">Lihat semua</a></div>
                    @foreach ($tagihan['daftar'] ?? [] as $t)
                        @php $p = $t['model']; @endphp
                        <a href="{{ route('pembayaran-mitra.show', $p->id) }}" class="bm-baris" data-tagihan="{{ $p->id }}">
                            <span class="bm-isi">
                                <strong>{{ $tgl($p->tanggal_tagihan, 'j M Y') }}</strong>
                                <small class="text-truncate">
                                    @if ($banyakPelanggan && $p->pelanggan_nama){{ $p->pelanggan_nama }} · @endif
                                    @if ($p->tanggal_jatuh_tempo && $t['sisa'] > 0)jatuh tempo {{ $tgl($p->tanggal_jatuh_tempo, 'j M') }}
                                    @elseif ($t['persen'])terbayar {{ $t['persen'] }}%
                                    @else{{ $p->nomorInvoice() }}@endif
                                </small>
                            </span>
                            <span class="text-end flex-shrink-0">
                                @if ($t['sisa'] > 0)
                                    <strong>{{ formatRupiah($t['sisa']) }}</strong>
                                    <small>{{ $t['menunggu'] > 0 ? 'sisa · sebagian dicek admin' : ($t['persen'] ? 'sisa' : 'belum dibayar') }}</small>
                                @else
                                    <strong>{{ formatRupiah($t['menunggu']) }}</strong><small>sedang dicek admin</small>
                                @endif
                            </span>
                            <i class="bx bx-chevron-right"></i>
                        </a>
                    @endforeach
                    @if ($tagihan && $tagihan['jumlah'] > $tagihan['daftar']->count())
                        <a href="{{ route('penagihan-mitra.index') }}" class="bm-lagi">{{ $tagihan['jumlah'] - $tagihan['daftar']->count() }} tagihan lagi</a>
                    @endif
                    @foreach ($berjalan as $b)
                        <a href="{{ route('coming-soon.index', ['tahun' => $b['tahun']]) }}" class="bm-baris" data-belum-ditagih="{{ $b['tahun'] }}">
                            <span class="bm-isi"><strong>Belum ditagih{{ count($berjalan) > 1 ? ' ' . $b['tahun'] : '' }}</strong><small>{{ $b['jumlah'] }} pekerjaan selesai</small></span>
                            <i class="bx bx-chevron-right"></i>
                        </a>
                    @endforeach
                </div></div>
            @endif

        </div>
        @endif

        <div class="{{ $adaKiri ? 'col-lg-6' : 'col-12' }}">
            {{-- ===== Order berjalan ===== --}}
            @if ($booking)
                <div class="card mb-3"><div class="card-body">
                    <div class="bm-kepala"><h5 class="bm-judul">Order berjalan</h5><a href="{{ route('booking-mitra.index') }}">{{ $booking['jumlah'] > $booking['daftar']->count() ? 'Lihat ' . $booking['jumlah'] . ' order' : 'Buat order' }}</a></div>
                    @forelse ($booking['daftar'] as $b)
                        @php [$label, $warna] = $b->statusTampil(); @endphp
                        <a href="{{ route('booking-mitra.index') }}#booking-{{ $b->id }}" class="bm-baris">
                            <span class="bm-isi">
                                <strong class="text-truncate">{{ $b->labelJenis() }} · {{ $b->alamat }}</strong>
                                <small>{{ $b->jadwal_setuju ? $tgl($b->jadwal_setuju, 'D, j M H:i') : $tgl($b->jadwal_minta, 'D, j M H:i') . ' (permintaan)' }}</small>
                                <span class="badge bg-label-{{ $warna }} mt-1">{{ $label }}</span>
                            </span>
                            <i class="bx bx-chevron-right"></i>
                        </a>
                    @empty
                        <p class="text-muted mb-0">Tidak ada order yang sedang berjalan.</p>
                    @endforelse
                </div></div>
            @endif

            {{-- ===== Pekerjaan: tanpa nominal, biayanya ada di halaman Tagihan ===== --}}
            @if ($pekerjaan)
            <div class="card mb-3"><div class="card-body">
                <div class="bm-kepala"><h5 class="bm-judul">Pekerjaan selesai</h5>@if ($pekerjaan['daftar']->isNotEmpty())<a href="{{ route('laporan-mitra.index') }}">Lihat semua</a>@endif</div>
                @if ($pekerjaan['bulanIni'])<p class="text-muted small mb-0">{{ $pekerjaan['bulanIni'] }} pekerjaan bulan ini</p>@endif
                @forelse ($pekerjaan['daftar'] as $l)
                    <a href="{{ route('laporan-mitra.index', ['bulan' => \Carbon\Carbon::parse($l->tanggal_kegiatan)->format('Y-m')]) }}" class="bm-baris" data-laporan="{{ $l->id }}">
                        <span class="bm-isi">
                            <strong class="text-truncate">{{ $l->keterangan_kegiatan ?: 'Pekerjaan' }}</strong>
                            <small class="text-truncate">{{ $tgl($l->tanggal_kegiatan, 'j M Y') }} · {{ \App\Services\JedaLaporan::teksDurasi($l->durasiBersihDetik()) }}{{ $l->alamat_kegiatan ? ' · ' . $l->alamat_kegiatan : '' }}</small>
                        </span>
                        <i class="bx bx-chevron-right"></i>
                    </a>
                @empty
                    <p class="text-muted mb-0">Belum ada pekerjaan yang selesai. <a href="{{ route('booking-mitra.index') }}">Booking order pertama</a></p>
                @endforelse
            </div></div>
            @endif
        </div>
    </div>
    @endif
</div>
@endsection

@section('js')
<style>
    .bm { --bm-garis: var(--tm-garis, #e4e6e8); --bm-judul: var(--tm-judul, #435971); --bm-redup: var(--tm-redup, #6d7780); font-variant-numeric: tabular-nums; }
    .bm-judul { font-size: 1rem !important; font-weight: 600; margin-bottom: 0; }
    .bm-kepala { display: flex; justify-content: space-between; align-items: center; gap: .75rem; }
    .bm-kepala > a, .bm-lagi { font-size: .8125rem; white-space: nowrap; padding: .4rem 0; }

    /* warna mengikuti tema pengguna, digelapkan supaya tulisan putih selalu terbaca (sama dengan beranda teknisi) */
    .bm-utama { border-radius: .5rem; padding: 1.1rem; color: #fff; background: #43459f; background: color-mix(in srgb, var(--bs-primary, #696cff) 52%, #171a3a); display: flex; flex-direction: column; gap: .9rem; }
    .bm-salam { font-weight: 500; }
    .bm-kecil { font-size: .8125rem; opacity: .85; }
    .bm-besar { font-size: 1.625rem; font-weight: 600; line-height: 1.25; }
    .bm-bayar { min-height: 44px; min-width: 7rem; display: inline-flex; align-items: center; justify-content: center; }
    .bm-catatan { display: flex; flex-wrap: wrap; gap: .25rem 1.25rem; font-size: .8125rem; }
    .bm-catatan a { color: #fff; padding: .25rem 0; }
    .bm-cepat { display: flex; gap: .5rem; }
    .bm-cepat a { flex: 1 1 0; min-width: 0; min-height: 60px; padding: .55rem .25rem; border-radius: .5rem; background: rgba(255, 255, 255, .13); color: #fff; text-align: center; font-size: .75rem; line-height: 1.2; transition: background .15s; }
    .bm-cepat a:hover, .bm-cepat a:focus-visible { background: rgba(255, 255, 255, .26); color: #fff; }
    .bm-cepat i { display: block; font-size: 1.35rem; margin-bottom: .2rem; }

    .bm .card-body { padding: 1rem 1.1rem; }
    .bm-baris { display: flex; align-items: center; gap: .6rem; min-height: 44px; padding: .6rem 0; color: inherit; border-top: 1px solid var(--bm-garis); }
    .bm-kepala + .bm-baris, .bm-judul + .bm-baris { border-top: 0; }
    .bm-baris strong { font-weight: 600; color: var(--bm-judul); }
    .bm-baris:hover strong { color: var(--tm-utama-teks, var(--bs-primary)); }
    .bm-baris small { color: var(--bm-redup); }
    .bm-baris .text-end > * { display: block; }
    .bm-baris > .bx-chevron-right { color: var(--bm-redup); margin-right: -.3rem; }
    .bm-isi { flex: 1 1 0; min-width: 0; }
    .bm-isi > strong, .bm-isi > small { display: block; }
    .bm-lagi { display: block; }

</style>
@endsection

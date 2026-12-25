@extends($layout)

@section('title', 'Panduan')

@section('content')
{{-- Panduan pemakaian. Isi: config/panduan.php, disaring per role & izin oleh App\Services\Panduan.
     Pencarian & sorotan kata berjalan di browser; ?q= dan #topik bisa dibagikan. --}}
@php
    $tebal = fn ($teks) => preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e($teks));
    $namaRole = \App\Services\HakAkses::peran(session('user_role'))['nama'] ?? ucfirst((string) session('user_role'));
@endphp
<style>
    .pd-kepala { background: linear-gradient(135deg, rgba(105,108,255,.12), rgba(105,108,255,.02)); }
    .pd-cari { max-width: 640px; }
    .pd-cari .form-control { font-size: 1rem; }
    .pd-topik .accordion-button { gap: .75rem; }
    .pd-topik .accordion-button .pd-ikon { width: 2.25rem; height: 2.25rem; flex: 0 0 2.25rem; }
    .pd-langkah { counter-reset: langkah; list-style: none; padding-left: 0; }
    .pd-langkah li { counter-increment: langkah; position: relative; padding: .35rem 0 .35rem 2.6rem; min-height: 2.2rem; }
    .pd-langkah li::before { content: counter(langkah); position: absolute; left: 0; top: .25rem; width: 1.9rem; height: 1.9rem;
        border-radius: 50%; background: #696cff; color: #fff; font-weight: 600; display: flex; align-items: center; justify-content: center; font-size: .9rem; }
    .pd-topik mark, .pd-faq mark { background: #ffe58a; padding: 0 .1em; border-radius: 2px; color: inherit; }
    .pd-sorot { animation: pdSorot 2s ease-out 1; }
    @keyframes pdSorot { 0% { box-shadow: 0 0 0 4px rgba(105,108,255,.6); } 100% { box-shadow: 0 0 0 0 rgba(105,108,255,0); } }
    .pd-kelompok-judul { scroll-margin-top: 6rem; }
    .pd-topik .accordion-item { scroll-margin-top: 6rem; }
    @media (max-width: 575.98px) {
        .pd-aksi .btn { flex: 1 1 100%; }
    }
</style>

<div class="card pd-kepala mb-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <h4 class="fw-bold mb-1"><i class="bx bx-book-open me-1"></i> Panduan</h4>
                <p class="text-muted mb-0">Cara memakai web ini, khusus untuk akun Anda (<strong>{{ $namaRole }}</strong>). Klik topik untuk membuka langkah-langkahnya.</p>
            </div>
            @if (isset($topik['mulai']['tur']))
                <button type="button" class="btn btn-sm btn-outline-primary" data-tur='@json($topik['mulai']['tur'])' data-tur-judul="{{ $topik['mulai']['judul'] }}">
                    <i class="bx bx-play-circle me-1"></i> Tur singkat tampilan
                </button>
            @endif
        </div>
        <form class="pd-cari mt-3" role="search" onsubmit="return false">
            <label for="panduan-cari" class="form-label">Cari panduan</label>
            <div class="input-group input-group-merge">
                <span class="input-group-text"><i class="bx bx-search"></i></span>
                <input type="search" class="form-control" id="panduan-cari" name="q" value="{{ $q }}" autocomplete="off"
                       placeholder="Contoh: absen, nota bensin, tagihan, ditolak" aria-describedby="panduan-info">
                <button type="button" class="btn btn-outline-secondary d-none" id="panduan-salin-cari" title="Salin tautan hasil pencarian">
                    <i class="bx bx-link"></i><span class="d-none d-sm-inline ms-1">Salin tautan</span>
                </button>
            </div>
            <div class="form-text" id="panduan-info" aria-live="polite">{{ count($topik) }} topik tersedia untuk Anda.</div>
        </form>
        <div class="d-flex flex-wrap gap-2 mt-3" id="panduan-kelompok">
            @foreach ($namaKelompok as $kode => $nama)
                <a href="#kelompok-{{ $kode }}" class="badge bg-label-primary text-decoration-none py-2 px-3">{{ $nama }}</a>
            @endforeach
            @if ($faq)
                <a href="#faq" class="badge bg-label-secondary text-decoration-none py-2 px-3">Tanya jawab</a>
            @endif
        </div>
    </div>
</div>

<div id="panduan-kosong" class="card mb-4 d-none" role="status">
    <div class="card-body text-center py-5">
        <i class="bx bx-search-alt display-6 text-muted"></i>
        <h5 class="mt-2 mb-1">Panduan untuk “<span id="panduan-kosong-kata"></span>” tidak ditemukan</h5>
        <p class="text-muted mb-3">Coba kata lain yang lebih umum, periksa ejaan, atau pilih salah satu di bawah ini.</p>
        <p class="mb-2 d-none" id="panduan-maksud">Maksud Anda: <a href="#" id="panduan-maksud-kata" class="fw-semibold"></a>?</p>
        <div class="d-flex flex-wrap justify-content-center gap-2" id="panduan-saran">
            @foreach (array_slice($topik, 0, 6, true) as $id => $t)
                <a href="#{{ $id }}" class="btn btn-sm btn-outline-primary" data-saran-topik="{{ $id }}"><i class="bx {{ $t['ikon'] }} me-1"></i>{{ $t['judul'] }}</a>
            @endforeach
        </div>
        <button type="button" class="btn btn-link mt-2" id="panduan-reset">Tampilkan semua panduan</button>
    </div>
</div>

<div class="pd-topik">
@foreach ($namaKelompok as $kode => $nama)
    <section class="mb-4" data-kelompok="{{ $kode }}">
        <h5 class="pd-kelompok-judul text-muted text-uppercase small fw-semibold mb-2" id="kelompok-{{ $kode }}">{{ $nama }}</h5>
        <div class="accordion" id="acc-{{ $kode }}">
        @foreach ($kelompok[$kode] as $id => $t)
            @php
                $cari = implode(' ', array_merge([$t['judul'], $t['ringkas'], $t['kata_kunci'] ?? ''], $t['langkah'] ?? [], $t['tips'] ?? []));
                $cari = mb_strtolower(str_replace('**', '', $cari));
            @endphp
            <div class="accordion-item card mb-2" id="{{ $id }}" data-topik="{{ $id }}" data-cari="{{ $cari }}">
                <h2 class="accordion-header" id="kepala-{{ $id }}">
                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#isi-{{ $id }}"
                            aria-expanded="false" aria-controls="isi-{{ $id }}">
                        <span class="pd-ikon avatar-initial rounded bg-label-primary d-flex align-items-center justify-content-center"><i class="bx {{ $t['ikon'] }} fs-5"></i></span>
                        <span class="d-flex flex-column text-start">
                            <span class="fw-semibold" data-sorot>{{ $t['judul'] }}</span>
                            <small class="text-muted fw-normal" data-sorot>{{ $t['ringkas'] }}</small>
                        </span>
                    </button>
                </h2>
                <div id="isi-{{ $id }}" class="accordion-collapse collapse" aria-labelledby="kepala-{{ $id }}">
                    <div class="accordion-body">
                        <ol class="pd-langkah mb-3" data-sorot>
                            @foreach ($t['langkah'] ?? [] as $l)
                                <li>{!! $tebal($l) !!}</li>
                            @endforeach
                        </ol>
                        @if (! empty($t['catatan']))
                            <div class="alert alert-primary py-2 mb-2 small" data-sorot><i class="bx bx-info-circle me-1"></i>{{ $t['catatan'] }}</div>
                        @endif
                        @if (! empty($t['tips']))
                            <div class="alert alert-secondary py-2 mb-3 small" data-sorot>
                                <div class="fw-semibold mb-1"><i class="bx bx-bulb me-1"></i>Tips</div>
                                <ul class="mb-0 ps-3">
                                    @foreach ($t['tips'] as $tip)
                                        <li>{!! $tebal($tip) !!}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        <div class="d-flex flex-wrap gap-2 pd-aksi">
                            @foreach ($t['tautan'] as $l)
                                <a href="{{ $l['url'] }}" class="btn btn-sm btn-primary"><i class="bx bx-link-external me-1"></i>{{ $l['label'] }}</a>
                            @endforeach
                            @if ($t['tur'])
                                <button type="button" class="btn btn-sm btn-outline-primary" data-tur='@json($t['tur'])' data-tur-judul="{{ $t['judul'] }}">
                                    <i class="bx bx-play-circle me-1"></i>Tunjukkan di halaman
                                </button>
                            @endif
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-salin="{{ $id }}" title="Salin tautan topik ini">
                                <i class="bx bx-link me-1"></i>Salin tautan
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
        </div>
    </section>
@endforeach
</div>

@if ($faq)
<section class="mb-4 pd-faq" id="faq" data-kelompok="faq">
    <h5 class="pd-kelompok-judul text-muted text-uppercase small fw-semibold mb-2">Tanya jawab singkat</h5>
    <div class="accordion" id="acc-faq">
        @foreach ($faq as $i => $f)
            <div class="accordion-item card mb-2" data-faq data-cari="{{ mb_strtolower($f['t'] . ' ' . $f['j']) }}">
                <h2 class="accordion-header" id="faq-k-{{ $i }}">
                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq-{{ $i }}" aria-expanded="false" aria-controls="faq-{{ $i }}">
                        <span data-sorot><i class="bx bx-help-circle me-2 text-primary"></i>{{ $f['t'] }}</span>
                    </button>
                </h2>
                <div id="faq-{{ $i }}" class="accordion-collapse collapse" aria-labelledby="faq-k-{{ $i }}">
                    <div class="accordion-body" data-sorot>{{ $f['j'] }}</div>
                </div>
            </div>
        @endforeach
    </div>
</section>
@endif

<p class="text-muted small">Masih bingung? Tanyakan ke admin, atau gunakan tombol <i class="bx bx-help-circle"></i> di kanan atas setiap halaman untuk membuka panduan halaman itu.</p>
@endsection

@section('js')
<script>
window.PANDUAN_SINONIM = @json($sinonim);
</script>
<script src="{{ asset('js/panduan.js') }}?v=1"></script>
@endsection

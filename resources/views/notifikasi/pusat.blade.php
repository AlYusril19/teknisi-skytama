@extends($layout)

@section('content')
{{-- Pusat notifikasi: riwayat notifikasi milik user yang login (Telegram, komentar laporan, mention). Disimpan {{ \App\Services\PusatNotifikasi::SIMPAN_HARI }} hari. --}}
@php
    $gaya = [
        'komentar' => ['bx-message-rounded-dots', 'primary', 'Komentar'],
        'mention' => ['bx-at', 'info', 'Anda disebut'],
        'telegram' => ['bx-paper-plane', 'secondary', 'Telegram'],
        'wo' => ['bx-time', 'warning', 'Work order'],
    ];
@endphp
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2" data-pusat-notifikasi>
    <div>
        <h4 class="fw-bold mb-1">Pusat Notifikasi</h4>
        <p class="text-muted mb-0">Riwayat notifikasi Anda selama {{ \App\Services\PusatNotifikasi::SIMPAN_HARI }} hari terakhir.</p>
    </div>
    @if ($jumlahBelum)
        <form method="POST" action="{{ route('notifikasi.pusat.baca-semua') }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bx bx-check-double me-1"></i> Tandai semua dibaca</button>
        </form>
    @endif
</div>

<div class="card">
    <div class="card-header border-bottom py-2">
        <ul class="nav nav-pills gap-1">
            <li class="nav-item">
                <a class="nav-link py-1 {{ $belum ? '' : 'active' }}" href="{{ route('notifikasi.pusat') }}" @if (! $belum) aria-current="page" @endif>Semua</a>
            </li>
            <li class="nav-item">
                <a class="nav-link py-1 {{ $belum ? 'active' : '' }}" href="{{ route('notifikasi.pusat', ['belum' => 1]) }}" @if ($belum) aria-current="page" @endif>
                    Belum dibaca @if ($jumlahBelum)<span class="badge rounded-pill bg-danger ms-1">{{ $jumlahBelum }}</span>@endif
                </a>
            </li>
        </ul>
    </div>

    @if ($notifikasi->isEmpty())
        <div class="card-body text-center text-muted py-5">
            <i class="bx bx-bell-off bx-md d-block mb-2"></i>
            {{ $belum ? 'Semua notifikasi sudah dibaca.' : 'Belum ada notifikasi.' }}
        </div>
    @else
        <div class="list-group list-group-flush">
            @foreach ($notifikasi as $n)
                @php [$ikon, $warna, $label] = $gaya[$n->jenis] ?? $gaya['telegram']; @endphp
                <a href="{{ route('notifikasi.buka', $n->id) }}" class="list-group-item list-group-item-action d-flex gap-3 py-3 " @unless ($n->dibaca_at) style="background: rgba(105, 108, 255, .07)" @endunless
                   data-notifikasi="{{ $n->id }}" data-dibaca="{{ $n->dibaca_at ? 1 : 0 }}">
                    <span class="avatar avatar-sm flex-shrink-0">
                        <span class="avatar-initial rounded-circle bg-label-{{ $warna }}"><i class="bx {{ $ikon }}"></i></span>
                    </span>
                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <h6 class="mb-1 {{ $n->dibaca_at ? 'fw-normal' : 'fw-bold' }}">
                                @unless ($n->dibaca_at)<span class="badge badge-dot bg-danger me-1" title="Belum dibaca"></span>@endunless
                                {{ $n->judul }}
                            </h6>
                            <small class="text-muted text-nowrap" title="{{ $n->created_at?->format('d-m-Y H:i') }}">{{ $n->created_at?->diffForHumans() }}</small>
                        </div>
                        @if ($n->isi)
                            <div class="small text-body mb-1" style="white-space: pre-line">{{ \Illuminate\Support\Str::limit($n->isi, 400) }}</div>
                        @endif
                        <small class="text-muted">
                            {{ $label }}
                            @if ($n->laporan_id) · Laporan #{{ $n->laporan_id }}@endif
                            · {{ $n->created_at?->translatedFormat('d M Y H:i') }}
                            @if ($n->url) · <span class="text-primary">Buka <i class="bx bx-right-arrow-alt"></i></span>@endif
                        </small>
                    </div>
                </a>
            @endforeach
        </div>
        @if ($notifikasi->hasPages())
            <div class="card-body">{{ $notifikasi->links() }}</div>
        @endif
    @endif
</div>
@endsection

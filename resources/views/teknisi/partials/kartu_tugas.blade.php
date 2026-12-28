{{-- Kartu work order di daftar tugas teknisi. $tombol: null | 'ambil' | 'gabung' --}}
<div class="card mb-3 {{ $w->urgen ? 'border border-danger' : ($w->massal ? 'border border-warning' : '') }}">
    <div class="card-body py-3">
        <div class="d-flex justify-content-between gap-2">
            <a href="{{ route('tugas.show', $w->id) }}" class="text-body text-decoration-none flex-grow-1" style="min-width: 0">
                <div class="fw-semibold">{{ $w->jenis->nama ?? '-' }} · {{ $w->sasaran() }}</div>
                @if ($w->urgen || $w->massal || $w->diutamakan || $w->rating_maks)<div class="my-1">{!! $w->badgePrioritas() !!}</div>@endif
                @if (\App\Services\PengajuanWo::ajuan($w))<div class="my-1">{!! \App\Services\PengajuanWo::lencana($w) !!}</div>@endif
                <div class="small text-muted">{{ $w->nomor }} · {{ \Illuminate\Support\Str::limit($w->alamatTampil(), 60) }}</div>
                <div class="small text-muted">{{ \Illuminate\Support\Str::limit($w->deskripsi, 90) }}</div>
                <div class="small {{ $w->terlambat() ? 'text-danger fw-semibold' : '' }}">
                    <i class="bx bx-time-five"></i> {{ $w->jadwal?->format('d-m-Y H:i') ?? 'tanpa jadwal' }}
                </div>
            </a>
            <div class="text-end d-flex flex-column align-items-end gap-1">
                {!! $w->badgeStatus() !!}
                @if (in_array($w->prioritas, ['tinggi', 'darurat'], true))
                    <span class="badge {{ $w->prioritas === 'darurat' ? 'bg-danger' : 'bg-label-danger' }}">{{ \App\Models\WorkOrder::PRIORITAS[$w->prioritas] }}</span>
                @endif
                @if ($tombol === 'ambil')
                    <form method="POST" action="{{ route('tugas.ambil', $w->id) }}" onsubmit="return confirm('Ambil {{ $w->nomor }}?')">
                        @csrf
                        <button class="btn btn-sm btn-primary mt-1"><i class="bx bx-hand"></i> Ambil</button>
                    </form>
                @elseif ($tombol === 'gabung')
                    <form method="POST" action="{{ route('tugas.gabung', $w->id) }}" onsubmit="return confirm('Ikut membantu {{ $w->nomor }}?')">
                        @csrf
                        <button class="btn btn-sm btn-outline-primary mt-1"><i class="bx bx-group"></i> Gabung</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- C3: linimasa riwayat pelanggan (RiwayatPelanggan::untuk). Hanya jenis yang boleh dilihat user yang muncul. --}}
@php
    $ikon = ['tiket' => ['bx-message-square-error', 'Tiket'], 'work_order' => ['bx-wrench', 'Work order'], 'laporan' => ['bx-file', 'Laporan kerja'], 'gangguan' => ['bx-wifi-off', 'Gangguan']];
@endphp
<div class="card">
    <h5 class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        Riwayat pelanggan
        <small class="text-muted fw-normal">dari data web teknisi · terbaru di atas · maks {{ \App\Services\RiwayatPelanggan::BATAS }}</small>
    </h5>
    @if ($riwayat->isEmpty())
        <div class="card-body text-muted">Belum ada tiket, work order, laporan, atau gangguan yang tercatat untuk pelanggan ini.</div>
    @else
        <ul class="list-group list-group-flush">
            @foreach ($riwayat as $r)
                <li class="list-group-item d-flex gap-3">
                    <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-secondary"><i class="bx {{ $ikon[$r['jenis']][0] ?? 'bx-circle' }}"></i></span></span>
                    <div class="flex-grow-1" style="min-width:0">
                        <div class="d-flex justify-content-between flex-wrap gap-1">
                            <div>
                                <span class="text-muted small">{{ $ikon[$r['jenis']][1] ?? $r['jenis'] }}</span>
                                @if ($r['url'])
                                    <a href="{{ $r['url'] }}" class="fw-semibold">{{ $r['judul'] }}</a>
                                @else
                                    <span class="fw-semibold">{{ $r['judul'] }}</span>
                                @endif
                                <span class="badge {{ $r['warna'] }}">{{ $r['status'] }}</span>
                                @if (! empty($r['massal']))<span class="badge bg-label-danger">gangguan massal (desa)</span>@endif
                            </div>
                            <small class="text-muted text-nowrap">{{ $r['waktu']?->format('d/m/Y H:i') ?? '-' }}</small>
                        </div>
                        @if ($r['ket'])
                            <div class="small text-muted text-truncate">{{ \Illuminate\Support\Str::limit($r['ket'], 160) }}</div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>

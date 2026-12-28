{{-- Rekap tagihan per bulan (tertutup, dibuka bila perlu). Perlu $penagihans yang sudah dihitung di mitra_penagihan_index dan $tahunDipilih. --}}
@php
    $perBulan = $penagihans->groupBy(fn ($p) => \Carbon\Carbon::parse($p->tanggal_tagihan)->month)->sortKeys();
    $terbesar = max(1, $perBulan->max(fn ($b) => $b->sum('nominal')) ?? 0);
@endphp
@if ($perBulan->isNotEmpty())
<details class="card mb-4" id="rekapBulanan">
    <summary class="card-body d-flex align-items-center gap-2 py-3" style="cursor: pointer">
        <i class="bx bx-bar-chart-alt-2 text-primary"></i><span class="fw-semibold flex-grow-1">Rekap per bulan {{ $tahunDipilih }}</span><i class="bx bx-chevron-down"></i>
    </summary>
    <div class="px-4 pb-3">
        @foreach ($perBulan as $bulan => $isi)
            @php $sisaBulan = $isi->sum('sisa'); $tungguBulan = $isi->sum('menunggu'); @endphp
            <div class="py-2 border-top" data-rekap="{{ $bulan }}">
                <div class="d-flex justify-content-between gap-3">
                    <span>{{ \Carbon\Carbon::create((int) $tahunDipilih, $bulan, 1)->locale('id')->translatedFormat('F') }} <small class="text-muted">· {{ $isi->count() }} tagihan</small></span>
                    <span class="fw-semibold text-nowrap">{{ formatRupiah($isi->sum('nominal')) }}</span>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <div class="flex-grow-1" aria-hidden="true"><div class="bg-primary rounded" style="height: 6px; opacity: .55; width: {{ round($isi->sum('nominal') / $terbesar * 100, 1) }}%"></div></div>
                    <small class="text-muted text-nowrap">{{ $sisaBulan > 0 ? 'sisa ' . formatRupiah($sisaBulan) : ($tungguBulan > 0 ? 'sedang dicek admin' : 'lunas') }}</small>
                </div>
            </div>
        @endforeach
    </div>
</details>
@endif

{{-- Kartu ringkasan dashboard admin; $ringkasan dari App\Services\DashboardAnalitik::data()['ringkasan'] --}}
@forelse ($ringkasan as $k)
    @php
        $nilai = $k['nilai'] === null ? '–' : match ($k['format']) {
            'rupiah' => formatRupiah($k['nilai']),
            'jam' => number_format((float) $k['nilai'], 1, ',', '.') . ' jam',
            'persen' => $k['nilai'] . '%',
            default => number_format((float) $k['nilai'], 0, ',', '.'),
        };
        $naik = $k['persen'] !== null && $k['persen'] > 0;
        $turun = $k['persen'] !== null && $k['persen'] < 0;
        $baik = $k['turun_baik'] ? $turun : $naik;
        $buruk = $k['turun_baik'] ? $naik : $turun;
        $tag = $k['tautan'] ? 'a' : 'div';
    @endphp
    <div class="col-6 col-md-4 col-xxl-2" data-kartu-dash="{{ $k['kode'] }}">
        <{{ $tag }} @if ($k['tautan']) href="{{ $k['tautan'] }}" @endif class="card h-100 dash-kartu text-body">
            <div class="card-body p-3">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="avatar avatar-sm flex-shrink-0">
                        <span class="avatar-initial rounded bg-label-{{ $k['warna'] }}"><i class="bx {{ $k['ikon'] }}"></i></span>
                    </span>
                    <span class="small text-muted lh-sm">{{ $k['label'] }}</span>
                </div>
                <div class="dash-nilai text-truncate" title="{{ $nilai }}">{{ $nilai }}</div>
                <small class="d-block mt-1">
                    @if ($k['persen'] !== null)
                        <span class="fw-semibold {{ $baik ? 'text-success' : ($buruk ? 'text-danger' : 'text-muted') }}">
                            <i class="bx {{ $naik ? 'bx-up-arrow-alt' : ($turun ? 'bx-down-arrow-alt' : 'bx-minus') }}"></i>{{ number_format(abs($k['persen']), 1, ',', '.') }}%
                        </span>
                        <span class="text-muted">vs periode lalu</span>
                    @else
                        <span class="text-muted">{{ $k['catatan'] ?? '' }}</span>
                    @endif
                </small>
            </div>
        </{{ $tag }}>
    </div>
@empty
    <div class="col-12"><div class="alert alert-secondary alert-tetap mb-0">Tidak ada ringkasan untuk role ini.</div></div>
@endforelse

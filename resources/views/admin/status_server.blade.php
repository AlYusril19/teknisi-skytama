@extends('layouts.app_sneat_admin')

@section('content')
{{-- Status Server: hasil App\Services\KondisiServer (hanya membaca, tidak mengubah server) --}}
@php
    $gaya = [
        'masalah' => ['danger', 'bx-error-circle', 'Perlu diperbaiki'],
        'peringatan' => ['warning', 'bx-error', 'Disarankan'],
        'ok' => ['success', 'bx-check-circle', 'Normal'],
        'info' => ['info', 'bx-info-circle', 'Info'],
    ];
@endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2" data-status-server>
    <div>
        <h4 class="fw-bold mb-1">Status Server</h4>
        <p class="text-muted mb-0">Apa yang kurang di server agar web berjalan normal. Diperiksa {{ now()->translatedFormat('d M Y H:i') }}.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if ($panduan)
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalPanduanServer"><i class="bx bx-book-open me-1"></i> Panduan server</button>
        @endif
        <a href="{{ route('status-server.index', ['segarkan' => 1]) }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-refresh me-1"></i> Periksa ulang</a>
    </div>
</div>

<div class="row g-3 mb-4">
    @foreach (['masalah', 'peringatan', 'ok', 'info'] as $s)
        <div class="col-6 col-md-3">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $gaya[$s][0] }}"><i class="bx {{ $gaya[$s][1] }}"></i></span></span>
                    <div>
                        <div class="h4 mb-0" data-jumlah="{{ $s }}">{{ $jumlah[$s] ?? 0 }}</div>
                        <small class="text-muted">{{ $gaya[$s][2] }}</small>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

@if (($jumlah['masalah'] ?? 0) === 0 && ($jumlah['peringatan'] ?? 0) === 0)
    <div class="alert alert-success"><i class="bx bx-check-circle me-1"></i> Semua kebutuhan web terpenuhi.</div>
@endif

@foreach ($hasil as $judul => $baris)
    <div class="card mb-4">
        <h5 class="card-header">{{ $judul }}</h5>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr><th style="width: 22%">Pemeriksaan</th><th style="width: 12%">Status</th><th style="width: 28%">Kondisi</th><th>Saran</th></tr>
                </thead>
                <tbody>
                    @foreach ($baris as $b)
                        @php [$warna, $ikon, $label] = $gaya[$b['status']] ?? $gaya['info']; @endphp
                        <tr data-cek="{{ $b['status'] }}">
                            <td class="fw-medium">{{ $b['nama'] }}</td>
                            <td><span class="badge bg-label-{{ $warna }}"><i class="bx {{ $ikon }} me-1"></i>{{ $label }}</span></td>
                            <td class="small" style="word-break: break-word">{{ $b['nilai'] }}</td>
                            <td class="small" style="word-break: break-word">
                                @if ($b['saran'])
                                    {!! preg_replace('/`([^`]+)`/', '<code>$1</code>', e($b['saran'])) !!}
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endforeach

{{-- Arahan scheduler hanya muncul selama scheduler belum berjalan normal; panduan lengkap ada di popup Panduan server --}}
@unless ($scheduler[0])
    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4" id="panduan-cron" data-panduan-cron>
        <div><strong><i class="bx bx-time-five me-1"></i> Scheduler belum berjalan</strong> ({{ $scheduler[1] }}).
            Pasang cron <code>schedule:run</code> tiap menit di server, cukup sekali.</div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('status-server.skrip-cron') }}" class="btn btn-sm btn-warning"><i class="bx bx-download me-1"></i> Unduh pasang-scheduler.sh</a>
            @if ($panduan)
                <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#modalPanduanServer" data-tab="scheduler">Cara pasang</button>
            @endif
        </div>
    </div>
@endunless

@includeWhen($panduan, 'admin.partials.panduan-server', [
    'schedulerJalan' => $scheduler[0],
    'schedulerKet' => $scheduler[1],
    'urlSkrip' => route('status-server.skrip-cron'),
])
@endsection

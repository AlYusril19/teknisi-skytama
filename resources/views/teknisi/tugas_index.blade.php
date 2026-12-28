@extends('layouts.app_sneat')

@section('content')
@php
    $kartu = function ($w, $tombol = null) {
        return view('teknisi.partials.kartu_tugas', ['w' => $w, 'tombol' => $tombol])->render();
    };
@endphp

<div class="d-flex justify-content-between align-items-center gap-2 mb-3">
    <h4 class="fw-bold mb-0">Tugas</h4>
    @if (\App\Services\PengajuanWo::aktif())
        <a href="{{ route('tugas.ajukan') }}" class="btn btn-primary"><i class="bx bx-plus me-1"></i> Ajukan WO</a>
    @endif
</div>

@php $urgen = $tersedia->where('urgen', true)->merge($lain->where('urgen', true)); @endphp
@if ($urgen->isNotEmpty())
    <div class="alert alert-danger">
        🚨 <strong>{{ $urgen->count() }} gangguan massal urgen</strong>: {{ $urgen->map(fn ($w) => $w->sasaran())->implode('; ') }}. Ambil atau gabung untuk membantu.
    </div>
@endif
<p class="small text-muted">Urutan: urgen → gangguan massal → diutamakan → prioritas → yang masuk lebih dulu.</p>

<h6 class="text-muted">Tersedia untuk diambil <span class="badge bg-danger">{{ $tersedia->count() }}</span></h6>
@forelse ($tersedia as $w)
    {!! $kartu($w, 'ambil') !!}
@empty
    <div class="card mb-3"><div class="card-body text-center text-muted py-4">Tidak ada pekerjaan yang menunggu diambil.</div></div>
@endforelse

<h6 class="text-muted mt-4">Tugas saya <span class="badge bg-primary">{{ $saya->count() }}</span></h6>
@forelse ($saya as $w)
    {!! $kartu($w) !!}
@empty
    <div class="card mb-3"><div class="card-body text-center text-muted py-4">Belum ada tugas yang Anda ambil.</div></div>
@endforelse

@if ($lain->isNotEmpty())
    <h6 class="text-muted mt-4">Sedang dikerjakan teknisi lain <span class="small fw-normal">(bisa ikut membantu)</span></h6>
    @foreach ($lain as $w)
        @php $bantu = ($butuhBantuan ?? collect())->get($w->id); @endphp
        @if ($bantu)
            <div class="alert alert-danger small py-2 mb-1"><i class="bx bx-error-alt"></i> <strong>{{ $bantu->user_nama }} butuh bantuan</strong> ({{ $bantu->created_at?->format('H:i') }}): {{ \Illuminate\Support\Str::limit(strtok((string) $bantu->catatan, "\n"), 120) }}</div>
        @endif
        <div class="position-relative">
            {!! $kartu($w, 'gabung') !!}
        </div>
        <div class="small text-muted mt-n2 mb-3 ms-1">Tim: {{ $w->penugasan->map(fn ($t) => $nama[$t->user_id] ?? '#' . $t->user_id)->implode(', ') }}</div>
    @endforeach
@endif

@if ($selesai->isNotEmpty())
    <h6 class="text-muted mt-4">Selesai / dibatalkan (20 terakhir)</h6>
    <div class="card">
        <ul class="list-group list-group-flush">
            @foreach ($selesai as $w)
                <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                    <a href="{{ route('tugas.show', $w->id) }}">{{ $w->nomor }} · {{ $w->sasaran() }}</a>
                    <span>
                        @if ($w->status === 'selesai' && ! $w->laporan_kerja_id)
                            <span class="badge bg-label-warning">laporan belum dibuat</span>
                        @endif
                        {!! \App\Services\PengajuanWo::lencana($w) ?: $w->badgeStatus() !!}
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
@endif
@endsection

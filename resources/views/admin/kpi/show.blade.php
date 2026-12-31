@extends('layouts.app_sneat_admin')

@section('content')
@php $p = $kp->pengaturan ?? []; $rp = $rp ?? 'kpi'; $magang = $magang ?? false; @endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">{{ $magang ? 'KPI Magang' : 'KPI' }} {{ $kp->label() }} {!! $kp->badgeStatus() !!}</h4>
        <p class="text-muted mb-0">
            Dihitung {{ $kp->dihitung_at?->format('d-m-Y H:i') ?? '-' }}@unless ($magang) · Rp {{ number_format($kp->rupiah_per_poin, 0, ',', '.') }} per poin @else · nilai saja (tanpa insentif) @endunless
            @if ($kp->terkunci()) · dikunci {{ $kp->dikunci_at?->format('d-m-Y H:i') }} @endif
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route($rp . '.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i> Kembali</a>
        @unless ($magang)<a href="{{ route('rekap-tim', ['bulan' => $kp->periode]) }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-printer me-1"></i> Rekap / PDF</a>@endunless
        @unless ($kp->terkunci())
            <form method="POST" action="{{ route($rp . '.hitung') }}">
                @csrf <input type="hidden" name="periode" value="{{ $kp->periode }}">
                <button class="btn btn-outline-primary btn-sm"><i class="bx bx-refresh me-1"></i> Hitung ulang</button>
            </form>
            <form method="POST" action="{{ route($rp . '.kunci', $kp->id) }}" onsubmit="return confirm('Kunci KPI {{ $kp->label() }}? Nilai & insentif menjadi final dan tidak bisa dihitung ulang.')">
                @csrf
                <button class="btn btn-success btn-sm"><i class="bx bx-lock-alt me-1"></i> {{ $magang ? 'Kunci nilai' : 'Kunci untuk gaji' }}</button>
            </form>
        @endunless
    </div>
</div>

@if (! $kp->terkunci() && ($ajuanMenunggu ?? 0) > 0)
    <div class="alert alert-danger small">
        <strong>{{ $ajuanMenunggu }} WO ajuan teknisi di periode ini belum disetujui</strong>, jadi belum dihitung. Setujui atau tolak dulu, hitung ulang, baru kunci: yang disetujui setelah dikunci tidak ikut terhitung.
        @if (punyaIzin('work_order'))<a href="{{ route('work-order.index', ['status' => 'ajuan']) }}">Lihat WO ajuan</a>@endif
    </div>
@endif
@unless ($kp->terkunci())
    <div class="alert alert-warning small">
        Draf: teknisi sudah bisa melihat rincian nilainya di menu <strong>KPI Saya</strong>. Diskusikan koreksi bila perlu, lalu kunci.
        @unless ($magang)Saat dikunci, insentif memakai rupiah per poin skema masing-masing saat itu.@endunless
    </div>
@endunless

@php
    $komp = \App\Services\Kpi\SkemaKpi::KOMPONEN;
    // satu tabel per skema; kolom = tanggung jawab skema tersebut (dari rincian saat dihitung)
    $kolom = $kp->nilai->groupBy(fn ($n) => $n->kpi_skema_id ?: $n->kelompok)->map(function ($daftar) use ($komp) {
        $r = $daftar->first(fn ($n) => ! empty($n->rincian['skema']))?->rincian ?? [];
        $kode = collect($daftar)->flatMap(fn ($n) => array_keys($n->rincian['komponen'] ?? []))->unique()->values();

        return [
            'judul' => $r['skema']['nama'] ?? ucfirst($daftar->first()->kelompok),
            'komp' => $kode->mapWithKeys(fn ($x) => [$x => $komp[$x]['label'] ?? $x])->all(),
            'daftar' => $daftar->values(),
        ];
    });
@endphp
@if ($kolom->isEmpty())
    <div class="card"><div class="card-body text-muted">Tidak ada pengguna yang dinilai di periode ini. @if ($magang)Anggota magang dinilai bila punya pekerjaan di periode ini dan skema KPI perusahaan berlaku untuk role-nya.@else Periksa <a href="{{ route('kpi-skema.index') }}">Skema KPI</a>: siapa saja yang dibebani KPI.@endif</div></div>
@endif
@foreach ($kolom as $c)
@php $daftar = $c['daftar']; $span = count($c['komp']) + ($magang ? 6 : 7); @endphp
<div class="card mb-4">
    <h5 class="card-header">{{ $c['judul'] }} <span class="badge bg-label-secondary">{{ $daftar->count() }}</span></h5>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr><th>#</th><th>Nama</th>
                    @foreach ($c['komp'] as $label)<th class="text-end">{{ $label }}</th>@endforeach
                    <th class="text-end">Bonus</th><th class="text-end">Kurang</th><th class="text-end">Nilai</th>@unless ($magang)<th class="text-end">Insentif</th>@endunless<th></th></tr>
            </thead>
            <tbody>
                @forelse ($daftar as $i => $n)
                    @php $r = $n->rincian ?? []; $k = $r['komponen'] ?? []; @endphp
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $n->nama }} <span class="badge bg-label-secondary">{{ $n->peran }}</span></td>
                        @foreach (array_keys($c['komp']) as $kk)<td class="text-end">{{ $k[$kk] ?? '-' }}</td>@endforeach
                        <td class="text-end text-success">+{{ $r['bonus'] ?? 0 }}</td>
                        <td class="text-end text-danger">−{{ array_sum($r['pengurangan'] ?? []) }}</td>
                        <td class="text-end fw-semibold">
                            {{ $n->nilai_akhir }}
                            @if ($n->koreksi !== null)<div class="small text-warning" title="{{ $n->koreksi_alasan }}">dikoreksi (sistem {{ $n->nilai_sistem }})</div>@endif
                        </td>
                        @unless ($magang)<td class="text-end">Rp {{ number_format($n->insentif, 0, ',', '.') }}</td>@endunless
                        <td><button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#rinci{{ $n->id }}">Rincian</button></td>
                    </tr>
                    <tr class="collapse" id="rinci{{ $n->id }}">
                        <td colspan="{{ $span }}" class="bg-lighter">
                            <div class="row g-3">
                                <div class="col-lg-8">@include('admin.kpi.partials.rincian', ['n' => $n, 'p' => $p])</div>
                                <div class="col-lg-4">
                                    @unless ($kp->terkunci())
                                        <form method="POST" action="{{ route($rp . '.koreksi', $n->id) }}" class="border rounded p-2">
                                            @csrf
                                            <div class="small fw-semibold mb-1">Koreksi nilai</div>
                                            <input type="number" step="0.01" min="0" max="{{ \App\Services\Kpi\HitungKpi::maks($n) }}" class="form-control form-control-sm mb-2" name="koreksi" value="{{ $n->koreksi }}" placeholder="kosongkan = nilai sistem">
                                            <textarea class="form-control form-control-sm mb-2" name="koreksi_alasan" rows="2" maxlength="500" placeholder="alasan (wajib bila mengoreksi, dikirim ke yang bersangkutan)">{{ $n->koreksi_alasan }}</textarea>
                                            <button class="btn btn-sm btn-warning w-100">Simpan koreksi</button>
                                        </form>
                                    @endunless
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $span }}" class="text-center text-muted">Tidak ada yang dinilai.</td></tr>
                @endforelse
            </tbody>
            @if ($daftar->isNotEmpty() && ! $magang)
                <tfoot><tr><th colspan="{{ $span - 2 }}" class="text-end">Total insentif</th><th class="text-end">Rp {{ number_format($daftar->sum('insentif'), 0, ',', '.') }}</th><th></th></tr></tfoot>
            @endif
        </table>
    </div>
</div>
@endforeach
@endsection

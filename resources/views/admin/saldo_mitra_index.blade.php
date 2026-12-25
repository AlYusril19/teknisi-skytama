@extends('layouts.app_sneat_admin')

@section('content')
<div class="mb-4">
    <h4 class="fw-bold mb-1">Saldo Mitra</h4>
    <p class="text-muted mb-0">Kelebihan pembayaran mitra. Bisa dipakai membayar tagihan, dicairkan tanggal {{ \App\Services\SaldoMitraLayanan::TANGGAL_AWAL }}–{{ \App\Services\SaldoMitraLayanan::TANGGAL_AKHIR }}, atau ditransfer kembali.</p>
</div>

@if ($proses->isNotEmpty())
<div class="card mb-4">
    <h5 class="card-header">Pencairan yang belum selesai</h5>
    <div class="list-group list-group-flush">
        @foreach ($proses as $c)
            @php [$label, $warna] = $c->statusTampil(); @endphp
            <a href="{{ \App\Services\SaldoMitraLayanan::tautan($c) }}" class="list-group-item list-group-item-action d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <span><span class="fw-semibold d-block">{{ $c->saldoMitra->label() }}</span>
                    <small class="text-muted">{{ \App\Models\PencairanSaldo::JENIS[$c->jenis] }} · diajukan {{ $c->diajukan_nama }} {{ $c->created_at->translatedFormat('d M Y') }}</small></span>
                <span class="text-end"><span class="fw-bold d-block">{{ formatRupiah($c->total) }}</span><span class="badge bg-label-{{ $warna }}">{{ $label }}</span></span>
            </a>
        @endforeach
    </div>
</div>
@endif

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
        <h5 class="mb-0">Saldo per mitra</h5><span class="text-muted">Total {{ formatRupiah($daftar->sum('saldo')) }}</span>
    </div>
    @if ($daftar->isEmpty())
        <div class="card-body text-muted">Belum ada mitra yang punya saldo. Saldo terisi saat mencatat pembayaran yang melebihi sisa tagihan.</div>
    @else
        <div class="list-group list-group-flush">
            @foreach ($daftar as $s)
                <a href="{{ route('saldo-mitra.show', $s->id) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 py-3">
                    <span>{{ $s->label() }} @unless ($s->customer_id)<span class="badge bg-label-warning">tidak terdaftar</span>@endunless</span>
                    <span class="fw-bold text-nowrap {{ $s->saldo ? '' : 'text-muted' }}">{{ formatRupiah($s->saldo) }}</span>
                </a>
            @endforeach
        </div>
    @endif
</div>
@endsection

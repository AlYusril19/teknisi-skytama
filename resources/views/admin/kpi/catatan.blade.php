@extends('layouts.app_sneat_admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        @php $magang = $magang ?? false; $rpc = $rpc ?? 'kpi.catatan'; @endphp
        <h4 class="fw-bold mb-1">Catatan disiplin & garansi{{ $magang ? ' · Divisi Magang' : '' }}</h4>
        <p class="text-muted mb-0">Catatan yang mengurangi KPI teknisi: keluhan berulang dalam masa garansi, terlambat mulai, status tidak diperbarui, status dibuat sekaligus, di luar lokasi, laporan terlambat.
            Teknisi bisa mengajukan pengecualian (alasan + bukti); <strong>Kecualikan</strong> = tidak mengurangi KPI. @if ($magang)Batas & potongan mengikuti Pengaturan KPI perusahaan. Kasus garansi anak magang juga dikabarkan ke admin Skytama untuk evaluasi divisi.@else Atur batas & potongan di <a href="{{ route('kpi.pengaturan') }}">Pengaturan KPI</a>. Catatan anggota divisi magang diputus admin magang.@endif
            Setelah memutuskan, hitung ulang KPI periode draf.</p>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua ({{ $jumlah->sum() }})</option>
                    @foreach (\App\Models\WorkOrderCatatan::STATUS as $k => [$l])<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }} ({{ $jumlah[$k] ?? 0 }})</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small mb-1">Jenis</label>
                <select name="jenis" class="form-select form-select-sm">
                    <option value="">Semua jenis</option>
                    @foreach (\App\Models\WorkOrderCatatan::JENIS as $k => $l)<option value="{{ $k }}" @selected(request('jenis') === $k)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small mb-1">Teknisi</label>
                <select name="user_id" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    @foreach ($pengguna as $id => $n)<option value="{{ $id }}" @selected((int) request('user_id') === $id)>{{ $n }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1">Bulan</label><input type="month" name="bulan" class="form-control form-control-sm" value="{{ request('bulan') }}"></div>
            <div class="col-12 col-md-2"><button class="btn btn-sm btn-primary w-100">Saring</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Tanggal</th><th>Teknisi</th><th>Jenis</th><th>WO</th><th style="min-width: 260px">Keterangan</th><th>Status</th><th style="min-width: 320px">Pengecualian / keputusan</th></tr></thead>
            <tbody>
            @forelse ($daftar as $c)
                <tr>
                    <td class="small text-nowrap">{{ $c->created_at->format('d-m-Y H:i') }}</td>
                    <td class="small">{{ $c->user->name ?? '#' . $c->user_id }}@if ($c->bobot != 1)<div class="text-muted">porsi {{ rtrim(rtrim(number_format($c->bobot * 100, 1, ',', ''), '0'), ',') }}%</div>@endif</td>
                    <td class="small">{{ $c->label() }}</td>
                    <td class="small text-nowrap">
                        @if ($magang)
                            {{ $c->workOrder->nomor ?? '' }}
                            @if ($c->referensi)<div>→ {{ $c->referensi->nomor }}</div>@endif
                        @else
                        @if ($c->workOrder)<a href="{{ route('work-order.show', $c->work_order_id) }}">{{ $c->workOrder->nomor }}</a>@endif
                        @if ($c->referensi)<div>→ <a href="{{ route('work-order.show', $c->referensi_wo_id) }}">{{ $c->referensi->nomor }}</a></div>@endif
                        @endif
                    </td>
                    <td class="small">{{ $c->keterangan }}
                        @if ($c->diajukan_at)<div class="text-muted">Diajukan {{ $nama[$c->diajukan_oleh] ?? '' }} {{ $c->diajukan_at->format('d-m H:i') }}</div>@endif
                        @if ($c->diputus_at)<div class="text-muted">Diputus {{ $nama[$c->diputus_oleh] ?? '' }} {{ $c->diputus_at->format('d-m H:i') }}</div>@endif
                    </td>
                    <td>{!! $c->badge() !!}</td>
                    <td>@include('admin.kpi.partials.catatan_putus', ['c' => $c, 'rpc' => $rpc])</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada catatan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($daftar->hasPages())<div class="card-body py-2">{{ $daftar->links() }}</div>@endif
</div>
@endsection

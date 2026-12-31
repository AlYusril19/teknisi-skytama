@extends('layouts.app_sneat_admin')

@section('content')
@php $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.'); @endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Reimburse Teknisi</h4>
        <p class="text-muted mb-0">Struk BBM yang dibayar teknisi dengan uang sendiri: dari laporan kerja (kendaraan mandiri) atau diajukan sendiri lewat menu Reimburse BBM (kendaraan kantor / mandiri). Dibayar kantor ke teknisi, tidak masuk tagihan mitra.</p>
    </div>
    <form method="GET" class="d-flex gap-2 align-items-center">
        <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
            @foreach (\App\Models\Reimburse::STATUS + ['semua' => 'Semua'] as $k => $v)
                <option value="{{ $k }}" {{ $status === $k ? 'selected' : '' }}>{{ $v }}</option>
            @endforeach
        </select>
        <input type="month" name="bulan" class="form-control form-control-sm" value="{{ request('bulan') }}" onchange="this.form.submit()">
    </form>
</div>

@include('admin.partials.tab_reimburse')

@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<div class="row g-3 mb-4">
    @foreach (\App\Models\Reimburse::STATUS as $k => $v)
        <div class="col-md-4">
            <div class="card"><div class="card-body py-3">
                <div class="text-muted small">{{ $v }}</div>
                <div class="fw-semibold">{{ $rekap[$k]->jumlah ?? 0 }} nota · {{ $rp($rekap[$k]->total ?? 0) }}</div>
            </div></div>
        </div>
    @endforeach
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-stack align-middle mb-0">
            <thead>
                <tr>
                    <th>Teknisi</th>
                    <th>Asal</th>
                    <th>Kendaraan</th>
                    <th class="text-end">Nominal</th>
                    <th>Nota</th>
                    <th>Status</th>
                    <th style="min-width: 260px">Proses</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($reimburse as $r)
                    <tr>
                        <td data-label="Teknisi" class="fw-semibold"><a href="{{ route('reimburse-admin.teknisi.show', (int) $r->user_id) }}" title="Semua klaim teknisi ini">{{ $nama[$r->user_id] ?? ('User #' . $r->user_id) }}</a></td>
                        <td class="small" data-label="Asal"><div>
                            @if ($r->laporan)
                                Laporan #{{ $r->laporan_id }} · {{ \Carbon\Carbon::parse($r->laporan->tanggal_kegiatan)->format('d-m-Y') }}
                                <div class="text-muted">{{ \Illuminate\Support\Str::limit($r->laporan->keterangan_kegiatan, 40) }} ({{ $r->laporan->status }})</div>
                            @elseif ($r->mandiri())
                                <span class="badge bg-label-info">Pengajuan sendiri</span>
                                <div class="text-muted">beli {{ ($r->tanggal_beli ?? $r->created_at)->format('d-m-Y') }}</div>
                            @endif
                            @if ($r->keterangan)
                                <div>{{ \Illuminate\Support\Str::limit($r->keterangan, 80) }}</div>
                            @endif
                        </div></td>
                        <td class="small" data-label="Kendaraan"><div>
                            {{ $r->kendaraan->nama ?? '-' }}
                            @if ($r->kendaraan)
                                <div class="text-muted">{{ $r->kendaraan->kepemilikan === 'pribadi' ? 'Mandiri' : 'Kantor' }}</div>
                            @endif
                        </div></td>
                        <td class="text-end" data-label="Nominal">
                            {{ $rp($r->nominal) }}
                            @if ($r->nominal_disetujui !== null && (float) $r->nominal_disetujui !== (float) $r->nominal)
                                <div class="small text-success">disetujui {{ $rp($r->nominal_disetujui) }}</div>
                            @endif
                        </td>
                        <td data-label="Nota">
                            @if ($r->urlNota())
                                <a href="{{ $r->urlNota() }}" target="_blank" data-foto><img src="{{ $r->urlNota() }}" alt="nota" loading="lazy" style="width: 48px; height: 48px; object-fit: cover" class="rounded border"></a>
                            @endif
                        </td>
                        <td data-label="Status">
                            <div>
                            <span class="badge {{ $r->badge() }}">{{ \App\Models\Reimburse::STATUS[$r->status] ?? $r->status }}</span>
                            @if ($r->diproses_oleh)
                                <div class="small text-muted">{{ $r->diproses_oleh }}, {{ $r->diproses_pada?->format('d-m-Y H:i') }}</div>
                            @endif
                            @if ($r->catatan_admin)
                                <div class="small">{{ $r->catatan_admin }}</div>
                            @endif
                            <button type="button" class="btn btn-sm btn-outline-primary mt-1" data-chat-reimburse="{{ $r->id }}">
                                <i class="bx bx-comment-detail me-1"></i> Komentar
                                <span class="notif-chat badge rounded-pill bg-danger ms-1" style="{{ ($belumDibaca[$r->id] ?? 0) > 0 ? '' : 'display:none' }}">{{ $belumDibaca[$r->id] ?? '' }}</span>
                            </button>
                            </div>
                        </td>
                        <td class="ts-full">
                            <form method="POST" action="{{ route('reimburse-admin.update', $r->id) }}" class="d-flex flex-column gap-1">
                                @csrf
                                @method('PUT')
                                @if ($r->status === 'diajukan')
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">Rp</span>
                                        <input type="number" name="nominal_disetujui" class="form-control" min="0" step="1" value="{{ round($r->nominal) }}" title="Nominal yang disetujui">
                                    </div>
                                    <input type="text" name="catatan_admin" class="form-control form-control-sm" maxlength="255" placeholder="alasan / catatan (wajib jika tolak)">
                                    <div class="d-flex gap-1">
                                        <button name="aksi" value="setujui" class="btn btn-sm btn-success">Setujui</button>
                                        <button name="aksi" value="tolak" class="btn btn-sm btn-outline-danger" onclick="const c = this.form.catatan_admin; if (!c.value.trim()) { c.focus(); c.classList.add('is-invalid'); return false; }">Tolak</button>
                                    </div>
                                @elseif ($r->status === 'dicairkan')
                                    <small class="text-muted">Sudah dicairkan.
                                        @if (punyaIzin('reimburse'))<a href="{{ route('pencairan-reimburse.index', ['periode' => $r->pencairan?->periode]) }}">Lihat pencairan</a>@endif
                                    </small>
                                @else
                                    <button name="aksi" value="batal" class="btn btn-sm btn-outline-secondary" onclick="return confirm('{{ $r->klaim ? 'Batalkan klaim ini? Kendaraannya bisa diklaim lagi dari laporannya.' : 'Kembalikan ke status diajukan?' }}')">{{ $r->klaim ? 'Batalkan klaim' : 'Batalkan keputusan' }}</button>
                                @endif
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada reimburse.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body">{{ $reimburse->links('pagination::bootstrap-5') }}</div>
</div>
@endsection

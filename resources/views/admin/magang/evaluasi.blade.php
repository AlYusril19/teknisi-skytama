@extends('layouts.app_sneat_admin')

@section('content')
<div class="mb-4">
    <h4 class="fw-bold mb-1">Divisi Magang · Persetujuan & evaluasi</h4>
    <p class="text-muted mb-0">Jadwal, cuti, dan KPI anak magang dikelola sendiri oleh admin magang. Di sini admin Skytama hanya menyetujui siapa admin magangnya
        dan memantau kasus garansi (pelanggan mengeluh lagi dalam masa garansi) yang dikerjakan anak magang, untuk evaluasi divisi.
        @if (\App\Services\DivisiMagang::bolehKelola()) <a href="{{ route('divisi-magang.index') }}">Buka pengelolaan divisi magang</a>. @endif</p>
</div>

<div class="card mb-4">
    <h5 class="card-header">Admin magang</h5>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama</th><th>Status</th><th>Catatan pengajuan</th><th>Diputus</th><th style="min-width: 320px">Keputusan</th></tr></thead>
            <tbody>
            @forelse ($pengelola as $p)
                <tr>
                    <td>{{ $p->user->name ?? '#' . $p->user_id }}</td>
                    <td>{!! $p->badge() !!}</td>
                    <td class="small">{{ $p->catatan ?: '-' }}<div class="text-muted">{{ $p->created_at?->format('d-m-Y H:i') }}</div></td>
                    <td class="small">@if ($p->diputus_at){{ $nama[$p->diputus_oleh] ?? '' }} {{ $p->diputus_at->format('d-m-Y H:i') }}@if ($p->catatan_putus)<div class="text-muted">{{ $p->catatan_putus }}</div>@endif @else - @endif</td>
                    <td>
                        <form method="POST" action="{{ route('divisi-magang.putuskan', $p->id) }}" class="d-flex flex-wrap gap-1 align-items-center">
                            @csrf
                            <input type="text" name="catatan" class="form-control form-control-sm" style="max-width: 200px" maxlength="500" placeholder="{{ $p->status === 'disetujui' ? 'alasan dicabut' : 'catatan (wajib bila tolak)' }}">
                            @if (in_array($p->status, ['menunggu', 'ditolak', 'dicabut'], true))<button name="keputusan" value="setujui" class="btn btn-sm btn-outline-success">Setujui</button>@endif
                            @if ($p->status === 'menunggu')<button name="keputusan" value="tolak" class="btn btn-sm btn-outline-danger">Tolak</button>@endif
                            @if ($p->status === 'disetujui')<button name="keputusan" value="cabut" class="btn btn-sm btn-outline-danger">Cabut</button>@endif
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-3">Belum ada pengajuan admin magang.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @php $belum = $calon->reject(fn ($u) => $pengelola->contains('user_id', $u->id)); @endphp
    @if ($belum->isNotEmpty())
        <div class="card-body small text-muted border-top">Ber-role Admin magang tetapi belum mengajukan: {{ $belum->pluck('name')->implode(', ') }}. Mereka mengajukan dari menu Divisi Magang.</div>
    @endif
</div>

<div class="card mb-4">
    <h5 class="card-header">Kasus garansi divisi magang
        <small class="text-muted d-block fw-normal mt-1">Pelanggan yang mengeluh lagi dalam masa garansi setelah dikerjakan anak magang. Pengecualian diputus admin magang; daftar ini untuk evaluasi.</small></h5>
    @if ($ringkas->isNotEmpty())
        <div class="card-body py-2 border-bottom d-flex flex-wrap gap-3 small">
            @foreach ($ringkas as $r)<span><strong>{{ $r->bln }}</strong>: {{ $r->n }} catatan{{ $r->dikecualikan ? ' (' . $r->dikecualikan . ' dikecualikan)' : '' }}</span>@endforeach
        </div>
    @endif
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Tanggal</th><th>Anak magang</th><th>WO lama → keluhan</th><th>Keterangan</th><th>Penyebab / alasan</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($garansi ?? [] as $c)
                <tr>
                    <td class="small text-nowrap">{{ $c->created_at->format('d-m-Y') }}</td>
                    <td class="small">{{ $c->user->name ?? '#' . $c->user_id }}</td>
                    <td class="small text-nowrap">
                        @if ($c->workOrder)@if (punyaIzin('work_order'))<a href="{{ route('work-order.show', $c->work_order_id) }}">{{ $c->workOrder->nomor }}</a>@else{{ $c->workOrder->nomor }}@endif @endif
                        @if ($c->referensi) → @if (punyaIzin('work_order'))<a href="{{ route('work-order.show', $c->referensi_wo_id) }}">{{ $c->referensi->nomor }}</a>@else{{ $c->referensi->nomor }}@endif @endif
                    </td>
                    <td class="small">{{ $c->keterangan }}</td>
                    <td class="small">@if ($c->penyebab)<span class="badge bg-label-info">{{ \App\Models\WorkOrderCatatan::PENYEBAB[$c->penyebab] ?? $c->penyebab }}</span>@endif {{ $c->alasan }}
                        @if ($c->bukti)<a href="{{ asset('storage/' . $c->bukti) }}" target="_blank" data-foto><i class="bx bx-image"></i> bukti</a>@endif
                        @if ($c->catatan_admin)<div class="text-muted">Admin magang: {{ $c->catatan_admin }}</div>@endif</td>
                    <td>{!! $c->badge() !!}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-3">Belum ada kasus garansi pada pekerjaan anak magang.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($garansi && $garansi->hasPages())<div class="card-body py-2">{{ $garansi->links() }}</div>@endif
</div>

<div class="card">
    <h5 class="card-header">Anggota <span class="badge bg-label-secondary">{{ $anggota->count() }}</span>
        <small class="text-muted d-block fw-normal mt-1">Role Magang (teknisi) atau Admin magang. Ubah role di Peran & Izin (superadmin).</small></h5>
    <div class="card-body small">{{ $anggota->map(fn ($u) => $u->name . ($u->isAktif() ? '' : ' (nonaktif)'))->implode(', ') ?: 'Belum ada.' }}</div>
</div>
@endsection

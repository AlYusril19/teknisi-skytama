@extends('layouts.app_sneat_admin')

@section('content')
<h4 class="fw-bold mb-1">Aduan Mitra</h4>
<p class="text-muted mb-4">Kejanggalan hitungan tagihan / pekerjaan teknisi yang diajukan mitra. Aduan yang diterima masuk pengurangan KPI petugas yang dinyatakan salah.</p>

<ul class="nav nav-pills mb-3">
    @foreach (['terbuka' => 'Perlu diperiksa (' . $jumlahTerbuka . ')', 'diterima' => 'Diterima', 'ditolak' => 'Ditolak', 'semua' => 'Semua'] as $k => $v)
        <li class="nav-item"><a class="nav-link {{ $tab === $k ? 'active' : '' }}" href="{{ route('aduan.index', ['tab' => $k]) }}">{{ $v }}</a></li>
    @endforeach
</ul>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Nomor</th><th>Mitra</th><th>Kejanggalan</th><th>Dugaan mitra</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($aduan as $a)
                    <tr>
                        <td class="small">{{ $a->nomor }}<div class="text-muted">{{ $a->created_at->format('d-m-Y H:i') }}</div></td>
                        <td>{{ $a->mitra_nama }}</td>
                        <td class="small"><strong>{{ \App\Models\AduanMitra::KATEGORI[$a->kategori] ?? $a->kategori }}</strong><div class="text-muted">{{ \Illuminate\Support\Str::limit($a->isi, 90) }}</div></td>
                        <td class="small">{{ \App\Models\AduanMitra::DUGAAN[$a->dugaan] ?? $a->dugaan }}</td>
                        <td>{!! $a->badgeStatus() !!} @if ($a->pelanggar_nama)<div class="small text-muted">{{ $a->pelanggar_nama }}</div>@endif</td>
                        <td><a href="{{ route('aduan.show', $a->id) }}" class="btn btn-sm btn-outline-primary">Periksa</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted">Tidak ada aduan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body py-2">{{ $aduan->links('pagination::bootstrap-5') }}</div>
</div>
@endsection

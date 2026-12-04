@extends('layouts.app_sneat_admin')

@section('content')
@php $komp = \App\Services\Kpi\SkemaKpi::KOMPONEN; @endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Skema KPI</h4>
        <p class="text-muted mb-0">Siapa dibebani tanggung jawab apa: tiap skema berisi tanggung jawab yang dinilai (bobot), aturan nilai, dan role yang dibebani.
            Orang tertentu bisa dikecualikan ke skema lain atau tidak dinilai (wajib alasan).</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('kpi.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i> KPI</a>
        <a href="{{ route('kpi.pengaturan') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-cog me-1"></i> Nilai bawaan</a>
        <a href="{{ route('kpi-skema.create') }}" class="btn btn-primary btn-sm"><i class="bx bx-plus me-1"></i> Skema baru</a>
    </div>
</div>

<div class="row g-4 mb-4">
    @forelse ($skema as $s)
        <div class="col-md-6 col-xl-4">
            <div class="card h-100 {{ $s->aktif ? '' : 'opacity-75' }}">
                <div class="card-header d-flex justify-content-between align-items-start">
                    <div>
                        <h5 class="mb-0">{{ $s->nama }}</h5>
                        <small class="text-muted">{{ $s->kode }}</small>
                    </div>
                    <span class="badge {{ $s->aktif ? 'bg-label-success' : 'bg-label-secondary' }}">{{ $s->aktif ? 'aktif' : 'nonaktif' }}</span>
                </div>
                <div class="card-body">
                    @if ($s->keterangan)<p class="small">{{ $s->keterangan }}</p>@endif
                    <div class="small fw-semibold mb-1">Tanggung jawab</div>
                    <ul class="small ps-3 mb-2">
                        @foreach ((array) $s->komponen as $k => $b)
                            <li>{{ $komp[$k]['label'] ?? $k }} <strong>{{ $b + 0 }}</strong></li>
                        @endforeach
                    </ul>
                    <div class="small mb-1"><span class="fw-semibold">Role:</span>
                        @forelse ((array) $s->peran as $r)<span class="badge bg-label-primary me-1">{{ $peran[$r] ?? $r }}</span>@empty<span class="text-muted">— (hanya lewat pengecualian)</span>@endforelse
                    </div>
                    <div class="small mb-1"><span class="fw-semibold">Aturan khusus:</span>
                        {{ count((array) $s->nilai) ? count((array) $s->nilai) . ' nilai menimpa bawaan' : 'ikut nilai bawaan' }}</div>
                    <div class="small"><span class="fw-semibold">Dinilai:</span> {{ $pakai[$s->id] ?? 0 }} pengguna</div>
                </div>
                <div class="card-footer d-flex gap-2">
                    <a href="{{ route('kpi-skema.edit', $s->id) }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-edit me-1"></i> Ubah</a>
                    <form method="POST" action="{{ route('kpi-skema.destroy', $s->id) }}" onsubmit="return confirm('Hapus skema {{ $s->nama }}?')">
                        @csrf @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger">Hapus</button>
                    </form>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12"><div class="alert alert-warning">Belum ada skema: tidak ada pengguna yang dinilai KPI.</div></div>
    @endforelse
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-start flex-wrap gap-2">
        <h5 class="mb-0">Beban KPI per pengguna
            <small class="text-muted d-block fw-normal mt-1">Tanpa pengecualian, pengguna mengikuti skema aktif yang memuat role-nya. Tidak dinilai: {{ $pakai[0] ?? 0 }} pengguna.
                @if (! $semua && $tersembunyi->isNotEmpty())
                    {{ $tersembunyi->count() }} pengguna dari role yang tidak dibebani KPI disembunyikan.
                @endif
            </small>
        </h5>
        @if ($semua)
            <a href="{{ route('kpi-skema.index') }}" class="btn btn-sm btn-outline-secondary">Sembunyikan yang tidak dinilai</a>
        @elseif ($tersembunyi->isNotEmpty())
            <a href="{{ route('kpi-skema.index', ['semua' => 1]) }}" class="btn btn-sm btn-outline-secondary">Tampilkan semua ({{ $tersembunyi->count() }} lagi)</a>
        @endif
    </div>
    @if (! $semua && $tersembunyi->isNotEmpty())
        <div class="card-body border-bottom pb-3">
            <div class="small fw-semibold mb-2">Nilai orang di luar daftar (role-nya tidak dibebani KPI)</div>
            <form method="POST" id="form-kecuali-lain" class="d-flex gap-2 flex-wrap"
                  onsubmit="var u=this.querySelector('[name=_user]').value; if(!u){alert('Pilih pengguna.');return false;} this.action='{{ url('kpi-skema-pengguna') }}/'+u;">
                @csrf
                <select name="_user" class="form-select form-select-sm" style="max-width: 220px">
                    <option value="">— pilih pengguna —</option>
                    @foreach ($tersembunyi as $u)
                        <option value="{{ $u->id }}">{{ $u->name }} ({{ $peran[$u->role] ?? $u->role }})</option>
                    @endforeach
                </select>
                <select name="skema" class="form-select form-select-sm" style="max-width: 170px">
                    @foreach ($skema->where('aktif', true) as $s)
                        <option value="{{ $s->id }}">{{ $s->nama }}</option>
                    @endforeach
                </select>
                <input type="text" name="alasan" class="form-control form-control-sm flex-grow-1" style="min-width: 160px" maxlength="500" required placeholder="alasan (wajib)">
                <button class="btn btn-sm btn-outline-primary">Bebankan KPI</button>
            </form>
        </div>
    @endif
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Nama</th><th>Role</th><th>Skema berlaku</th><th style="min-width: 420px">Atur pengecualian</th></tr></thead>
            <tbody>
                @if ($pengguna->isEmpty())
                    <tr><td colspan="4" class="text-center text-muted">Belum ada pengguna yang dibebani KPI.</td></tr>
                @endif
                @foreach ($pengguna as $u)
                    @php $e = $peta[$u->id] ?? ['skema' => null, 'sumber' => '-', 'alasan' => null]; $kc = $kecuali[$u->id] ?? null; @endphp
                    <tr>
                        <td>{{ $u->name }}</td>
                        <td><span class="badge bg-label-secondary">{{ $peran[$u->role] ?? $u->role }}</span></td>
                        <td>
                            @if ($e['skema'])
                                <strong>{{ $e['skema']->nama }}</strong>
                            @else
                                <span class="text-muted">tidak dinilai</span>
                            @endif
                            <div class="small text-muted">
                                @if ($e['sumber'] === 'pengguna')
                                    pengecualian: {{ $e['alasan'] }}
                                    @if ($kc && $kc->kpi_skema_id && ! $e['skema'])<span class="text-danger">(skema pengecualian nonaktif)</span>@endif
                                @elseif ($e['sumber'] === 'role') dari role
                                @else role belum dibebani skema @endif
                            </div>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('kpi-skema.pengguna', $u->id) }}" class="d-flex gap-2 flex-wrap">
                                @csrf
                                <select name="skema" class="form-select form-select-sm" style="max-width: 170px">
                                    <option value="role" @selected(! $kc)>Ikut role</option>
                                    @foreach ($skema->where('aktif', true) as $s)
                                        <option value="{{ $s->id }}" @selected($kc && (int) $kc->kpi_skema_id === $s->id)>{{ $s->nama }}</option>
                                    @endforeach
                                    <option value="tidak" @selected($kc && ! $kc->kpi_skema_id)>Tidak dinilai</option>
                                </select>
                                <input type="text" name="alasan" class="form-control form-control-sm flex-grow-1" style="min-width: 160px" maxlength="500" value="{{ $kc->alasan ?? '' }}" placeholder="alasan (wajib bila dikecualikan)">
                                <button class="btn btn-sm btn-outline-primary">Simpan</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

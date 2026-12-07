@extends('layouts.app_sneat_admin')

@section('content')
@php $kesulitan = \App\Models\JenisPekerjaan::KESULITAN; @endphp
<div class="mb-4">
    <h4 class="fw-bold mb-1">Jenis Pekerjaan</h4>
    <p class="text-muted mb-0">Dipakai saat membuat work order. Tingkat kesulitan, durasi standar, dan bobot dipakai agar penilaian KPI adil antar jenis pekerjaan. Jenis yang tidak dipakai cukup dinonaktifkan (tidak dihapus agar riwayat tetap utuh).</p>
</div>

@php
    $form = function ($j = null) use ($kesulitan) {
        return view('admin.fsm.partials.jenis_pekerjaan_field', ['j' => $j, 'kesulitan' => $kesulitan])->render();
    };
@endphp

<div class="card mb-4">
    <h5 class="card-header">Tambah jenis pekerjaan</h5>
    <div class="card-body">
        <form method="POST" action="{{ route('jenis-pekerjaan.store') }}">
            @csrf
            {!! $form() !!}
            <button type="submit" class="btn btn-primary mt-3"><i class="bx bx-plus me-1"></i> Tambah</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Jenis</th>
                    <th>Kesulitan</th>
                    <th class="text-end">Durasi standar</th>
                    <th class="text-end">Bobot KPI</th>
                    <th>QC</th>
                    <th>Pelanggan</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($jenis as $j)
                    <tr class="{{ $j->aktif ? '' : 'text-muted' }}">
                        <td>{{ $j->nama }} <div class="small text-muted">{{ $j->kode }}</div></td>
                        <td>{{ $j->tingkat_kesulitan }} · {{ $kesulitan[$j->tingkat_kesulitan] ?? '' }}</td>
                        <td class="text-end text-nowrap">{{ $j->durasi_standar_menit }} menit</td>
                        <td class="text-end">{{ rtrim(rtrim($j->bobot_kpi, '0'), '.') }}</td>
                        <td>{!! $j->perlu_qc ? '<span class="badge bg-label-info">wajib</span>' : '<span class="small text-muted">tidak</span>' !!}</td>
                        <td>{!! $j->perlu_pelanggan ? '<span class="badge bg-label-primary">Billing</span>' : '<span class="small text-muted">opsional</span>' !!}
                            @if ($j->garansi ?? false)<span class="badge bg-label-warning" title="masuk garansi perbaikan">garansi</span>@endif</td>
                        <td><span class="badge {{ $j->aktif ? 'bg-label-success' : 'bg-label-secondary' }}">{{ $j->aktif ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-icon btn-outline-primary" data-bs-toggle="modal" data-bs-target="#ubahJenis{{ $j->id }}" title="Ubah"><i class="bx bx-edit"></i></button>
                            <div class="modal fade text-start" id="ubahJenis{{ $j->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-lg">
                                    <form method="POST" action="{{ route('jenis-pekerjaan.update', $j->id) }}" class="modal-content">
                                        @csrf
                                        @method('PUT')
                                        <div class="modal-header">
                                            <h5 class="modal-title">Ubah {{ $j->nama }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                                        </div>
                                        <div class="modal-body">{!! $form($j) !!}</div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                                            <button type="submit" class="btn btn-primary">Simpan</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

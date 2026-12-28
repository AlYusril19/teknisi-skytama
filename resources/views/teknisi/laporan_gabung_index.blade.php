@extends('layouts.app_sneat')

@section('content')
<div class="card">
    <div class="card-header">
        <h5 class="mb-1">Gabung Laporan Tim</h5>
        <small class="text-muted">Untuk tim susulan atau pengganti: pilih pekerjaan yang laporannya sudah dibuat PIC pertama, lalu isi jam dan barang Anda sendiri. Tidak perlu membuat laporan baru.</small>
    </div>
    <div class="card-body">
        @if ($laporans->isEmpty())
            <div class="alert alert-secondary mb-0">Belum ada laporan terbuka dalam {{ \App\Services\KehadiranLaporan::HARI_GABUNG }} hari terakhir. Jika Anda PIC pertama, {!! \App\Services\PengajuanWo::aktif() ? 'mulai dari <a href="' . route('tugas.ajukan') . '">Ajukan WO</a>' : 'buat laporan lewat <a href="' . route('laporan.create') . '">Buat Laporan</a>' !!}.</div>
        @endif
        <div class="list-group">
            @foreach ($laporans as $l)
                <a href="{{ route('laporan-gabung.create', $l->id) }}" class="list-group-item list-group-item-action">
                    <div class="d-flex justify-content-between">
                        <strong class="text-capitalize">{{ $l->jenis_kegiatan }}{{ $l->mitra ? ' · ' . $l->mitra : '' }}</strong>
                        <span class="badge bg-label-{{ $l->status === 'pending' ? 'warning' : 'secondary' }}">{{ $l->status }}</span>
                    </div>
                    <div class="small">{{ \Carbon\Carbon::parse($l->tanggal_kegiatan)->format('d/m/Y') }} · {{ substr($l->jam_mulai, 0, 5) }}–{{ substr($l->jam_selesai, 0, 5) }} · PIC: {{ $l->namaPic }}</div>
                    <div class="small text-muted">{{ \Illuminate\Support\Str::limit($l->alamat_kegiatan, 60) }} — {{ \Illuminate\Support\Str::limit($l->keterangan_kegiatan, 80) }}</div>
                    @if ($l->sudahIkut)
                        <span class="badge bg-label-success mt-1">Anda sudah di-tag · isi jam Anda sendiri</span>
                    @endif
                </a>
            @endforeach
        </div>
    </div>
</div>
@endsection

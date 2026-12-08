@extends('layouts.app_sneat_admin')

@section('content')
{{-- Rekening bank perusahaan: tujuan transfer yang dipilih mitra saat membayar tagihan (data dipakai pencocokan mutasi bank) --}}
@php
    $isian = function (?\App\Models\RekeningBank $r, string $awalan) {
        return [
            'nama_bank' => old($awalan . 'nama_bank', $r?->nama_bank),
            'kode_bank' => old($awalan . 'kode_bank', $r?->kode_bank),
            'nomor_rekening' => old($awalan . 'nomor_rekening', $r?->nomor_rekening),
            'atas_nama' => old($awalan . 'atas_nama', $r?->atas_nama),
            'cabang' => old($awalan . 'cabang', $r?->cabang),
            'catatan' => old($awalan . 'catatan', $r?->catatan),
            'urutan' => old($awalan . 'urutan', $r?->urutan ?? 0),
            'aktif' => $r ? $r->aktif : true,
        ];
    };
@endphp
<h4 class="fw-bold mb-1">Rekening Bank</h4>
<p class="text-muted mb-4">Rekening perusahaan yang muncul sebagai tujuan transfer saat mitra membayar tagihan. Rekening yang dipilih mitra tercatat di setiap pembayaran, sehingga bisa dicocokkan dengan mutasi bank.</p>

@if ($errors->any())
    <div class="alert alert-danger">
        <strong>Rekening belum tersimpan.</strong>
        <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <h5 class="card-header">Tambah rekening</h5>
            <div class="card-body">
                <form method="POST" action="{{ route('rekening-bank.store') }}" data-form-rekening>
                    @csrf
                    @include('admin.partials.rekening_bank_isian', ['v' => $isian(null, ''), 'id' => 'baru'])
                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-plus me-1"></i> Tambah rekening</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <h5 class="card-header">Daftar rekening</h5>
            @if ($rekening->isEmpty())
                <div class="card-body text-center text-muted py-5">
                    <i class="bx bx-credit-card-front bx-md d-block mb-2"></i>
                    Belum ada rekening. Selama kosong, mitra tetap bisa membayar tanpa memilih rekening tujuan.
                </div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($rekening as $r)
                        <div class="list-group-item d-flex flex-wrap gap-3 align-items-center py-3" data-rekening="{{ $r->id }}">
                            <span class="avatar flex-shrink-0">
                                <span class="avatar-initial rounded bg-label-{{ $r->aktif ? 'primary' : 'secondary' }}"><i class="bx bx-building-house"></i></span>
                            </span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <h6 class="mb-0">{{ $r->nama_bank }}</h6>
                                    @if ($r->kode_bank)<span class="badge bg-label-dark">{{ $r->kode_bank }}</span>@endif
                                    <span class="badge bg-label-{{ $r->aktif ? 'success' : 'secondary' }}">{{ $r->aktif ? 'Aktif' : 'Nonaktif' }}</span>
                                </div>
                                <div class="fw-medium font-monospace">{{ $r->nomor_rekening }}</div>
                                <small class="text-muted">
                                    a.n. {{ $r->atas_nama }}@if ($r->cabang) · {{ $r->cabang }}@endif
                                    · {{ $r->pembayaran_count }} pembayaran
                                    @if ($r->catatan)<br>{{ $r->catatan }}@endif
                                </small>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#ubah-rekening-{{ $r->id }}">
                                    <i class="bx bx-edit-alt me-1"></i> Ubah
                                </button>
                                <form method="POST" action="{{ route('rekening-bank.destroy', $r->id) }}"
                                      onsubmit="return confirm('{{ $r->pembayaran_count ? 'Rekening ini sudah dipakai ' . $r->pembayaran_count . ' pembayaran, jadi akan DINONAKTIFKAN (tidak dihapus). Lanjutkan?' : 'Hapus rekening ' . e($r->nama_bank) . ' ' . e($r->nomor_rekening) . '?' }}');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" @disabled($r->pembayaran_count && ! $r->aktif)>
                                        <i class="bx {{ $r->pembayaran_count ? 'bx-block' : 'bx-trash' }} me-1"></i> {{ $r->pembayaran_count ? 'Nonaktifkan' : 'Hapus' }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>

@foreach ($rekening as $r)
    <div class="modal fade" id="ubah-rekening-{{ $r->id }}" tabindex="-1" aria-labelledby="judul-ubah-{{ $r->id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('rekening-bank.update', $r->id) }}">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title" id="judul-ubah-{{ $r->id }}">Ubah rekening {{ $r->nama_bank }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    @include('admin.partials.rekening_bank_isian', ['v' => $isian($r, '__tidak_ada__'), 'id' => $r->id])
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan perubahan</button>
                </div>
            </form>
        </div>
    </div>
@endforeach
@endsection

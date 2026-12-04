@extends('layouts.app_sneat_admin')

{{-- @section('title', 'Data Kendaraan') --}}

@section('content')

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1">Data Kendaraan</h4>
        <p class="text-muted mb-0">
            Kelola kendaraan yang digunakan untuk pekerjaan teknisi.
        </p>
    </div>

    <a href="{{ route('kendaraan.create') }}" class="btn btn-primary">
        <i class="bx bx-plus me-1"></i>
        Tambah Kendaraan
    </a>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bx bx-check-circle me-1"></i>
        {{ session('success') }}

        <button type="button"
                class="btn-close"
                data-bs-dismiss="alert"></button>
    </div>
@endif

<div class="card">
    <div class="card-header">
        <h5 class="mb-0">Daftar Kendaraan</h5>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th width="50">No</th>
                    <th>Nama Kendaraan</th>
                    <th>Jenis</th>
                    <th>Konsumsi BBM</th>
                    <th>Harga BBM</th>
                    <th>Biaya / KM</th>
                    <th>Status</th>
                    <th width="150">Aksi</th>
                </tr>
            </thead>

            <tbody>
                @forelse($kendaraan as $item)
                    @php
                        $biayaPerKm = $item->konsumsi_bbm > 0
                            ? $item->harga_bbm / $item->konsumsi_bbm
                            : 0;
                    @endphp

                    <tr>
                        <td>{{ $loop->iteration }}</td>

                        <td>
                            <strong>{{ $item->nama }}</strong>

                            @if($item->keterangan)
                                <div class="small text-muted">
                                    {{ $item->keterangan }}
                                </div>
                            @endif
                        </td>

                        <td>
                            <span class="badge bg-label-info">
                                {{ $item->jenis }}
                            </span>
                            @if(($item->kepemilikan ?? 'kantor') === 'pribadi')
                                <span class="badge bg-label-warning">Pribadi</span>
                            @endif
                        </td>

                        <td>
                            {{ number_format($item->konsumsi_bbm, 2, ',', '.') }}
                            km/l
                        </td>

                        <td>
                            Rp {{ number_format($item->harga_bbm, 0, ',', '.') }}
                        </td>

                        <td>
                            <strong>
                                Rp {{ number_format($biayaPerKm, 0, ',', '.') }}
                            </strong>
                        </td>

                        <td>
                            @if($item->aktif)
                                <span class="badge bg-label-success">
                                    Aktif
                                </span>
                            @else
                                <span class="badge bg-label-secondary">
                                    Tidak Aktif
                                </span>
                            @endif
                        </td>

                        <td>
                            <div class="d-flex gap-1">

                                <a href="{{ route('kendaraan.edit', $item->id) }}"
                                   class="btn btn-sm btn-icon btn-outline-primary"
                                   title="Edit">
                                    <i class="bx bx-edit"></i>
                                </a>

                                <form action="{{ route('kendaraan.destroy', $item->id) }}"
                                      method="POST"
                                      onsubmit="return confirm('Yakin ingin menghapus kendaraan ini?')">

                                    @csrf
                                    @method('DELETE')

                                    <button type="submit"
                                            class="btn btn-sm btn-icon btn-outline-danger"
                                            title="Hapus">
                                        <i class="bx bx-trash"></i>
                                    </button>

                                </form>

                            </div>
                        </td>
                    </tr>

                @empty

                    <tr>
                        <td colspan="8" class="text-center py-5">
                            <div class="text-muted">
                                <i class="bx bx-car fs-1 d-block mb-2"></i>
                                Belum ada data kendaraan.
                            </div>

                            <a href="{{ route('kendaraan.create') }}"
                               class="btn btn-primary mt-3">
                                Tambah Kendaraan
                            </a>
                        </td>
                    </tr>

                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
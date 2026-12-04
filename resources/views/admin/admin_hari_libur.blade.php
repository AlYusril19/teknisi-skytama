@extends('layouts.app_sneat_admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Hari Libur & Cuti Bersama</h4>
        <p class="text-muted mb-0">Tanggal di sini otomatis ditandai libur saat admin meng-approve laporan.</p>
    </div>
    <form method="GET" class="d-flex gap-2 align-items-center">
        <label class="small text-muted" for="tahun">Tahun</label>
        <select name="tahun" id="tahun" class="form-select form-select-sm" onchange="this.form.submit()">
            @foreach ($daftarTahun as $t)
                <option value="{{ $t }}" {{ $t == $tahun ? 'selected' : '' }}>{{ $t }}</option>
            @endforeach
        </select>
    </form>
</div>

@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $e)
                <li>{{ $e }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card mb-4">
    <h5 class="card-header">Tambah hari libur</h5>
    <div class="card-body">
        <form method="POST" action="{{ route('hari-libur.store') }}" class="row g-3 align-items-end">
            @csrf
            <div class="col-md-2">
                <label class="form-label" for="tanggal">Tanggal</label>
                <input type="date" class="form-control" id="tanggal" name="tanggal" value="{{ old('tanggal') }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="tanggal_sampai">Sampai (opsional)</label>
                <input type="date" class="form-control" id="tanggal_sampai" name="tanggal_sampai" value="{{ old('tanggal_sampai') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="nama">Keterangan</label>
                <input type="text" class="form-control" id="nama" name="nama" maxlength="150" placeholder="mis. Idul Fitri 1448 H" value="{{ old('nama') }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="jenis">Jenis</label>
                <select class="form-select" id="jenis" name="jenis">
                    @foreach (\App\Models\HariLibur::JENIS as $kode => $label)
                        <option value="{{ $kode }}" {{ old('jenis') == $kode ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="bx bx-plus me-1"></i> Tambah</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <h5 class="card-header">Daftar {{ $tahun }} <span class="badge bg-label-primary ms-1">{{ $hariLibur->count() }} hari</span></h5>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Keterangan</th>
                    <th>Jenis</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($hariLibur as $libur)
                    <tr>
                        <td class="text-nowrap">{{ $libur->tanggal->translatedFormat('D, d M Y') }}</td>
                        <td>{{ $libur->nama }}</td>
                        <td>
                            <span class="badge {{ $libur->jenis === 'cuti_bersama' ? 'bg-label-warning' : 'bg-label-danger' }}">
                                {{ \App\Models\HariLibur::JENIS[$libur->jenis] ?? $libur->jenis }}
                            </span>
                        </td>
                        <td class="text-end text-nowrap">
                            <button type="button" class="btn btn-sm btn-icon btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editLibur{{ $libur->id }}" title="Ubah">
                                <i class="bx bx-edit"></i>
                            </button>
                            <form method="POST" action="{{ route('hari-libur.destroy', $libur->id) }}" class="d-inline" onsubmit="return confirm('Hapus hari libur ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-icon btn-outline-danger" title="Hapus"><i class="bx bx-trash"></i></button>
                            </form>

                            <div class="modal fade text-start" id="editLibur{{ $libur->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog">
                                    <form method="POST" action="{{ route('hari-libur.update', $libur->id) }}" class="modal-content">
                                        @csrf
                                        @method('PUT')
                                        <div class="modal-header">
                                            <h5 class="modal-title">Ubah hari libur</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label class="form-label">Tanggal</label>
                                                <input type="date" class="form-control" name="tanggal" value="{{ $libur->tanggal->toDateString() }}" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Keterangan</label>
                                                <input type="text" class="form-control" name="nama" maxlength="150" value="{{ $libur->nama }}" required>
                                            </div>
                                            <div>
                                                <label class="form-label">Jenis</label>
                                                <select class="form-select" name="jenis">
                                                    @foreach (\App\Models\HariLibur::JENIS as $kode => $label)
                                                        <option value="{{ $kode }}" {{ $libur->jenis == $kode ? 'selected' : '' }}>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                                            <button type="submit" class="btn btn-primary">Simpan</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="text-center text-muted py-5">Belum ada hari libur untuk tahun {{ $tahun }}.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

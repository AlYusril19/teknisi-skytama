@extends('layouts.app_sneat_admin')

@section('content')
<div class="mb-4">
    <h4 class="fw-bold mb-1">Shift Kerja</h4>
    <p class="text-muted mb-0">
        Jam di dalam shift dihitung jam normal, di luar shift dihitung lembur (termasuk yang masuk hari berikutnya).
        Shift dipilih admin saat meng-approve laporan. Laporan tanpa shift memakai jam normal
        {{ \App\Services\PengaturanTagihan::get('jam_normal_mulai') }}–{{ \App\Services\PengaturanTagihan::get('jam_normal_selesai') }}.
    </p>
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
    <h5 class="card-header">Tambah shift</h5>
    <div class="card-body">
        <form method="POST" action="{{ route('shift-kerja.store') }}" class="row g-3 align-items-end">
            @csrf
            <div class="col-md-3">
                <label class="form-label" for="nama">Nama shift</label>
                <input type="text" class="form-control" id="nama" name="nama" maxlength="50" placeholder="mis. Shift 1" value="{{ old('nama') }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="jam_mulai">Jam masuk</label>
                <input type="time" class="form-control" id="jam_mulai" name="jam_mulai" value="{{ old('jam_mulai') }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="jam_selesai">Jam pulang</label>
                <input type="time" class="form-control" id="jam_selesai" name="jam_selesai" value="{{ old('jam_selesai') }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="urutan">Urutan</label>
                <input type="number" class="form-control" id="urutan" name="urutan" min="0" max="100" value="{{ old('urutan', $shifts->count() + 1) }}">
            </div>
            <div class="col-md-1">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="aktif" value="1" id="aktif" checked>
                    <label class="form-check-label" for="aktif">Aktif</label>
                </div>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="bx bx-plus me-1"></i> Tambah</button>
            </div>
            <div class="col-12 form-text mt-1">Jam pulang lebih kecil dari jam masuk berarti shift melewati tengah malam, mis. 22:00–07:00.</div>
        </form>
    </div>
</div>

<div class="card">
    <h5 class="card-header">Daftar shift</h5>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Urutan</th>
                    <th>Nama</th>
                    <th>Jam kerja</th>
                    <th>Durasi</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($shifts as $shift)
                    <tr>
                        <td>{{ $shift->urutan }}</td>
                        <td><strong>{{ $shift->nama }}</strong></td>
                        <td>
                            {{ substr($shift->jam_mulai, 0, 5) }} – {{ substr($shift->jam_selesai, 0, 5) }}
                            @if ($shift->lewatTengahMalam())
                                <span class="badge bg-label-info">lewat tengah malam</span>
                            @endif
                        </td>
                        <td>{{ rtrim(rtrim(number_format($shift->durasiJam(), 2, ',', ''), '0'), ',') }} jam</td>
                        <td>
                            <span class="badge {{ $shift->aktif ? 'bg-label-success' : 'bg-label-secondary' }}">{{ $shift->aktif ? 'Aktif' : 'Nonaktif' }}</span>
                            @if (($dipakai[$shift->id] ?? 0) > 0)
                                <div class="small text-muted">dipakai {{ $dipakai[$shift->id] }} laporan</div>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            <button type="button" class="btn btn-sm btn-icon btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editShift{{ $shift->id }}" title="Ubah">
                                <i class="bx bx-edit"></i>
                            </button>
                            <form method="POST" action="{{ route('shift-kerja.destroy', $shift->id) }}" class="d-inline" onsubmit="return confirm('Hapus shift ini? Jika sudah dipakai laporan, shift hanya dinonaktifkan.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-icon btn-outline-danger" title="Hapus"><i class="bx bx-trash"></i></button>
                            </form>

                            <div class="modal fade text-start" id="editShift{{ $shift->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog">
                                    <form method="POST" action="{{ route('shift-kerja.update', $shift->id) }}" class="modal-content">
                                        @csrf
                                        @method('PUT')
                                        <div class="modal-header">
                                            <h5 class="modal-title">Ubah {{ $shift->nama }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                                        </div>
                                        <div class="modal-body row g-3">
                                            <div class="col-12">
                                                <label class="form-label">Nama shift</label>
                                                <input type="text" class="form-control" name="nama" maxlength="50" value="{{ $shift->nama }}" required>
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label">Jam masuk</label>
                                                <input type="time" class="form-control" name="jam_mulai" value="{{ substr($shift->jam_mulai, 0, 5) }}" required>
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label">Jam pulang</label>
                                                <input type="time" class="form-control" name="jam_selesai" value="{{ substr($shift->jam_selesai, 0, 5) }}" required>
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label">Urutan</label>
                                                <input type="number" class="form-control" name="urutan" min="0" max="100" value="{{ $shift->urutan }}">
                                            </div>
                                            <div class="col-6 d-flex align-items-end">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="aktif" value="1" id="aktif{{ $shift->id }}" {{ $shift->aktif ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="aktif{{ $shift->id }}">Aktif</label>
                                                </div>
                                            </div>
                                            <div class="col-12 small text-muted">Perubahan hanya berlaku untuk laporan yang di-Accept setelahnya.</div>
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
                        <td colspan="6" class="text-center text-muted py-5">Belum ada shift. Tambahkan shift di atas.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

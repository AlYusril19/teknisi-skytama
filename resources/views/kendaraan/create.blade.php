@extends('layouts.app_sneat_admin')

@section('content')

<div class="mb-4">
    <h4 class="fw-bold mb-1">Tambah Kendaraan</h4>
    <p class="text-muted mb-0">
        Tambahkan kendaraan yang digunakan untuk operasional teknisi.
    </p>
</div>

@if($errors->any())
    <div class="alert alert-danger">
        <strong>Terdapat kesalahan:</strong>

        <ul class="mb-0 mt-2">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form action="{{ route('kendaraan.store') }}" method="POST">

    @csrf

    <div class="card">
        <div class="card-body">

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">
                        Nama Kendaraan
                    </label>

                    <input type="text"
                           name="nama"
                           class="form-control"
                           value="{{ old('nama') }}"
                           placeholder="Contoh: Honda Beat"
                           required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Jenis Kendaraan
                    </label>

                    <select name="jenis" class="form-select" required>
                        <option value="">-- Pilih Jenis --</option>

                        <option value="Motor"
                            {{ old('jenis') == 'Motor' ? 'selected' : '' }}>
                            Motor
                        </option>

                        <option value="Mobil"
                            {{ old('jenis') == 'Mobil' ? 'selected' : '' }}>
                            Mobil
                        </option>

                        <option value="Pickup"
                            {{ old('jenis') == 'Pickup' ? 'selected' : '' }}>
                            Pickup
                        </option>

                        <option value="Lainnya"
                            {{ old('jenis') == 'Lainnya' ? 'selected' : '' }}>
                            Lainnya
                        </option>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Konsumsi BBM
                    </label>

                    <div class="input-group">
                        <input type="number"
                               name="konsumsi_bbm"
                               class="form-control"
                               value="{{ old('konsumsi_bbm') }}"
                               step="0.01"
                               min="0.01"
                               placeholder="Contoh: 45"
                               required>

                        <span class="input-group-text">
                            km/l
                        </span>
                    </div>

                    <div class="form-text">
                        Contoh: kendaraan menempuh 45 km untuk 1 liter BBM.
                    </div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Harga BBM
                    </label>

                    <div class="input-group">
                        <span class="input-group-text">
                            Rp
                        </span>

                        <input type="number"
                               name="harga_bbm"
                               class="form-control"
                               value="{{ old('harga_bbm') }}"
                               min="0"
                               step="100"
                               placeholder="Contoh: 10000"
                               required>
                    </div>

                    <div class="form-text">
                        Harga BBM per liter.
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Kepemilikan</label>
                    <select name="kepemilikan" class="form-select">
                        <option value="kantor" {{ old('kepemilikan', 'kantor') == 'kantor' ? 'selected' : '' }}>Kendaraan kantor</option>
                        <option value="pribadi" {{ old('kepemilikan') == 'pribadi' ? 'selected' : '' }}>Kendaraan pribadi teknisi</option>
                    </select>
                    <div class="form-text">Kendaraan pribadi bisa diberi biaya penyusutan per km.</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Waktu tempuh</label>
                    <div class="input-group">
                        <input type="number" name="menit_per_km" class="form-control" step="0.01" min="0" placeholder="ikut pengaturan" value="{{ old('menit_per_km') }}">
                        <span class="input-group-text">menit/km</span>
                    </div>
                    <div class="form-text">Kosongkan agar mengikuti Pengaturan Tagihan.</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Penyusutan</label>
                    <div class="input-group">
                        <span class="input-group-text">Rp</span>
                        <input type="number" name="penyusutan_per_km" class="form-control" step="1" min="0" placeholder="0" value="{{ old('penyusutan_per_km') }}">
                        <span class="input-group-text">/km</span>
                    </div>
                    <div class="form-text">Untuk kendaraan pribadi (mesin hitung baru).</div>
                </div>

                <div class="col-md-12">
                    <label class="form-label">
                        Keterangan
                    </label>

                    <textarea name="keterangan"
                              class="form-control"
                              rows="3"
                              placeholder="Catatan kendaraan (opsional)">{{ old('keterangan') }}</textarea>
                </div>

                <div class="col-md-12">
                    <div class="form-check form-switch">
                        <input type="checkbox"
                               name="aktif"
                               value="1"
                               class="form-check-input"
                               id="aktif"
                               {{ old('aktif', true) ? 'checked' : '' }}>

                        <label class="form-check-label" for="aktif">
                            Kendaraan Aktif
                        </label>
                    </div>
                </div>

            </div>

        </div>

        <div class="card-footer d-flex justify-content-end gap-2">

            <a href="{{ route('kendaraan.index') }}"
               class="btn btn-outline-secondary">
                Batal
            </a>

            <button type="submit" class="btn btn-primary">
                <i class="bx bx-save me-1"></i>
                Simpan
            </button>

        </div>
    </div>

</form>

@endsection
<div class="border rounded p-2 mb-2 baris-manual">
    <div class="d-flex justify-content-between align-items-center mb-1">
        <span class="small fw-semibold">Pelanggan manual <span class="badge bg-label-warning">belum terverifikasi</span></span>
        <button type="button" class="btn btn-sm btn-link text-danger p-0 hapus-baris">hapus</button>
    </div>
    <div class="row g-2">
        <div class="col-md-5"><input type="text" class="form-control form-control-sm" name="manual[{{ $i }}][nama]" maxlength="150" placeholder="Nama" value="{{ $m['nama'] ?? '' }}" required></div>
        <div class="col-md-3"><input type="text" class="form-control form-control-sm" name="manual[{{ $i }}][telepon]" maxlength="30" placeholder="No. HP" value="{{ $m['telepon'] ?? '' }}"></div>
        <div class="col-md-4"><input type="text" class="form-control form-control-sm" name="manual[{{ $i }}][alamat]" maxlength="255" placeholder="Alamat" value="{{ $m['alamat'] ?? '' }}" required></div>
    </div>
</div>

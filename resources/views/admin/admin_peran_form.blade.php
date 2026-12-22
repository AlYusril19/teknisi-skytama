@extends('layouts.app_sneat_admin')

@section('content')
@php
    $baru = ! $peran->exists;
    $izinDipilih = old('izin', $peran->izin ?? []);
    $portal = old('portal', $peran->portal ?? 'admin');
@endphp

<div class="mb-4">
    <h4 class="fw-bold mb-1">{{ $baru ? 'Role baru' : 'Atur akses: ' . $peran->nama }}</h4>
    <p class="text-muted mb-0">Centang menu yang boleh dibuka role ini. Kelola role selalu khusus superadmin.</p>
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

<form method="POST" action="{{ $baru ? route('peran.store') : route('peran.update', $peran->id) }}">
    @csrf
    @unless ($baru) @method('PUT') @endunless

    <div class="card mb-4">
        <div class="card-body row g-3">
            <div class="col-md-5">
                <label class="form-label" for="nama">Nama role</label>
                <input type="text" class="form-control" id="nama" name="nama" maxlength="60" value="{{ old('nama', $peran->nama) }}" required>
                @unless ($baru)
                    <div class="form-text">Kode: {{ $peran->kode }}</div>
                @endunless
            </div>
            <div class="col-md-4">
                <label class="form-label" for="portal">Masuk ke</label>
                <select class="form-select" id="portal" name="portal" {{ $peran->sistem ? 'disabled' : '' }}>
                    @foreach (\App\Services\HakAkses::PORTAL as $kode => $label)
                        <option value="{{ $kode }}" {{ $portal === $kode ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                @if ($peran->sistem)
                    <input type="hidden" name="portal" value="{{ $peran->portal }}">
                    <div class="form-text">Portal role bawaan tidak bisa diubah.</div>
                @endif
            </div>
            <div class="col-md-12">
                <label class="form-label" for="keterangan">Keterangan (opsional)</label>
                <input type="text" class="form-control" id="keterangan" name="keterangan" maxlength="255" value="{{ old('keterangan', $peran->keterangan) }}">
            </div>
        </div>
    </div>

    <div class="card mb-4" id="kartu-izin">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0" id="judul-izin">Hak akses panel admin</h5>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-centang="1">Centang semua</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-centang="0">Kosongkan</button>
            </div>
        </div>
        <div class="card-body">
            <div class="row">
                @foreach (\App\Services\HakAkses::IZIN as $grup => $daftar)
                    @php($grupTeknisi = (bool) array_intersect(array_keys($daftar), \App\Services\HakAkses::IZIN_PORTAL_TEKNISI))
                    <div class="col-md-6 mb-4 grup-izin" data-teknisi="{{ $grupTeknisi ? 1 : 0 }}">
                        <h6 class="text-uppercase small text-muted mb-2">{{ $grup }}</h6>
                        @foreach ($daftar as $kode => $label)
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="izin[]" value="{{ $kode }}" id="izin_{{ $kode }}"
                                    {{ in_array($kode, $izinDipilih) ? 'checked' : '' }}>
                                <label class="form-check-label" for="izin_{{ $kode }}">
                                    {{ $label }}
                                    <span class="d-block small text-muted">{{ $kode }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
            <div class="alert alert-info small mb-0 d-none" id="info-izin-teknisi">
                Role teknisi tetap masuk ke portal teknisi. Yang bisa ditambahkan hanya akses <b>Monitoring jaringan (NMS)</b>:
                menu <b>Monitoring Jaringan</b> muncul di sidebar teknisi sesuai izin yang dicentang.
            </div>
            <div class="alert alert-info small mb-0" id="info-izin-admin">
                Contoh operator: centang "Lihat laporan" dan "Approval laporan" saja. Operator meng-Accept dan memilih shift,
                lalu admin merapikan tagihan lewat "Ubah tagihan" setelah di-approve.
            </div>
        </div>
    </div>
    <div class="alert alert-secondary small d-none" id="info-portal">Role mitra tidak memakai hak akses panel admin.</div>

    <div class="d-flex justify-content-end gap-2 mb-4">
        <a href="{{ route('peran.index') }}" class="btn btn-outline-secondary">Batal</a>
        <button type="submit" class="btn btn-primary"><i class="bx bx-save me-1"></i> Simpan</button>
    </div>
</form>
@endsection

@section('js')
<script>
    (function () {
        const portal = document.getElementById('portal');
        const kartu = document.getElementById('kartu-izin');
        const info = document.getElementById('info-portal');
        // portal teknisi: hanya grup izin NMS yang ditampilkan (lainnya tidak berlaku dan dibuang saat simpan)
        function atur() {
            const admin = portal.value === 'admin', teknisi = portal.value === 'teknisi';
            kartu.classList.toggle('d-none', !admin && !teknisi);
            info.classList.toggle('d-none', admin || teknisi);
            document.querySelectorAll('.grup-izin').forEach(g => g.classList.toggle('d-none', teknisi && g.dataset.teknisi !== '1'));
            document.getElementById('judul-izin').textContent = teknisi ? 'Akses tambahan untuk teknisi' : 'Hak akses panel admin';
            document.getElementById('info-izin-teknisi').classList.toggle('d-none', !teknisi);
            document.getElementById('info-izin-admin').classList.toggle('d-none', !admin);
        }
        portal.addEventListener('change', atur);
        atur();
        document.querySelectorAll('[data-centang]').forEach(btn => btn.addEventListener('click', () => {
            document.querySelectorAll('.grup-izin:not(.d-none) input[name="izin[]"]').forEach(cb => cb.checked = btn.dataset.centang === '1');
        }));
    })();
</script>
@endsection

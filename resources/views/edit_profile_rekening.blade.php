@extends($layout)

@section('content')
@php
    $rekening = \App\Models\RekeningUser::milik((int) session('user_id'));
@endphp
<div class="row justify-content-center">
    <div class="col-xl-12">
        @include('navbar_profile_user')

        @if (session('success'))
            <div class="alert alert-success py-2">{{ session('success') }}</div>
        @endif
        @if (\App\Models\RekeningUser::perluDiisi((int) session('user_id')))
            <div class="alert alert-warning py-2">
                <i class="bx bx-error-circle me-1"></i> Ada reimburse Anda yang sudah disetujui dan menunggu dicairkan. Isi rekening agar bisa ditransfer di akhir bulan.
            </div>
        @endif

        <div class="card">
            <h5 class="card-header">Rekening Pencairan</h5>
            <div class="card-body">
                <p class="text-muted small mb-4">
                    Rekening bank atau e-wallet untuk menerima pencairan reimburse (dicairkan sekali di akhir bulan).
                    Nomor disimpan terenkripsi dan hanya terlihat oleh Anda dan admin yang memproses pencairan.
                    Setiap perubahan dicatat dan Anda akan menerima pemberitahuan.
                </p>
                @if ($rekening)
                    <div class="border rounded p-3 mb-4 d-flex flex-wrap gap-3 align-items-center">
                        <span class="avatar"><span class="avatar-initial rounded bg-label-success"><i class="bx bx-credit-card"></i></span></span>
                        <div class="flex-grow-1">
                            <div class="fw-semibold">{{ $rekening->nama_bank }} · <span class="font-monospace">{{ $rekening->nomor_rekening }}</span></div>
                            <small class="text-muted">a.n. {{ $rekening->atas_nama }}@if ($rekening->diubah_at) · terakhir diubah {{ $rekening->diubah_at->translatedFormat('d M Y H:i') }}@endif</small>
                        </div>
                    </div>
                @endif
                <form method="POST" action="{{ route('profil.rekening') }}" data-satu-kali>
                    @csrf
                    @method('PUT')
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="nama_bank">Bank / e-wallet</label>
                            <input type="text" class="form-control @error('nama_bank') is-invalid @enderror" id="nama_bank" name="nama_bank" maxlength="60" list="daftar-bank"
                                   value="{{ old('nama_bank', $rekening?->nama_bank) }}" placeholder="Mis. BRI, BCA, DANA" required>
                            <datalist id="daftar-bank">
                                @foreach (['BRI', 'BCA', 'BNI', 'Mandiri', 'BSI', 'BTN', 'CIMB Niaga', 'Bank Jatim', 'SeaBank', 'Bank Jago', 'DANA', 'OVO', 'GoPay', 'ShopeePay', 'LinkAja'] as $b)
                                    <option value="{{ $b }}">
                                @endforeach
                            </datalist>
                            @error('nama_bank')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="nomor_rekening">Nomor rekening / nomor e-wallet</label>
                            <input type="text" inputmode="numeric" class="form-control font-monospace @error('nomor_rekening') is-invalid @enderror" id="nomor_rekening" name="nomor_rekening" maxlength="40"
                                   value="{{ old('nomor_rekening', $rekening?->nomor_rekening) }}" placeholder="1234 5678 9012" autocomplete="off" required>
                            @error('nomor_rekening')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="atas_nama">Atas nama</label>
                            <input type="text" class="form-control @error('atas_nama') is-invalid @enderror" id="atas_nama" name="atas_nama" maxlength="100"
                                   value="{{ old('atas_nama', $rekening?->atas_nama) }}" placeholder="Sesuai buku tabungan / aplikasi" required>
                            @error('atas_nama')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="mt-4">
                        <button type="submit" class="btn btn-primary"><i class="bx bx-save me-1"></i> Simpan rekening</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<script>
    document.querySelectorAll('form[data-satu-kali]').forEach(function (f) {
        f.addEventListener('submit', function () { var b = f.querySelector('[type=submit]'); if (b) b.disabled = true; });
    });
</script>
@endsection

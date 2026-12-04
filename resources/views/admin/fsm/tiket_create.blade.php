@extends('layouts.app_sneat_admin')

@section('content')
@php $sumber = old('sumber', $billingSiap ? 'billing' : 'manual'); @endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Catat Tiket Pelanggan</h4>
        <p class="text-muted mb-0">Satu tiket untuk satu keluhan pelanggan.</p>
    </div>
    <a href="{{ route('tiket.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i> Kembali</a>
</div>

<form method="POST" action="{{ route('tiket.store') }}" id="formTiket">
    @csrf
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card">
                <h5 class="card-header">Pelanggan</h5>
                <div class="card-body">
                    <div class="btn-group mb-3" role="group">
                        <input type="radio" class="btn-check" name="sumber" id="sumberBilling" value="billing" {{ $sumber === 'billing' ? 'checked' : '' }} {{ $billingSiap ? '' : 'disabled' }}>
                        <label class="btn btn-outline-primary" for="sumberBilling">Dari Billing</label>
                        <input type="radio" class="btn-check" name="sumber" id="sumberManual" value="manual" {{ $sumber === 'manual' ? 'checked' : '' }}>
                        <label class="btn btn-outline-primary" for="sumberManual">Isi manual</label>
                    </div>

                    <div data-sumber="billing">
                        <input type="hidden" name="pelanggan_kode" id="pelanggan_kode" value="{{ old('pelanggan_kode') }}">
                        <div id="terpilih" class="alert alert-primary py-2 {{ old('pelanggan_kode') ? '' : 'd-none' }}">
                            <span id="labelTerpilih">{{ old('pelanggan_kode') }}</span>
                            <button type="button" class="btn-close float-end" id="hapusPilih" aria-label="Hapus"></button>
                        </div>
                        <div class="input-group input-group-merge">
                            <span class="input-group-text"><i class="bx bx-search"></i></span>
                            <input type="search" class="form-control" id="cariPelanggan" placeholder="klik untuk melihat daftar, atau ketik nama / kode / no. HP">
                        </div>
                    </div>

                    <div data-sumber="manual" class="row g-3 d-none">
                        @unless ($billingSiap)
                            <div class="col-12"><div class="alert alert-warning py-2 mb-0">Billing belum dikonfigurasi, data pelanggan diisi manual.</div></div>
                        @endunless
                        <div class="col-md-6">
                            <label class="form-label" for="nama">Nama</label>
                            <input type="text" class="form-control" id="nama" name="nama" maxlength="150" value="{{ old('nama') }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="telepon">No. HP</label>
                            <input type="text" class="form-control" id="telepon" name="telepon" maxlength="30" value="{{ old('telepon') }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="alamat">Alamat</label>
                            <input type="text" class="form-control" id="alamat" name="alamat" maxlength="255" value="{{ old('alamat') }}">
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label" for="desa">Desa <span class="text-muted small">(kosongkan = desa dari data Billing)</span></label>
                        @if ($desa)
                            <div class="input-group input-group-merge">
                                <span class="input-group-text"><i class="bx bx-map-pin"></i></span>
                                <input type="text" class="form-control" id="desa" name="desa" maxlength="150" value="{{ old('desa') }}" placeholder="klik untuk memilih desa">
                            </div>
                        @else
                            <input type="text" class="form-control" id="desa" name="desa" maxlength="150" value="{{ old('desa') }}">
                            @if ($desaGalat)<div class="form-text text-warning">{{ $desaGalat }}</div>@endif
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card">
                <h5 class="card-header">Keluhan</h5>
                <div class="card-body row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="kategori">Kategori</label>
                        <select class="form-select" id="kategori" name="kategori" required>
                            @foreach (\App\Models\Tiket::KATEGORI as $k => $v)
                                <option value="{{ $k }}" {{ old('kategori') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="kanal">Masuk lewat</label>
                        <select class="form-select" id="kanal" name="kanal" required>
                            @foreach (collect(\App\Models\Tiket::KANAL)->except('pemantau') as $k => $v)
                                <option value="{{ $k }}" {{ old('kanal', 'whatsapp') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="keluhan">Keluhan</label>
                        <textarea class="form-control" id="keluhan" name="keluhan" rows="5" maxlength="2000" required placeholder="mis. Internet mati sejak pagi, lampu LOS merah">{{ old('keluhan') }}</textarea>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary"><i class="bx bx-save me-1"></i> Simpan tiket</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<script src="{{ asset('js/pilih-fsm.js') }}?v={{ filemtime(public_path('js/pilih-fsm.js')) }}"></script>
<script>
(function () {
    const url = @json(route('pelanggan-billing.cari'));
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const $ = (s) => document.querySelector(s);
    const kotak = $('#cariPelanggan');

    function tampilSumber() {
        const s = document.querySelector('input[name=sumber]:checked')?.value || 'manual';
        document.querySelectorAll('[data-sumber]').forEach((el) => {
            const aktif = el.dataset.sumber === s;
            el.classList.toggle('d-none', !aktif);
            el.querySelectorAll('input').forEach((i) => { i.disabled = !aktif; });
        });
    }
    document.querySelectorAll('input[name=sumber]').forEach((r) => r.addEventListener('change', tampilSumber));
    tampilSumber();

    const daftarDesa = @json($desa);
    if (daftarDesa.length) PilihDesa($('#desa'), daftarDesa);
    PilihPelanggan(kotak, {
        url,
        sudahDipilih: (kode) => $('#pelanggan_kode').value === kode,
        saatPilih(p) {
            $('#pelanggan_kode').value = p.kode;
            $('#labelTerpilih').innerHTML = '<strong>' + esc(p.nama) + '</strong> · ' + esc([p.kode, p.telepon].filter(Boolean).join(' · '));
            $('#terpilih').classList.remove('d-none');
            // desa ikut dari Billing (masih bisa diubah)
            if (p.desa && !$('#desa').value) $('#desa').value = p.desa;
        },
    });
    $('#hapusPilih').addEventListener('click', () => {
        $('#pelanggan_kode').value = '';
        $('#terpilih').classList.add('d-none');
    });
})();
</script>
@endsection

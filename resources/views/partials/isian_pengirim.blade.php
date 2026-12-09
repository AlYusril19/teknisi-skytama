{{--
    Isian opsional pengirim transfer untuk pencocokan mutasi bank (integrasi finance).
    Variabel: $awalan (prefix id, wajib unik per halaman), $ringkas (bool: tanpa teks bantuan).
    Nilai awal hanya dari old() (form dikirim ulang); modal konfirmasi admin mengisi lewat JS.
--}}
@php
    $awalan = $awalan ?? 'pengirim';
@endphp
<div class="row g-2">
    <div class="col-sm-6">
        <label class="form-label" for="{{ $awalan }}_nomor_referensi">No. referensi / berita transfer</label>
        <input type="text" class="form-control" id="{{ $awalan }}_nomor_referensi" name="nomor_referensi" maxlength="64" value="{{ old('nomor_referensi') }}" placeholder="Opsional">
    </div>
    <div class="col-sm-6">
        <label class="form-label" for="{{ $awalan }}_waktu_transfer">Jam transfer</label>
        <input type="datetime-local" class="form-control" id="{{ $awalan }}_waktu_transfer" name="waktu_transfer" value="{{ old('waktu_transfer') }}" max="{{ now()->format('Y-m-d\TH:i') }}">
    </div>
    <div class="col-sm-6">
        <label class="form-label" for="{{ $awalan }}_bank_pengirim">Bank / e-wallet pengirim</label>
        <input type="text" class="form-control" id="{{ $awalan }}_bank_pengirim" name="bank_pengirim" maxlength="60" value="{{ old('bank_pengirim') }}" placeholder="Mis. BRI, BCA, DANA">
    </div>
    <div class="col-sm-6">
        <label class="form-label" for="{{ $awalan }}_rekening_pengirim">Rekening pengirim</label>
        <input type="text" class="form-control" id="{{ $awalan }}_rekening_pengirim" name="rekening_pengirim" maxlength="40" value="{{ old('rekening_pengirim') }}" placeholder="Boleh 4 angka terakhir, mis. ****1234">
    </div>
</div>
@foreach (['nomor_referensi', 'bank_pengirim', 'rekening_pengirim', 'waktu_transfer'] as $kolomGalat)
    @error($kolomGalat)<div class="text-danger small mt-1">{{ $message }}</div>@enderror
@endforeach
@empty($ringkas)
    <div class="form-text">Semua opsional. Membantu mencocokkan pembayaran dengan mutasi bank.</div>
@endempty

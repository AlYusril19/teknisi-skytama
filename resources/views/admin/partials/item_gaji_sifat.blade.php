{{-- Sifat item gaji untuk mesin hitung tagihan baru. $item boleh null (form tambah). --}}
@php
    $sifat = [
        'dasar_tarif_jam' => ['Dasar tarif jam kerja', 'Dihitung ke tarif per jam: total item / pembagi jam.', true],
        'dasar_lembur' => ['Dasar tarif lembur', 'Ikut dihitung saat menentukan tarif lembur.', true],
        'dasar_libur' => ['Dasar tarif hari libur', 'Ikut dihitung saat kerja di hari libur / cuti bersama.', true],
        'transport_harian' => ['Uang transport harian', 'Ditagihkan per orang per hari sebagai Biaya Transport, tidak masuk tarif jam.', false],
    ];
@endphp
<div class="row mb-3">
    <label class="col-sm-2 col-form-label">Dipakai untuk tagihan</label>
    <div class="col-sm-10">
        @foreach ($sifat as $kolom => [$label, $bantuan, $bawaan])
            <div class="form-check mb-2">
                <input type="hidden" name="{{ $kolom }}" value="0">
                <input class="form-check-input" type="checkbox" name="{{ $kolom }}" value="1" id="{{ $kolom }}"
                    {{ old($kolom, $item->{$kolom} ?? $bawaan) ? 'checked' : '' }}>
                <label class="form-check-label" for="{{ $kolom }}">{{ $label }}</label>
                <div class="form-text mt-0">{{ $bantuan }}</div>
            </div>
        @endforeach
        <div class="form-text">Pengaturan ini hanya berlaku jika mesin hitung tagihan baru diaktifkan.</div>
    </div>
</div>

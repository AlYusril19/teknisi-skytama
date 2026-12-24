{{-- Batas KM transport khusus mitra (App\Services\BatasTransport); $biaya null = form tambah --}}
@if (\App\Services\BatasTransport::adaKolom())
    @php
        $umum = fn ($k) => ($n = \App\Services\PengaturanTagihan::angka($k)) > 0 ? \App\Services\BatasTransport::km($n) . ' km' : 'tanpa batas';
    @endphp
    @foreach (['transport_min_km' => 'Minimum', 'transport_max_km' => 'Maksimum'] as $kolom => $label)
        <div class="row mb-3">
            <label class="col-sm-2 col-form-label" for="{{ $kolom }}">{{ $label }} Jarak Transport</label>
            <div class="col-sm-10">
                <div class="input-group">
                    <input type="number" class="form-control" id="{{ $kolom }}" name="{{ $kolom }}" step="0.01" min="0" max="1000" placeholder="kosongkan = ikut pengaturan umum" value="{{ old($kolom, $biaya->{$kolom} ?? '') }}">
                    <span class="input-group-text">KM</span>
                </div>
                <div class="form-text">Kosongkan agar ikut Pengaturan Tagihan (sekarang {{ $umum($kolom) }}). Isi 0 = tanpa {{ strtolower($label) }} untuk mitra ini.</div>
                @if ($loop->last)
                    <div class="form-text">Bila Jarak Tempuh di bawah minimum atau di atas maksimum, uang transport per orang memakai <strong>Biaya Transport</strong> di atas, bukan gaji transport.
                        BBM dan ganti waktu perjalanan tetap ditagih. Bila Biaya Transport kosong, admin diminta mengisinya manual saat menyetujui laporan.</div>
                @endif
            </div>
        </div>
    @endforeach
@endif

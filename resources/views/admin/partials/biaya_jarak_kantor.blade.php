{{-- Jarak jalan dari tiap kantor cabang (App\Services\KantorLaporan). Kantor pusat = Jarak Tempuh di atasnya. $biaya null = form tambah --}}
@php
    $daftarCabang = \App\Services\KantorLaporan::cabang();
    $jarakCabang = $daftarCabang->isNotEmpty() && $biaya ? $biaya->jarakKantor->pluck('jarak_km', 'area_id') : collect();
@endphp
@foreach ($daftarCabang as $k)
    <div class="row mb-3">
        <label class="col-sm-2 col-form-label" for="jarak_kantor_{{ $k->id }}">Jarak dari {{ $k->nama }}</label>
        <div class="col-sm-10">
            <div class="input-group">
                <input type="number" class="form-control @error('jarak_kantor.' . $k->id) is-invalid @enderror" id="jarak_kantor_{{ $k->id }}" name="jarak_kantor[{{ $k->id }}]" step="0.01" min="0" max="{{ \App\Services\KantorLaporan::MAKS_KM }}"
                    placeholder="Belum diisi" value="{{ old('jarak_kantor.' . $k->id, $jarakCabang[$k->id] ?? '') }}">
                <span class="input-group-text">KM</span>
                @include('admin.partials.biaya_tombol_rute', ['kantor' => $k])
            </div>
            @error('jarak_kantor.' . $k->id)<div class="text-danger small">{{ $message }}</div>@enderror
            @if ($loop->last)
                <div class="form-text">Sekali jalan. Dipakai untuk staf yang berangkat dari kantor itu. Kosong = memakai jarak kantor pusat, dan admin diberi tahu saat menyetujui laporan.</div>
            @endif
        </div>
    </div>
@endforeach

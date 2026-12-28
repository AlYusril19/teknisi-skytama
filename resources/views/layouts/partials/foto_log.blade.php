{{-- Foto (kamera teknisi) di satu baris riwayat work order. Param: $log (WorkOrderLog) --}}
@php $fotoLog = $log->foto ? $log->urlFoto() : []; @endphp
@if ($fotoLog)
    <div class="d-flex flex-wrap gap-1 mt-1" data-foto-grup>
        @foreach ($fotoLog as $i => $u)
            <a href="{{ $u }}" target="_blank" rel="noopener" data-foto title="Buka foto {{ $i + 1 }}">
                <img src="{{ $u }}" alt="Foto {{ $i + 1 }}" loading="lazy" style="width: 64px; height: 64px; object-fit: cover; border-radius: .35rem; border: 1px solid #ddd;">
            </a>
        @endforeach
    </div>
@endif

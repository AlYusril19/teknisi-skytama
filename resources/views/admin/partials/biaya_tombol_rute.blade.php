{{-- Buka rute kantor → mitra di Google Maps (tab baru). $kantor = AbsenArea; titik tujuan dari isian #titik (partials/biaya_titik). --}}
@if (\App\Services\KantorLaporan::tersedia() && $kantor)
    <button type="button" class="btn btn-outline-primary" data-lihat-rute="{{ $kantor->lat }},{{ $kantor->lng }}" title="Rute dari {{ $kantor->nama }} di Google Maps"><i class="bx bx-map me-1"></i>Lihat rute</button>
@endif

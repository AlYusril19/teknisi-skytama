{{-- Work order asal & pelanggannya di daftar laporan. Tidak tampil bila keterangan (format lama) sudah memuatnya. Param: $wo, $ket --}}
@if ($wo && ! str_contains((string) $ket, $wo->nomor))
    <div class="small text-muted">{{ $wo->nomor }} · {{ $wo->sasaran() }}</div>
@endif

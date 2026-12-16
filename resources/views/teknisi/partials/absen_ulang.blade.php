{{-- Absen yang masih menunggu persetujuan (mis. wajah tidak cocok karena kendala kamera) boleh diulang staf. --}}
<div class="alert alert-warning small py-2 d-flex flex-wrap align-items-center gap-2" id="absenUlang">
    <span class="me-auto"><i class="bx bx-time-five"></i> Absen {{ $jenisUlang }} {{ $a->{$jenisUlang . '_at'}?->format('H:i') }} menunggu persetujuan admin{{ $a->{$jenisUlang . '_alasan'} ? ' (' . $a->{$jenisUlang . '_alasan'} . ')' : '' }}.
        Ada kendala kamera atau sistem? Anda bisa absen {{ $jenisUlang }} ulang.</span>
    <a href="{{ route($r . '.index', ['ulang' => $jenisUlang]) }}" class="btn btn-sm btn-warning"><i class="bx bx-refresh me-1"></i> Absen {{ $jenisUlang }} ulang</a>
</div>

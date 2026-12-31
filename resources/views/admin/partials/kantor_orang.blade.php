{{-- Kantor keberangkatan satu orang di daftar tim (App\Services\KantorLaporan). $k null = kantornya hanya satu / laporan lama --}}
@if ($k)
    <li class="small text-muted ps-4 mb-1" data-kantor-orang><i class="bx bx-buildings"></i> {{ $k['nama'] }}@if ($k['tanda']) <span @class(['text-warning' => $k['sumber'] !== 'tetap'])>({{ $k['tanda'] }})</span>@endif</li>
@endif

{{-- Lencana nilai disiplin: $nilai = 0..100 atau null --}}
@if ($nilai === null)
    <span class="text-muted">{{ $kosong ?? 'Data belum cukup' }}</span>
@else
    @php [$label, $warna] = \App\Services\Performa\DisiplinTeknisi::tingkat($nilai); @endphp
    <span class="badge bg-label-{{ $warna }}">{{ $nilai }} · {{ $label }}</span>
@endif

{{-- Satu kesimpulan: $b = ['rasio','yakin','hasil'] --}}
@php use App\Services\Performa\PerformaTeknisi as P; @endphp
@if ($b['hasil'] === 'cepat')
    <span class="badge bg-label-success">{{ P::selisih($b['rasio']) }}</span>
@elseif ($b['hasil'] === 'lambat')
    <span class="badge bg-label-warning">{{ P::selisih($b['rasio']) }}</span>
@elseif ($b['hasil'] === 'setara')
    <span class="badge bg-label-secondary">Belum bisa dibedakan</span>
@else
    <span class="text-muted">Data belum cukup</span>
@endif

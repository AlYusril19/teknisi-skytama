{{-- Keterangan WO ajuan teknisi untuk admin. $wo (jenis, pelanggan, penugasan termuat). Aturan: App\Services\PengajuanWo --}}
@php $namaPengaju = \App\Models\User::whereKey($wo->dibuat_oleh)->value('name') ?? 'Teknisi #' . $wo->dibuat_oleh; @endphp
<div class="small mt-1" data-ajuan-wo="{{ $wo->id }}">
    {!! \App\Services\PengajuanWo::lencana($wo) !!}
    <span class="text-muted">oleh {{ $namaPengaju }}, {{ $wo->created_at?->format('d-m-Y H:i') }}</span>
    @if (\App\Services\PengajuanWo::menunggu($wo))
        @foreach (\App\Services\PengajuanWo::tanda($wo) as $t)
            <div class="text-warning mt-1"><i class="bx bx-error-circle"></i> {{ $t }}</div>
        @endforeach
    @elseif ($wo->pengajuan_catatan)
        <div class="mt-1">Alasan: {{ $wo->pengajuan_catatan }}</div>
    @endif
</div>

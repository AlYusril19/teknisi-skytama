{{-- Waktu tunda / break laporan (hanya baca, portal internal). Variabel: $laporan. Tanpa tunda = tidak tampil. --}}
@php $tunda = \App\Services\JedaLaporan::daftar($laporan); @endphp
@if ($tunda)
  <div class="border rounded p-2 mt-2 small" data-tunda>
    <div class="fw-semibold mb-1"><i class="bx bx-pause-circle"></i> Waktu tunda <span class="text-muted fw-normal">(tidak dihitung sebagai jam kerja)</span></div>
    @foreach ($tunda as $t)
      <div class="d-flex justify-content-between gap-2">
        <span>{{ $t['alasan'] }}@if ($t['catatan']): {{ $t['catatan'] }}@endif <span class="text-muted">({{ $t['nama'] ?? 'tim' }})</span></span>
        <span class="text-nowrap">{{ $t['jam'] }} · {{ $t['lama'] }}</span>
      </div>
    @endforeach
  </div>
@endif

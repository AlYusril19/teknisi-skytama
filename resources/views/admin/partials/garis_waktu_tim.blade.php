{{--
  Garis waktu tim pada satu laporan (tim susulan / serah terima / pulang lebih awal).
  Variabel: $garisWaktu (hasil KehadiranLaporan::garisWaktu). Kosong = semua ikut jam laporan, tidak tampil.
--}}
@if (! empty($garisWaktu))
  <div class="border rounded p-2 mt-2 small">
    <div class="fw-semibold mb-1"><i class="bx bx-time-five"></i> Jam per orang <span class="text-muted fw-normal">(tagihan & lembur dihitung dari jam masing-masing)</span></div>
    @foreach ($garisWaktu as $g)
      <div class="mb-1">
        <div class="d-flex justify-content-between">
          <span>{{ $g['nama'] }} <span class="text-muted">({{ $g['peran'] === 'pelapor' ? 'PIC' : $g['peran'] }})</span>
            @if ($g['sumber'] === 'gabung')<span class="badge bg-label-info">gabung</span>@endif
          </span>
          <span class="text-nowrap">{{ $g['mulai']->format('d/m H:i') }}–{{ $g['selesai']->format('H:i') }}{{ $g['selesai']->toDateString() !== $g['mulai']->toDateString() ? ' (+1)' : '' }} · {{ $g['jam'] }} j</span>
        </div>
        <div class="progress" style="height: 6px;">
          <div class="progress-bar {{ $g['alasan'] ? 'bg-warning' : '' }}" style="margin-left: {{ $g['kiri'] }}%; width: {{ $g['lebar'] }}%;"></div>
        </div>
        @if ($g['alasan'])
          <div class="text-warning">Pulang lebih awal: {{ $g['alasan'] }}</div>
        @endif
      </div>
    @endforeach
  </div>
@endif

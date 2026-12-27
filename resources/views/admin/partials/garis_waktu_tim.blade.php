{{--
  Jam kerja bersih per orang pada satu laporan (PIC, rekan yang di-tag, tim gabung), sudah dikurangi tunda.
  Variabel: $garisWaktu (hasil KehadiranLaporan::garisWaktu). Kosong = tidak tampil.
--}}
@if (! empty($garisWaktu))
  <div class="border rounded p-2 mt-2 small">
    <div class="fw-semibold mb-1"><i class="bx bx-time-five"></i> Jam kerja bersih per orang</div>
    @foreach ($garisWaktu as $g)
      <div class="mb-1">
        <div class="d-flex justify-content-between gap-2">
          <span>{{ $g['nama'] }} <span class="text-muted">({{ $g['peran'] === 'pelapor' ? 'PIC' : $g['peran'] }})</span>
            @if ($g['sumber'] === 'gabung')<span class="badge bg-label-info">gabung</span>@endif
            @if ($g['sumber'] === 'menunggu')<span class="badge bg-label-warning">belum mengisi jam</span>@endif
          </span>
          <strong class="text-nowrap">{{ $g['bersih'] }}</strong>
        </div>
        <div class="text-muted">{{ $g['mulai']->format('d/m H:i') }}–{{ $g['selesai']->format($g['selesai']->toDateString() === $g['mulai']->toDateString() ? 'H:i' : 'd/m H:i') }}{{ $g['tunda'] ? ' · dikurangi tunda ' . $g['tunda'] : '' }}@if (! empty($g['lembur'])) · <span class="{{ $g['lembur_detik'] > 0 ? 'text-warning fw-semibold' : '' }}">{{ $g['lembur'] }}</span>@endif</div>
        <div class="progress" style="height: 6px;">
          <div class="progress-bar {{ $g['alasan'] ? 'bg-warning' : '' }}" style="margin-left: {{ $g['kiri'] }}%; width: {{ $g['lebar'] }}%;"></div>
        </div>
        @if ($g['alasan'])
          <div class="text-warning">Pulang lebih awal: {{ $g['alasan'] }}</div>
        @endif
      </div>
    @endforeach
    @if (count($garisWaktu) > 1)
      <div class="border-top mt-1 pt-1 d-flex justify-content-between"><span>Total {{ count($garisWaktu) }} orang</span><strong>{{ \App\Services\JedaLaporan::teksDurasi(array_sum(array_column($garisWaktu, 'bersih_detik'))) }}</strong></div>
    @endif
    @if ($totalLembur = \App\Services\KehadiranLaporan::totalLembur($garisWaktu))
      <div class="d-flex justify-content-between text-warning {{ count($garisWaktu) > 1 ? '' : 'border-top mt-1 pt-1' }}"><span>Total lembur <span class="text-muted">(tagihan dibulatkan ke atas per jam)</span></span><strong class="text-nowrap">{{ $totalLembur }}</strong></div>
    @endif
  </div>
@endif

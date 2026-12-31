{{-- Kantor keberangkatan per orang di kartu approval (App\Services\KantorLaporan). $kantor dari LaporanKerjaAdminController::kantorKartu.
     Isian jarak hanya aktif untuk cabang yang dipakai salah satu orang (lihat kantor_approval_js). --}}
@php $rute = fn ($k) => \App\Services\KantorLaporan::tautanRute($k, ...$kantor['titik']); @endphp
<div class="border rounded p-2 mb-2 small" data-kantor-kartu>
  <div class="mb-1"><strong><i class="bx bx-buildings"></i> Kantor keberangkatan</strong></div>
  @foreach ($kantor['orang'] as $uid => $o)
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
      <div class="me-auto">{{ $o['nama_orang'] }}@if ($o['tanda'])<div class="{{ $o['sumber'] === 'tetap' ? 'text-muted' : 'text-warning' }}" data-tanda-kantor>{{ $o['tanda'] }}</div>@endif</div>
      @if ($bisaKoreksi)
        <select name="koreksi_kantor[{{ $uid }}]" class="form-select form-select-sm w-auto" style="max-width: 60%" data-pilih-kantor aria-label="Kantor keberangkatan {{ $o['nama_orang'] }}">
          @foreach ($kantor['pilihan'] as $k)
            <option value="{{ $k->id }}" @selected($o['area_id'] === $k->id)>{{ $k->nama }}</option>
          @endforeach
          @if ($o['area_id'] === null)<option value="" selected>{{ $o['nama'] }}</option>@endif
        </select>
      @else
        <div data-kantor-id="{{ $o['area_id'] }}">{{ $o['nama'] }}</div>
      @endif
    </div>
  @endforeach
  @foreach ($kantor['belum'] as $k)
    <div class="border-top pt-2 mt-2 d-none" data-jarak-kantor="{{ $k->id }}">
      @if ($kantor['jarak_pusat'] !== null)
        <div class="text-warning">Jarak dari {{ $k->nama }} ke mitra ini belum diisi. Bila dikosongkan, dipakai jarak dari kantor pusat ({{ \App\Services\BatasTransport::km($kantor['jarak_pusat']) }} km).</div>
      @else
        <div class="text-muted">Jarak dari {{ $k->nama }}. Bila dikosongkan, dipakai isian Jarak di atas.</div>
      @endif
      @if ($bisaKoreksi)
        <div class="input-group input-group-sm mt-1">
          <input type="number" class="form-control" name="jarak_kantor[{{ $k->id }}]" step="0.01" min="0" max="{{ \App\Services\KantorLaporan::MAKS_KM }}" placeholder="Jarak sekali jalan" aria-label="Jarak dari {{ $k->nama }} dalam km" disabled>
          <span class="input-group-text">km</span>
          @if ($rute($k))<a href="{{ $rute($k) }}" target="_blank" rel="noopener" class="btn btn-outline-primary">Lihat rute</a>@endif
        </div>
        @if ($kantor['jarak_pusat'] !== null)<div class="text-muted mt-1">Angka ini ikut tersimpan di menu Biaya.</div>@endif
      @endif
    </div>
  @endforeach
</div>

{{-- Kendaraan per orang + rumus perjalanan + reimburse, untuk dicek admin sebelum Accept. --}}
@php
  $rumus = $laporan->rumus_kendaraan;
  $orang = $laporan->orang_kendaraan ?? collect();
  $namaOrang = $orang->pluck('nama', 'user_id');
  $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
@endphp
<div class="border rounded p-2 mb-2 small">
  <div class="d-flex justify-content-between align-items-center mb-1">
    <strong><i class="bx bx-car"></i> Kendaraan (input teknisi)</strong>
    <span class="text-muted">rumus {{ $rumus['mesin'] === 'baru' ? 'mesin baru' : 'lama' }}</span>
  </div>

  {{-- siapa naik apa --}}
  <table class="table table-sm mb-2">
    <tbody>
      @foreach ($orang as $o)
        <tr>
          <td class="ps-0">{{ $o['nama'] }} <span class="text-muted">({{ $o['peran'] }})</span>
            @if (! empty($o['koreksi']))
              <div class="text-warning">dikoreksi {{ $o['koreksi']['oleh'] ?? '' }}</div>
            @endif
          </td>
          <td class="pe-0">
            @if ($bisaKoreksi)
              <select name="koreksi_kendaraan[{{ $o['user_id'] }}]" class="form-select form-select-sm" title="Koreksi kendaraan jika input teknisi keliru">
                <option value="">Bersama (ikut rekan)</option>
                @foreach ($kendaraanPilihan->when($o['kendaraan'] && ! $kendaraanPilihan->contains('id', $o['kendaraan']->id), fn ($c) => $c->concat([$o['kendaraan']])) as $k)
                  <option value="{{ $k->id }}" {{ $o['kendaraan'] && $o['kendaraan']->id === $k->id ? 'selected' : '' }}>
                    {{ $k->nama }} ({{ $k->jenis }} · {{ $k->kepemilikan === 'pribadi' ? 'Mandiri' : 'Kantor' }})
                  </option>
                @endforeach
              </select>
            @elseif ($o['kendaraan'])
              {{ $o['kendaraan']->nama }} ({{ $o['kendaraan']->jenis }})
              <span class="badge {{ $o['kendaraan']->kepemilikan === 'pribadi' ? 'bg-label-warning' : 'bg-label-info' }}">{{ $o['kendaraan']->kepemilikan === 'pribadi' ? 'Mandiri' : 'Kantor' }}</span>
            @else
              <span class="text-muted">Bersama</span>
            @endif
          </td>
        </tr>
      @endforeach
    </tbody>
  </table>

  {{-- rumus perjalanan: diperbarui langsung (live) oleh pratinjau-tagihan.js saat pilihan di form berubah --}}
  <div data-live-perjalanan>
  @if ($rumus['jarak_km'] > 0)
    <div class="text-muted mb-1">{{ $rumus['keterangan'] }}</div>
    <div class="fw-semibold">Kendaraan</div>
    @foreach ($rumus['kendaraan_list'] as $k)
      <div class="d-flex justify-content-between gap-2">
        <div>
          {{ $k['kendaraan'] }} · {{ $k['nama'] }}
          @if ($k['kepemilikan'] === 'mandiri') <span class="badge bg-label-warning">Mandiri</span> @endif
          <div class="text-muted">BBM {{ $rp($k['bbm']) }} ({{ $k['sumber_bbm'] }})@if ($k['penyusutan'] > 0) + penyusutan {{ $rp($k['penyusutan']) }}@endif</div>
        </div>
        <div class="text-nowrap">{{ $rp($k['subtotal']) }}</div>
      </div>
    @endforeach
    <div class="fw-semibold border-top pt-1 mt-1">Ganti waktu perjalanan <span class="fw-normal text-muted">(gaji per jam ÷ 60 × menit)</span></div>
    @foreach ($rumus['waktu_list'] as $w)
      <div class="d-flex justify-content-between gap-2">
        <div>
          {{ $w['nama'] }} <span class="text-muted">({{ $w['naik'] }})</span>
          <div class="text-muted">{{ $rp($w['tarif_jam']) }}/jam × {{ $w['menit'] }} menit</div>
        </div>
        <div class="text-nowrap">{{ $rp($w['waktu']) }}</div>
      </div>
    @endforeach
    <div class="d-flex justify-content-between border-top pt-1 fw-semibold">
      <span>Total perjalanan ({{ $rumus['jumlah_kendaraan'] }} kendaraan, {{ count($rumus['waktu_list']) }} orang)</span>
      <span>{{ $rp($rumus['total']) }}</span>
    </div>
    <div class="text-muted">Masuk ke baris Biaya Transport.</div>
  @else
    <div class="text-muted">Biaya customer belum punya jarak tempuh, jadi tidak ada biaya perjalanan.</div>
  @endif
  @foreach ($rumus['peringatan'] as $p)
    <div class="text-warning">⚠️ {{ $p }}</div>
  @endforeach
  </div>

  {{-- reimburse BBM kendaraan mandiri (tidak ditagihkan ke mitra) --}}
  @if (($laporan->daftar_reimburse ?? collect())->isNotEmpty())
    <div class="border-top mt-2 pt-1">
      <strong><i class="bx bx-gas-pump"></i> Reimburse BBM</strong> <span class="text-muted">(dibayar kantor ke teknisi, tidak masuk tagihan mitra)</span>
      @foreach ($laporan->daftar_reimburse as $r)
        <div class="d-flex justify-content-between align-items-center gap-2">
          <span>
            {{ $namaOrang[$r->user_id] ?? ('User #' . $r->user_id) }}: {{ $rp($r->nominal) }}
            @if ($r->urlNota())
              · <a href="javascript:void(0)" onclick="openImageModal('{{ $r->urlNota() }}')">lihat nota</a>
            @endif
          </span>
          <span class="badge {{ $r->badge() }}">{{ \App\Models\Reimburse::STATUS[$r->status] ?? $r->status }}</span>
        </div>
      @endforeach
      @if (punyaIzin('reimburse'))
        <a href="{{ route('reimburse-admin.index', ['status' => 'diajukan']) }}" class="small">Proses reimburse</a>
      @endif
    </div>
  @endif
</div>

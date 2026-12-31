{{-- Kendaraan per orang + peringatan rumus + reimburse, untuk dicek admin sebelum Accept. Nominal tagihan ada di tombol Tagihan. --}}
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

  {{-- revisi C6: rincian rupiah perjalanan (bagian tagihan) hanya di tombol Tagihan, tidak di card --}}
  <div>
  @foreach ($rumus['peringatan'] as $p)
    <div class="text-warning">⚠️ {{ $p }}</div>
  @endforeach
  </div>

  {{-- nota BBM yang dulu diajukan teknisi lewat form laporan (tidak ditagihkan ke mitra) --}}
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

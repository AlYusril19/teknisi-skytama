@extends('nms.layout')
@section('judul', 'Mitra dedicated')
@php($F = \App\Nms\Format::class)
@section('isi')
<div class="atas">
  <div><h1>Mitra dedicated</h1><div class="sub">IP statis PTP per VLAN · daftar dari Billing · bandwidth dari interface VLAN di router (SNMP) · ping dari server · diperbarui tiap 5 menit</div></div>
</div>
@unless ($billingSiap)
  <div class="pesan info">Daftar mitra diambil dari Billing, tetapi key Klien API Billing read-only belum diisi (NMS → Kelola → Kredensial).</div>
@endunless
<div class="kartu-baris">
  <div class="kartu"><div class="lbl">Mitra (di Billing)</div><div class="nilai">{{ $ringkas['total'] }}</div></div>
  <div class="kartu"><div class="lbl">Up / peringatan / down</div><div class="nilai"><span style="color:var(--up)">{{ $ringkas['up'] }}</span><small> / </small><span style="color:var(--warn)">{{ $ringkas['peringatan'] }}</span><small> / </small><span style="color:var(--down)">{{ $ringkas['down'] }}</span></div></div>
  <div class="kartu"><div class="lbl">Total unduh saat ini</div><div class="nilai" style="font-size:20px">{{ $F::bps($ringkas['unduh']) }}</div></div>
  <div class="kartu"><div class="lbl">Total unggah saat ini</div><div class="nilai" style="font-size:20px">{{ $F::bps($ringkas['unggah']) }}</div></div>
  @if ($ringkas['tanpa_vlan'])
    <div class="kartu"><div class="lbl">VLAN belum diketahui</div><div class="nilai" style="color:var(--warn)">{{ $ringkas['tanpa_vlan'] }}</div></div>
  @endif
</div>

<form class="panel form-grid" method="GET">
  <div><label>Cari</label><input name="cari" value="{{ $f['cari'] ?? '' }}" placeholder="nama, kode, IP, VLAN"></div>
  <div><label>Router</label><select name="router"><option value="">Semua</option>@foreach ($router as $r)<option value="{{ $r->id }}" @selected((int) ($f['router'] ?? 0) === $r->id)>{{ $r->nama }}</option>@endforeach</select></div>
  <div><label>Status</label><select name="status">@foreach (['semua' => 'Semua', 'masalah' => 'Bermasalah', 'down' => 'Down', 'tanpa_vlan' => 'VLAN belum diketahui', 'lama' => 'Tidak ada lagi di Billing'] as $k => $l)<option value="{{ $k }}" @selected($f['status'] === $k)>{{ $l }}</option>@endforeach</select></div>
  <div><label>Urutkan</label><select name="urut">@foreach (['status' => 'Status (bermasalah dulu)', 'trafik' => 'Trafik saat ini', 'hari' => 'Kuota hari ini', 'bulan' => 'Kuota bulan ini', 'ping' => 'Ping terburuk', 'nama' => 'Nama'] as $k => $l)<option value="{{ $k }}" @selected($f['urut'] === $k)>{{ $l }}</option>@endforeach</select></div>
  <div><button class="tombol utama"><i class="bx bx-filter-alt"></i> Terapkan</button></div>
</form>

<div class="panel" style="overflow-x:auto">
  <table class="tabel">
    <thead><tr><th>Mitra</th><th>IP</th><th>Router · VLAN</th><th>Status</th><th>Unduh</th><th>Unggah</th><th>Hari ini</th><th>Bulan ini</th>@if ($pingAktif)<th>Ping</th>@endif</tr></thead>
    <tbody>
    @forelse ($baris as $m)
      <tr>
        <td><a href="{{ route('nms.mitra.detail', $m->id) }}"><b>{{ $m->namaTampil() }}</b></a>
          <div class="redup mono" style="font-size:11px">{{ collect([$m->pelanggan_kode, $m->layanan_no, $m->paket])->filter()->implode(' · ') }}</div></td>
        <td class="mono">{{ $m->ip ?? '–' }}@if ($m->subnet)<div class="redup" style="font-size:11px">{{ $m->subnet }}</div>@endif</td>
        <td>@if ($m->perangkat){{ $m->perangkat->nama }} · <span class="mono">{{ $m->vlan?->nama ?? '?' }}</span>@if ($m->vlan_manual) <span class="redup" title="dipilih manual">(manual)</span>@endif
              @if ($m->vlan?->alias)<div class="redup" style="font-size:11px">{{ $m->vlan->alias }}</div>@endif
            @else<span class="redup">belum diketahui</span>@endif</td>
        <td>@include('nms._status', ['s' => $m->status])@if ($m->vlan_up === false)<div class="redup" style="font-size:11px">VLAN down</div>@endif</td>
        <td class="mono">{{ $F::bps($m->unduh_bps) }}</td>
        <td class="mono">{{ $F::bps($m->unggah_bps) }}</td>
        <td class="mono">{{ $F::byte($kuota[$m->id]['hari'] ?? 0) }}</td>
        <td class="mono">{{ $F::byte($kuota[$m->id]['bulan'] ?? 0) }}</td>
        @if ($pingAktif)
          <td class="mono">@if ($m->ping_at){{ $m->ping_ms !== null ? $F::ms($m->ping_ms) : 'gagal' }}{{ $m->ping_loss ? ' · ' . $F::persen($m->ping_loss) : '' }}@else–@endif</td>
        @endif
      </tr>
    @empty
      <tr><td colspan="9" class="redup">Belum ada mitra. Daftar muncul setelah putaran pemantauan berikutnya membaca layanan dedicated dari Billing.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>
@endsection
@push('skrip')
<script>setTimeout(() => location.reload(), 5 * 60 * 1000);</script>
@endpush
